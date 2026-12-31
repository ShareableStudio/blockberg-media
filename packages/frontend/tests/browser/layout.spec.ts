/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Locator, Page } from '@playwright/test';
import { own } from './look';
import { expect, expectNameAndCloseAfterScrolling, LONG_NAME, openLibrary, places, test, type Disk } from './support';
import { makePng, quarters, solid } from './png';

const WIDE = { width: 1280, height: 800 };
const NARROW = { width: 900, height: 800 };

const HINT = 'Choose one file to see its details';

/** Newest first: a.png, b.png, and so on. */
function seed(disk: Disk): void {
	disk.folderOf('docs').folderOf('photos');
	for (const [index, name] of ['a.png', 'b.png', 'c.png', 'd.png', 'e.png', 'f.png'].entries()) {
		disk.put(name, quarters(60, 40)).touch(name, 1_700_000_600 - index * 100);
	}
}

for (const [size, viewport] of Object.entries({ 'a wide': WIDE, 'a narrow': NARROW })) {
	test(`keeps every file and folder in its place while files are chosen, on ${size} screen`, async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize(viewport);
		const screens = await openLibrary(page, lib);
		const clear = page.getByRole('button', { name: 'Clear', exact: true });
		const before = await places(page);
		expect(before).toHaveLength(8);

		// The first tile is added second: on a narrow screen the details lie over the tiles on the right.
		for (const add of ['key', 'tick box']) {
			await screens.choose('b.png');
			await expect(screens.details).toBeVisible();
			expect(await places(page), 'One file is chosen').toEqual(before);

			if (add === 'key') {
				await screens.tile('a.png').click({ modifiers: ['ControlOrMeta'] });
			} else {
				await screens.tile('a.png').locator('.tile-box').click();
			}
			await expect(screens.root).toContainText('2 chosen');
			await expect(screens.details).toHaveCount(0);
			expect(await places(page), `A second file is chosen with the ${add}`).toEqual(before);

			await clear.click();
			await expect(screens.root).toContainText('Nothing chosen');
			expect(await places(page), 'Clear was pressed').toEqual(before);
		}
	});
}

for (const [what, name] of Object.entries({ 'a short name': 'cat.png', 'a very long name': LONG_NAME })) {
	test(`keeps the name and the button to close on top of the scrolled details, with ${what}`, async ({ page, lib, disk }) => {
		disk.put(name, quarters(60, 40));
		await page.setViewportSize({ width: 1280, height: 500 });
		const screens = await openLibrary(page, lib);
		await screens.choose(name);

		await expectNameAndCloseAfterScrolling(screens);

		await screens.details.getByRole('button', { name: 'Close', exact: true }).click();
		await expect(screens.details).toHaveCount(0);
	});
}

test('says where the details will be, until one file is chosen', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize(WIDE);
	const screens = await openLibrary(page, lib);
	const hint = page.getByText(HINT);
	await expect(hint).toBeVisible();

	await screens.choose('a.png');
	await expect(screens.details).toBeVisible();
	await expect(hint).toHaveCount(0);

	await screens.tile('b.png').click({ modifiers: ['ControlOrMeta'] });
	await expect(screens.root).toContainText('2 chosen');
	await expect(screens.details).toHaveCount(0);
	await expect(hint).toBeVisible();
});

test('keeps no place for the details where they lie over the files', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize(NARROW);
	const screens = await openLibrary(page, lib);
	const hint = page.getByText(HINT);
	await expect(hint).toBeHidden();

	await screens.choose('b.png');
	await screens.tile('a.png').click({ modifiers: ['ControlOrMeta'] });

	await expect(screens.root).toContainText('2 chosen');
	await expect(hint).toBeHidden();
});

test('sorts with the keyboard in the list that has our own style', async ({ page, lib, disk }) => {
	disk
		.put('b-small.png', solid(4, 4))
		.put('a-middle.png', makePng(40, 40, (x) => [x * 5, 0, 0]))
		.put('c-large.png', makePng(120, 120, (x, y) => [(x * 7) % 256, (y * 13) % 256, (x * y) % 256]));
	disk.touch('b-small.png', 1_700_000_300).touch('a-middle.png', 1_700_000_200).touch('c-large.png', 1_700_000_100);
	const screens = await openLibrary(page, lib);
	test.skip(!(await page.evaluate(() => CSS.supports('appearance', 'base-select'))), 'This browser shows the list of the system');
	const sort = page.getByLabel('Sort');
	const isOpen = (): Promise<boolean> => sort.evaluate((select) => select.matches(':open'));
	await expect(sort).toHaveCSS('appearance', 'base-select');
	expect(await screens.names()).toEqual(['b-small.png', 'a-middle.png', 'c-large.png']);

	await sort.focus();
	await page.keyboard.press('Space');
	await expect.poll(isOpen).toBe(true);
	await expect(sort.getByRole('option', { name: 'Newest' })).toBeFocused();
	await page.keyboard.press('ArrowDown');
	await page.keyboard.press('Enter');

	await expect.poll(isOpen).toBe(false);
	await expect(sort).toHaveValue('name');
	await expect.poll(() => screens.names()).toEqual(['a-middle.png', 'b-small.png', 'c-large.png']);
	await expect(sort).toBeFocused();
});

test('keeps closed details closed, and the files in their place, while boxes are ticked on a wide screen', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize(WIDE);
	const screens = await openLibrary(page, lib);
	const tick = (name: string): Promise<void> => screens.tile(name).locator('.tile-box').click();
	await screens.choose('a.png');
	await screens.details.getByRole('button', { name: 'Close', exact: true }).click();
	await expect(screens.details).toHaveCount(0);
	const before = await places(page);

	// Two are chosen, then b.png alone, then three: one file alone is what brings the details up.
	for (const [name, chosen] of [['b.png', '2 chosen'], ['a.png', '1 chosen'], ['c.png', '2 chosen'], ['d.png', '3 chosen']] as const) {
		await tick(name);
		await expect(page.locator('.foot')).toContainText(chosen);
		await expect(screens.details, chosen).toHaveCount(0);
		expect(await places(page), chosen).toEqual(before);
	}

	await screens.tile('b.png').click();
	await expect(screens.details).toBeVisible();
	await expect(screens.details.getByRole('heading')).toHaveText('b.png');
});

for (const [width, isShown] of [[1000, false], [1001, true]] as const) {
	test(`${isShown ? 'shows' : 'closes'} the details that were not closed when a box is ticked at ${width} pixels`, async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize({ width, height: 800 });
		const screens = await openLibrary(page, lib);
		await screens.tile('a.png').click();
		await expect(screens.details).toBeVisible();

		// Off and on again: a.png is the only one chosen, and only the tick decides about its details.
		await screens.tile('a.png').locator('.tile-box').click();
		await expect(screens.tile('a.png')).toHaveAttribute('aria-selected', 'false');
		await screens.tile('a.png').locator('.tile-box').click();

		await expect(screens.tile('a.png')).toHaveAttribute('aria-selected', 'true');
		await expect(screens.details).toHaveCount(isShown ? 1 : 0);
	});
}

/** What is wrong with a row: parts that stick out, lie over each other, are cut off, or (if it must be one) are on another line. */
async function wrongInRow(row: Locator, isOneLine = true): Promise<string[]> {
	return row.evaluate((element, isOneLine) => {
		const wrong: string[] = [];
		const nameOf = (part: Element): string => part.getAttribute('aria-label') ?? (part.textContent?.trim().slice(0, 30) || part.className);
		const parts = [...element.children].filter((part) => part.checkVisibility()).map((part) => ({ part, name: nameOf(part), box: part.getBoundingClientRect() }));
		if (parts.length < 3) {
			wrong.push(`only ${parts.length} parts`);
		}
		if (element.scrollWidth > element.clientWidth || document.documentElement.scrollWidth > window.innerWidth) {
			wrong.push('scrolls sideways');
		}
		for (const [index, { part, name, box }] of parts.entries()) {
			if (box.left < 0 || box.right > window.innerWidth + 0.5) {
				wrong.push(`${name} sticks out`);
			}
			// Measured on the content itself: Firefox counts the padding in scrollWidth, the others do not.
			const range = document.createRange();
			range.selectNodeContents(part);
			const content = range.getBoundingClientRect();
			if (part.matches('button') && (content.left < box.left || content.right > box.right || box.height > 44)) {
				wrong.push(`${name} has no room for its text`);
			}
			for (const other of parts.slice(index + 1)) {
				const isBeside = box.right <= other.box.left + 0.5 || other.box.right <= box.left + 0.5;
				const isOnOtherLine = box.bottom <= other.box.top + 0.5 || other.box.bottom <= box.top + 0.5;
				if (!isBeside && !isOnOtherLine) {
					wrong.push(`${name} lies over ${other.name}`);
				}
				if (isOneLine && isOnOtherLine) {
					wrong.push(`${name} and ${other.name} are on two lines`);
				}
			}
		}

		return wrong;
	}, isOneLine);
}

async function widthOf(item: Locator): Promise<number> {
	return ((await item.boundingBox()) as { width: number }).width;
}

const LONG_TITLE = 'The pictures, videos and documents of every department of our company';
const DEEP = 'a-folder-with-quite-a-long-name/another-folder-with-a-long-name/the-last-folder-with-a-long-name';

test.describe('a phone on its side', () => {
	for (const width of [560, 750, 760]) {
		const lowScreen = (page: Page): Promise<void> => page.setViewportSize({ width, height: 342 });

		for (const [what, values] of Object.entries<Record<string, string>>({
			'as it is': {},
			'with the upload from an address': { url: '1' },
			'in Vietnamese': { url: '1', locale: 'vi' },
			'with a long title': { url: '1', title: LONG_TITLE },
			'with a wide logo': { url: '1', title: LONG_TITLE, logo: 'logo.png' },
		})) {
			test(`has one row for the head and one for the folder and the filters at ${width} pixels, ${what}`, async ({ page, lib, disk }) => {
				await lowScreen(page);
				seed(disk);
				const logo = own(disk, lib, 'logo.png', quarters(1600, 100));

				const screens = await openLibrary(page, lib, { ...values, ...('logo' in values ? { logo } : {}) });

				if ('logo' in values) {
					await expect.poll(() => page.locator('h1 img').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBe(1600);
				}
				expect(await wrongInRow(page.locator('.head'))).toEqual([]);
				expect(await wrongInRow(page.locator('.bar'))).toEqual([]);
				expect(await widthOf(screens.search)).toBeGreaterThanOrEqual(150);
			});
		}

		test(`has one row for the head and one for the folder and the filters at ${width} pixels, in the picker`, async ({ page, lib, disk }) => {
			await lowScreen(page);
			seed(disk);
			const options = { url: `/media.php?lib=${lib}&url=1`, locale: 'vi' };
			await page.goto(`/page.html?lib=${lib}&options=${encodeURIComponent(JSON.stringify(options))}`);
			await page.waitForFunction(() => 'BlockbergMedia' in window);

			await page.locator('#open').click();

			const frame = page.frameLocator('dialog iframe');
			await expect(frame.locator('.tile')).toHaveCount(6);
			expect(await frame.locator('html').evaluate(() => window.innerWidth)).toBe(width);
			expect(await wrongInRow(frame.locator('.head'))).toEqual([]);
			expect(await wrongInRow(frame.locator('.bar'))).toEqual([]);
		});

		test(`keeps the path of a deep folder clear of the filters at ${width} pixels`, async ({ page, lib, disk }) => {
			await lowScreen(page);
			disk.put(`${DEEP}/x.png`, solid(8, 8));
			const screens = await openLibrary(page, lib);

			for (const folder of DEEP.split('/')) {
				await screens.open(folder);
			}

			expect(await wrongInRow(page.locator('.bar'), false)).toEqual([]);
			expect(await screens.main.evaluate((main) => main.scrollWidth - main.clientWidth)).toBeLessThanOrEqual(0);
		});

		for (const locale of ['en', 'vi']) {
			test(`has one row for a very long name and the buttons of the editor at ${width} pixels: ${locale}`, async ({ page, lib, disk }) => {
				await lowScreen(page);
				disk.put(LONG_NAME, quarters(120, 80));
				const screens = await openLibrary(page, lib, { locale });
				await screens.tile(LONG_NAME).dblclick();
				await expect(screens.dialog).toHaveClass(/editor/);

				const top = screens.dialog.locator('.editor-bar.is-top');
				expect(await wrongInRow(top)).toEqual([]);
				expect(await widthOf(top.locator('strong'))).toBeGreaterThanOrEqual(120);
				expect(await wrongInRow(screens.dialog.locator('.editor-bar').last(), false)).toEqual([]);
			});
		}
	}

	test('is not a phone held upright: at 390 pixels the search has a row of its own', async ({ page, lib }) => {
		await page.setViewportSize({ width: 390, height: 844 });
		const screens = await openLibrary(page, lib, { url: '1' });

		expect(await wrongInRow(page.locator('.head'), false)).toEqual([]);
		const search = (await page.locator('.search').boundingBox()) as { y: number; width: number };
		const button = (await page.getByRole('button', { name: 'Upload', exact: true }).boundingBox()) as { y: number; height: number };
		expect(search.y).toBeGreaterThanOrEqual(button.y + button.height);
		// All of the row but its padding.
		expect(await widthOf(screens.search)).toBeCloseTo(390 - 24, 0);
	});
});
