/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { FrameLocator, Locator, Page } from '@playwright/test';
import { documentedDark, own, weakTexts } from './look';
import { quarters, solid } from './png';
import { expect, openLibrary, test, upload, type Disk, type Screens } from './support';

/** The menu of the right mouse button. What it does on a phone is in phone.spec.ts. */

type Place = Page | FrameLocator;
interface Point { x: number; y: number }
interface Box extends Point { width: number; height: number }

const RIGHT = { button: 'right' } as const;
const FILE = ['Information', 'Edit picture', 'Copy address', 'Download', 'Rename', 'Move', 'Duplicate', 'Delete'];
const FOLDER = ['Open', 'Rename', 'Move', 'Delete'];
const PDF = '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n';

function seed(disk: Disk): void {
	for (const [index, name] of ['a.png', 'b.png', 'c.png', 'd.png'].entries()) {
		disk.put(name, quarters(60 + index, 40)).touch(name, 1_700_000_500 - index * 100);
	}
	disk.put('doc.pdf', PDF).touch('doc.pdf', 1_600_000_000).put('docs/deep/x.png', solid(8, 8)).folderOf('photos');
}

const menu = (at: Place): Locator => at.getByRole('menu');
const entries = (at: Place): Locator => at.getByRole('menuitem');
const entry = (at: Place, name: string): Locator => at.getByRole('menuitem', { name, exact: true });
const node = (screens: Screens, name: string): Locator => screens.tree.getByRole('button', { name, exact: true });
const foot = (at: Place): Locator => at.locator('.foot');
const boxOf = async (item: Locator): Promise<Box> => (await item.boundingBox()) as Box;

async function chooseTwo(screens: Screens): Promise<void> {
	await screens.choose('a.png');
	await screens.tile('b.png').click({ modifiers: ['ControlOrMeta'] });
	await expect(foot(screens.page)).toContainText('2 chosen');
}

/** A place below everything that is in the open folder. */
async function emptySpace(screens: Screens): Promise<Point> {
	const { x, y, width, height } = await boxOf(screens.main);

	return { x: x + width / 2, y: y + height - 12 };
}

/** Whether the page took the right click, or left it to the menu of the browser. */
async function isTaken(page: Page, act: () => Promise<void>): Promise<boolean> {
	await page.evaluate(() => {
		window.addEventListener('contextmenu', (event) => (document.documentElement.dataset.taken = String(event.defaultPrevented)), { once: true });
	});
	await act();
	await expect(page.locator('html')).toHaveAttribute('data-taken', /true|false/);

	return page.evaluate(() => {
		const { taken } = document.documentElement.dataset;
		delete document.documentElement.dataset.taken;

		return taken === 'true';
	});
}

/** How far the menu is from the nearest edge of its window; less than nothing is outside. */
const room = (at: Place): Promise<number> => menu(at).evaluate((element) => {
	const { left, top, right, bottom } = element.getBoundingClientRect();

	return Math.min(left, top, window.innerWidth - right, window.innerHeight - bottom);
});
const EDGE = 7.5;

/** Holds the next answer of a route back until the test lets it go. */
async function hold(page: Page, wanted: (values: URLSearchParams) => boolean): Promise<{ arrived: Promise<void>; release: () => void }> {
	let arrive!: () => void;
	let release!: () => void;
	const arrived = new Promise<void>((done) => (arrive = done));
	const released = new Promise<void>((done) => (release = done));
	let isHeld = false;
	// Not with "times: 1": when such a route is used up, Playwright also lets go of what another one holds.
	await page.route((url) => wanted(url.searchParams), async (handler) => {
		if (isHeld) {
			await handler.fallback();

			return;
		}
		isHeld = true;
		arrive();
		await released;
		await handler.continue();
	});

	return { arrived, release };
}

async function openPicker(page: Page, lib: string, options: Record<string, unknown> = {}): Promise<FrameLocator> {
	await page.goto(`/page.html?${new URLSearchParams({ lib, options: JSON.stringify(options) })}`);
	await page.waitForFunction(() => 'BlockbergMedia' in window);
	await page.locator('#open').click();
	const frame = page.frameLocator('dialog iframe');
	await expect(frame.locator('main.main')).toHaveAttribute('aria-busy', 'false');

	return frame;
}

const tileIn = (frame: FrameLocator, name: string): Locator => frame.getByRole('option', { name, exact: true });

/** The picker for several files, with a.png and b.png chosen. */
async function openPickerWithTwo(page: Page, lib: string, disk: Disk): Promise<FrameLocator> {
	seed(disk);
	const frame = await openPicker(page, lib, { multiple: true });
	await tileIn(frame, 'a.png').click();
	await tileIn(frame, 'b.png').click({ modifiers: ['ControlOrMeta'] });
	await expect(foot(frame)).toContainText('2 chosen');

	return frame;
}

test.describe('of a file', () => {
	test('has every entry, Information first, and chooses the file', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);

		await screens.tile('b.png').click(RIGHT);

		await expect(entries(page)).toHaveText(FILE);
		await expect(menu(page)).toHaveAccessibleName('Actions for b.png');
		await expect(screens.tile('b.png')).toHaveAttribute('aria-selected', 'true');
		await expect(foot(page)).toContainText('1 chosen');
	});

	test('has the same entries in the list view', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await page.getByRole('button', { name: 'List' }).click();

		await screens.tile('c.png').click(RIGHT);

		await expect(entries(page)).toHaveText(FILE);
	});

	test('offers no picture editor for a file that is no picture', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);

		await screens.tile('doc.pdf').click(RIGHT);

		await expect(entries(page)).toHaveText(FILE.filter((name) => name !== 'Edit picture'));
	});

	for (const key of ['Escape', 'Tab']) {
		test(`gives the focus back to the file after ${key}, and changes nothing`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tile('b.png').click(RIGHT);
			await expect(menu(page)).toBeFocused();

			await page.keyboard.press(key);

			await expect(menu(page)).toHaveCount(0);
			await expect(screens.tile('b.png')).toBeFocused();
			await expect(screens.tile('b.png')).toHaveAttribute('aria-selected', 'true');
		});
	}

	for (const name of ['Rename', 'Move', 'Delete', 'Edit picture']) {
		test(`gives the focus back to the file after Cancel in "${name}"`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tile('b.png').click(RIGHT);
			await entry(page, name).click();
			await expect(screens.dialog).toBeVisible();
			await expect(menu(page)).toHaveCount(0);

			await screens.button('Cancel').click();

			await expect(screens.dialog).toHaveCount(0);
			await expect(screens.tile('b.png')).toBeFocused();
			expect(disk.has('b.png')).toBe(true);
		});
	}

	test('renames', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Rename').click();
		await screens.dialog.getByLabel('Name').fill('new.png');
		await screens.button('Save').click();

		await expect(screens.tile('new.png')).toHaveAttribute('aria-selected', 'true');
		await expect(screens.tile('new.png')).toBeFocused();
		expect([disk.has('b.png'), disk.has('new.png')]).toEqual([false, true]);
	});

	test('moves', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Move').click();
		await screens.dialog.getByRole('button', { name: 'photos', exact: true }).click();
		await screens.button('Move here').click();

		await expect(screens.tile('b.png')).toHaveCount(0);
		expect(disk.list('photos')).toEqual(['b.png']);
	});

	test('duplicates', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Duplicate').click();

		await expect(screens.tiles).toHaveCount(6);
		await expect(menu(page)).toHaveCount(0);
		expect(disk.list().filter((name) => name.endsWith('.png'))).toHaveLength(5);
	});

	test('deletes after asking', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Delete').click();
		await expect(screens.dialog.getByRole('heading')).toHaveText('Delete b.png?');
		expect(disk.has('b.png')).toBe(true);
		await screens.button('Delete').click();

		await expect(screens.tile('b.png')).toHaveCount(0);
		expect(disk.has('b.png')).toBe(false);
	});

	test('opens the picture editor', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Edit picture').click();

		await expect(screens.dialog).toHaveClass(/editor/);
		await expect(page.locator('output')).toHaveText('61 × 40');
	});

	for (const how of ['a click', 'Enter']) {
		test(`downloads with ${how}`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tile('b.png').click(RIGHT);

			const download = page.waitForEvent('download');
			if (how === 'Enter') {
				await page.keyboard.press('d');
				await expect(entry(page, 'Download')).toBeFocused();
				await page.keyboard.press('Enter');
			} else {
				await entry(page, 'Download').click();
			}

			expect((await download).suggestedFilename()).toBe('b.png');
			await expect(menu(page)).toHaveCount(0);
		});
	}

	test('copies the address, or shows it', async ({ page, lib, disk, context, browserName }) => {
		if (browserName === 'chromium') {
			await context.grantPermissions(['clipboard-read', 'clipboard-write']);
		}
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Copy address').click();

		await expect(screens.notice).toHaveText(new RegExp(`^Copied$|/uploads/${lib}/b\\.png$`));
		await expect(menu(page)).toHaveCount(0);
		if (browserName === 'chromium') {
			expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(`http://localhost:8000/uploads/${lib}/b.png`);
		}
	});

	test('shows a name that holds HTML as text, for a file and a folder', async ({ page, lib, disk }) => {
		const evil = '&lt;img src=x onerror=window.__xss=1&gt;.png';
		const folder = '&lt;i&gt;folder';
		disk.put(evil, solid(8, 8)).folderOf(folder);
		const screens = await openLibrary(page, lib);

		await screens.tile(evil).click(RIGHT);
		await expect(menu(page)).toHaveAttribute('aria-label', `Actions for ${evil}`);
		await entry(page, 'Information').click();
		await expect(screens.details.getByRole('heading')).toHaveText(evil);
		await screens.tile(evil).click(RIGHT);
		await entry(page, 'Delete').click();
		await expect(screens.dialog.getByRole('heading')).toHaveText(`Delete ${evil}?`);
		await screens.button('Cancel').click();
		await screens.folderCard(folder).click(RIGHT);
		await expect(menu(page)).toHaveAttribute('aria-label', `Actions for ${folder}`);
		await page.keyboard.press('Escape');
		await node(screens, folder).click(RIGHT);
		await expect(menu(page)).toHaveAttribute('aria-label', `Actions for ${folder}`);

		await expect(page.locator('.media img[onerror], .menu i, .details i')).toHaveCount(0);
		expect(await page.evaluate(() => '__xss' in window)).toBe(false);
	});
});

test.describe('Information', () => {
	test('opens the details that were closed, with the focus in them', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.choose('a.png');
		await screens.details.getByRole('button', { name: 'Close' }).click();
		await expect(screens.details).toHaveCount(0);
		await screens.tile('a.png').click(RIGHT);
		await expect(menu(page)).toBeVisible();
		await expect(screens.details).toHaveCount(0);

		await entry(page, 'Information').click();

		await expect(screens.details.getByRole('heading')).toHaveText('a.png');
		await expect(screens.details).toBeFocused();
		await screens.details.getByRole('button', { name: 'Close' }).click();
		await expect(screens.details).toHaveCount(0);
		await expect(screens.tile('a.png')).toBeFocused();
	});

	test('is the way to the details at 360 pixels, where the menu does not bring them up', async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize({ width: 360, height: 640 });
		const screens = await openLibrary(page, lib);

		await screens.tile('b.png').click(RIGHT);
		await expect(entries(page)).toHaveText(FILE);
		await expect(screens.details).toHaveCount(0);
		expect(await room(page)).toBeGreaterThanOrEqual(EDGE);
		await entry(page, 'Information').click();

		await expect(screens.details).toBeFocused();
		await expect(screens.details.getByRole('heading')).toHaveText('b.png');
		await expect(screens.details.getByRole('button', { name: 'Close' })).toBeInViewport({ ratio: 1 });
	});

	test('shows a file that is not chosen in the picker, and keeps the choice', async ({ page, lib, disk }) => {
		const frame = await openPickerWithTwo(page, lib, disk);
		await tileIn(frame, 'c.png').click(RIGHT);

		await entry(frame, 'Information').click();

		await expect(frame.locator('aside.details')).toBeFocused();
		await expect(frame.locator('aside.details h2')).toHaveText('c.png');
		await expect(tileIn(frame, 'c.png')).toHaveAttribute('aria-selected', 'false');
		await expect(frame.getByRole('button', { name: 'Insert 2' })).toBeEnabled();
	});

	test('stays on that file in the picker when it is renamed from there, and the choice stays', async ({ page, lib, disk }) => {
		const frame = await openPickerWithTwo(page, lib, disk);
		await tileIn(frame, 'c.png').click(RIGHT);
		await entry(frame, 'Information').click();

		await frame.locator('aside.details').getByRole('button', { name: 'Rename' }).click();
		await frame.getByLabel('Name', { exact: true }).fill('cc.png');
		await frame.getByRole('button', { name: 'Save', exact: true }).click();

		await expect(tileIn(frame, 'cc.png')).toBeVisible();
		await expect(frame.getByRole('button', { name: 'Insert 2' })).toBeEnabled();
		await expect(frame.locator('aside.details h2')).toHaveText('cc.png');
		await expect(frame.locator('aside.details')).toBeFocused();
	});

	for (const button of ['Save', 'Save as a copy']) {
		test(`stays open in the picker after "${button}" in the picture editor, and the choice stays`, async ({ page, lib, disk }) => {
			const frame = await openPickerWithTwo(page, lib, disk);
			await tileIn(frame, 'c.png').click(RIGHT);
			await entry(frame, 'Information').click();

			await frame.locator('aside.details').getByRole('button', { name: 'Edit picture' }).click();
			await frame.getByRole('button', { name: 'Turn right' }).click();
			await frame.locator('dialog[open]').getByRole('button', { name: button, exact: true }).click();

			await expect(frame.locator('dialog[open]')).toHaveCount(0);
			const [edited] = button === 'Save' ? ['c.png'] : disk.list().filter((name) => !['a.png', 'b.png', 'c.png', 'd.png', 'doc.pdf', 'docs', 'photos'].includes(name));
			await expect(tileIn(frame, edited as string)).toContainText('40 × 62');
			await expect(frame.getByRole('button', { name: 'Insert 2' })).toBeEnabled();
			await expect(frame.locator('aside.details h2')).toHaveText(edited as string);
			await expect(frame.locator('aside.details')).toContainText('40 × 62');
			// In the panel: on the button that opened the editor when it is still there.
			await expect(frame.locator('aside.details:focus-within')).toHaveCount(1);
		});
	}
});

test.describe('with several files chosen', () => {
	test('offers what works for all of them', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await chooseTwo(screens);

		await screens.tile('a.png').click(RIGHT);

		await expect(entries(page)).toHaveText(['Move', 'Delete']);
		await expect(menu(page)).toHaveAccessibleName('2 chosen');
		await expect(foot(page)).toContainText('2 chosen');
	});

	test('deletes all of them after asking', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await chooseTwo(screens);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Delete').click();
		await expect(screens.dialog.getByRole('heading')).toHaveText('Delete 2 files?');
		await screens.button('Delete').click();

		await expect(screens.tiles).toHaveCount(3);
		expect(disk.list()).toEqual(['c.png', 'd.png', 'doc.pdf', 'docs', 'photos']);
	});

	test('moves all of them', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await chooseTwo(screens);
		await screens.tile('b.png').click(RIGHT);

		await entry(page, 'Move').click();
		await screens.dialog.getByRole('button', { name: 'photos', exact: true }).click();
		await screens.button('Move here').click();

		await expect(screens.tiles).toHaveCount(3);
		expect(disk.list('photos')).toEqual(['a.png', 'b.png']);
	});

	test('chooses only the other file when that is clicked', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await chooseTwo(screens);

		await screens.tile('c.png').click(RIGHT);

		await expect(entries(page)).toHaveText(FILE);
		await expect(foot(page)).toContainText('1 chosen');
		await expect(screens.tile('c.png')).toHaveAttribute('aria-selected', 'true');
		await expect(screens.tile('a.png')).toHaveAttribute('aria-selected', 'false');
	});

	test('keeps the choice in the picker for several files, marks the other file and works on that alone', async ({ page, lib, disk }) => {
		const frame = await openPickerWithTwo(page, lib, disk);

		await tileIn(frame, 'c.png').click(RIGHT);

		await expect(entries(frame)).toHaveText(FILE);
		await expect(tileIn(frame, 'c.png')).toHaveClass(/has-menu/);
		await expect(foot(frame)).toContainText('2 chosen');
		await entry(frame, 'Delete').click();
		await expect(frame.locator('dialog[open]').getByRole('heading')).toHaveText('Delete c.png?');
		await frame.locator('dialog[open]').getByRole('button', { name: 'Delete' }).click();
		await expect(tileIn(frame, 'c.png')).toHaveCount(0);
		await expect(frame.locator('.has-menu')).toHaveCount(0);
		await frame.getByRole('button', { name: 'Insert 2' }).click();

		await expect(page.locator('#result')).not.toHaveText('');
		const result = JSON.parse((await page.locator('#result').textContent()) as string) as { id: string }[];
		expect(result.map(({ id }) => id)).toEqual(['a.png', 'b.png']);
		expect(disk.list().filter((name) => name.endsWith('.png'))).toEqual(['a.png', 'b.png', 'd.png']);
	});

	test('chooses the other file in the picker for one file', async ({ page, lib, disk }) => {
		seed(disk);
		const frame = await openPicker(page, lib);
		await tileIn(frame, 'a.png').click();
		await tileIn(frame, 'b.png').click({ modifiers: ['ControlOrMeta'] });

		await tileIn(frame, 'c.png').click(RIGHT);

		await expect(foot(frame)).toContainText('1 chosen');
		await expect(frame.getByRole('button', { name: 'Insert', exact: true })).toBeEnabled();
	});
});

test.describe('an upload that ends without a change of the list', () => {
	type Why = 'another page' | 'the filter' | 'a filter that hides the chosen files too';

	/** Two files are chosen, and an upload is on its way that the list won't show. Gives a way to let it end. */
	async function uploadBehind(page: Page, lib: string, disk: Disk, why: Why): Promise<{ screens: Screens; added: string; finish: () => Promise<void> }> {
		seed(disk);
		const added = why === 'the filter' ? 'zz.pdf' : 'zz.png';
		if (why === 'another page') {
			for (let index = 10; index < 80; index++) {
				disk.put(`n${index}.png`, solid(8, 8));
			}
		}
		const screens = await openLibrary(page, lib);
		const changed = why === 'a filter that hides the chosen files too' ? null : page.waitForResponse((response) => response.url().includes('r=items'));
		let answerFilter = (): void => undefined;
		if (why === 'a filter that hides the chosen files too') {
			// The old list is still there, so the two can be chosen and their menu opened.
			const filter = await hold(page, (values) => values.get('r') === 'items');
			await page.getByLabel('Type').selectOption('document');
			await filter.arrived;
			answerFilter = filter.release;
		} else if (why === 'the filter') {
			await page.getByLabel('Type').selectOption('image');
			await changed;
			await expect(screens.tiles).toHaveCount(4);
		} else {
			await page.getByLabel('Sort').selectOption('name');
			await changed;
			await expect(screens.tiles.first()).toHaveAttribute('aria-label', 'a.png');
			await expect(screens.tiles).toHaveCount(60);
		}
		const { arrived, release } = await hold(page, (values) => values.get('r') === 'upload');
		await page.locator('input[type=file]').setInputFiles(upload(added, why === 'the filter' ? Buffer.from(PDF) : solid(9, 9), why === 'the filter' ? 'application/pdf' : 'image/png'));
		await arrived;
		await chooseTwo(screens);

		return {
			screens,
			added,
			finish: async () => {
				const read = page.waitForResponse((response) => response.url().includes('r=items'));
				release();
				await (await read).finished();
				answerFilter();
				await expect(screens.main).toHaveAttribute('aria-busy', 'false');
				await expect(screens.tile(added)).toHaveCount(0);
				expect(disk.has(added)).toBe(true);
			},
		};
	}

	for (const why of ['another page', 'the filter', 'a filter that hides the chosen files too'] as const) {
		test(`never makes the open menu delete what was uploaded (${why})`, async ({ page, lib, disk }) => {
			const { screens, added, finish } = await uploadBehind(page, lib, disk, why);
			await screens.tile('a.png').click(RIGHT);
			await expect(entries(page)).toHaveText(['Move', 'Delete']);

			await finish();

			// Closed is fine. When it is still open, it is about the files it was opened for.
			await page.waitForTimeout(300);
			if ((await menu(page).count()) > 0) {
				await expect(menu(page)).toHaveAccessibleName('2 chosen');
				await entry(page, 'Delete').click();
				await expect(screens.dialog.getByRole('heading')).toHaveText('Delete 2 files?');
				await screens.button('Delete').click();
				await expect(screens.dialog).toHaveCount(0);
				expect([disk.has('a.png'), disk.has('b.png')]).toEqual([false, false]);
			}
			expect(disk.has(added)).toBe(true);
		});

		for (const from of ['the bar', 'the Delete key'] as const) {
			test(`leaves an open delete dialog to its files (${why}, from ${from})`, async ({ page, lib, disk }) => {
				const { screens, added, finish } = await uploadBehind(page, lib, disk, why);
				if (from === 'the bar') {
					await foot(page).getByRole('button', { name: 'Delete' }).click();
				} else {
					await screens.tile('b.png').focus();
					await page.keyboard.press('Delete');
				}
				await expect(screens.dialog.getByRole('heading')).toHaveText('Delete 2 files?');

				await finish();

				await expect(screens.dialog.getByRole('heading')).toHaveText('Delete 2 files?');
				await screens.button('Delete').click();
				await expect(screens.dialog).toHaveCount(0);
				expect([disk.has('a.png'), disk.has('b.png'), disk.has(added)]).toEqual([false, false, true]);
			});
		}
	}
});

test.describe('of a folder', () => {
	test('has the same entries on the card and in the tree, and marks the folder', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);

		await screens.folderCard('docs').click(RIGHT);
		await expect(entries(page)).toHaveText(FOLDER);
		await expect(menu(page)).toHaveAccessibleName('Actions for docs');
		await expect(screens.folderCard('docs')).toHaveClass(/has-menu/);
		await page.keyboard.press('Escape');
		await expect(screens.folderCard('docs').getByRole('button', { name: 'docs', exact: true })).toBeFocused();
		await expect(page.locator('.has-menu')).toHaveCount(0);

		await node(screens, 'docs').click(RIGHT);
		await expect(entries(page)).toHaveText(FOLDER);
		await page.keyboard.press('Escape');
		await expect(node(screens, 'docs')).toBeFocused();
	});

	test('leaves the chosen files as they are', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await chooseTwo(screens);

		await screens.folderCard('docs').click(RIGHT);

		await expect(foot(page)).toContainText('2 chosen');
	});

	test('offers only Open for the main folder', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.open('docs');

		await node(screens, 'Library').click(RIGHT);
		await expect(entries(page)).toHaveText(['Open']);
		await entry(page, 'Open').click();

		await expect(screens.tiles).toHaveCount(5);
	});

	test('opens, renames, moves and deletes from the card', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.folderCard('docs').click(RIGHT);
		await entry(page, 'Open').click();
		await expect(screens.crumbs.locator('strong')).toHaveText('docs');

		await screens.folderCard('deep').click(RIGHT);
		await entry(page, 'Rename').click();
		await screens.dialog.getByLabel('Name').fill('low');
		await screens.button('Save').click();
		await expect(screens.folderCard('low')).toBeVisible();
		expect(disk.list('docs')).toEqual(['low']);

		await screens.folderCard('low').click(RIGHT);
		await entry(page, 'Move').click();
		await screens.dialog.getByRole('button', { name: 'photos', exact: true }).click();
		await screens.button('Move here').click();
		await expect(screens.folderCard('low')).toHaveCount(0);
		expect(disk.list('photos')).toEqual(['low']);

		await node(screens, 'photos').click();
		await screens.folderCard('low').click(RIGHT);
		await entry(page, 'Delete').click();
		await expect(screens.dialog.getByRole('heading')).toHaveText('Delete low?');
		await screens.button('Delete').click();
		await expect(screens.folderCard('low')).toHaveCount(0);
		expect(disk.list('photos')).toEqual([]);
	});

	/** Opens docs/deep. That no answer was an error is checked by every test: the browser would print it. */
	async function openDeep(page: Page, lib: string, disk: Disk): Promise<Screens> {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.open('docs');
		await screens.open('deep');
		await expect(node(screens, 'deep')).toHaveAttribute('aria-current', 'true');

		return screens;
	}

	async function expectNoError(screens: Screens): Promise<void> {
		await expect(screens.main).toHaveAttribute('aria-busy', 'false');
		await expect(screens.notice).toHaveCount(0);
		await expect(screens.page.getByRole('alert')).toHaveCount(0);
	}

	for (const [which, name, crumbs, path] of [
		['the open folder', 'deep', 'Library/docs/new', 'docs/new/x.png'],
		['the folder above', 'docs', 'Library/new/deep', 'new/deep/x.png'],
	] as const) {
		test(`follows ${which} when it is renamed in the tree`, async ({ page, lib, disk }) => {
			const screens = await openDeep(page, lib, disk);
			await node(screens, name).click(RIGHT);
			await expect(entries(page)).toHaveText(FOLDER);

			await entry(page, 'Rename').click();
			await screens.dialog.getByLabel('Name').fill('new');
			await screens.button('Save').click();

			await expect(screens.crumbs).toHaveText(crumbs);
			await expect(screens.tile('x.png')).toBeVisible();
			await expect(node(screens, 'new')).toBeVisible();
			await expect(node(screens, name)).toHaveCount(0);
			await expectNoError(screens);
			expect(disk.has(path)).toBe(true);
		});
	}

	for (const [which, name, crumbs, path] of [
		['the open folder', 'deep', 'Library/photos/deep', 'photos/deep/x.png'],
		['the folder above', 'docs', 'Library/photos/docs/deep', 'photos/docs/deep/x.png'],
	] as const) {
		test(`follows ${which} when it is moved in the tree`, async ({ page, lib, disk }) => {
			const screens = await openDeep(page, lib, disk);
			await node(screens, name).click(RIGHT);
			await expect(entries(page)).toHaveText(FOLDER);

			await entry(page, 'Move').click();
			await screens.dialog.getByRole('button', { name: 'photos', exact: true }).click();
			await screens.button('Move here').click();

			await expect(screens.crumbs).toHaveText(crumbs);
			await expect(screens.tile('x.png')).toBeVisible();
			await expect(node(screens, 'deep')).toHaveAttribute('aria-current', 'true');
			await expectNoError(screens);
			expect(disk.has(path)).toBe(true);
		});
	}

	for (const [which, name, parent] of [['the open folder', 'deep', 'docs'], ['the folder above', 'docs', 'Library']] as const) {
		test(`goes to the parent when ${which} is deleted in the tree`, async ({ page, lib, disk }) => {
			const screens = await openDeep(page, lib, disk);
			await node(screens, name).click(RIGHT);
			await expect(entries(page)).toHaveText(FOLDER);

			await entry(page, 'Delete').click();
			await screens.button('Delete').click();

			await expect(screens.crumbs.locator('strong')).toHaveText(parent);
			await expect(node(screens, name)).toHaveCount(0);
			await expect(node(screens, parent)).toHaveAttribute('aria-current', 'true');
			await expectNoError(screens);
			expect(disk.has('docs/deep')).toBe(false);
		});
	}
});

test.describe('of the space between the files', () => {
	test('offers a new folder and an upload', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		const { x, y } = await emptySpace(screens);

		await page.mouse.click(x, y, RIGHT);
		await expect(entries(page)).toHaveText(['New folder', 'Upload']);
		await expect(menu(page)).toHaveAccessibleName('Actions for Library');
		await entry(page, 'New folder').click();
		await screens.dialog.getByLabel('Name').fill('fresh');
		await screens.button('Create').click();
		await expect(screens.folderCard('fresh')).toBeVisible();

		await page.mouse.click(x, y, RIGHT);
		const chooser = page.waitForEvent('filechooser');
		await entry(page, 'Upload').click();
		await (await chooser).setFiles(upload('up.png', solid(9, 9)));
		await expect(screens.tile('up.png')).toBeVisible();
		expect([disk.has('fresh'), disk.has('up.png')]).toEqual([true, true]);
	});

	test('works on the words of an empty folder too, and in the folder that is open', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.open('photos');

		await page.getByText('This folder is empty').click(RIGHT);
		await expect(entries(page)).toHaveText(['New folder', 'Upload']);
		await entry(page, 'New folder').click();
		await screens.dialog.getByLabel('Name').fill('inside');
		await screens.button('Create').click();

		await expect(screens.folderCard('inside')).toBeVisible();
		expect(disk.list('photos')).toEqual(['inside']);
	});

	for (const [only, expected] of [['View,CreateFolder', 'New folder'], ['View,Upload', 'Upload']] as const) {
		test(`offers only "${expected}" with ${only}`, async ({ page, lib }) => {
			await openLibrary(page, lib, { only });

			await page.getByText('This folder is empty').click(RIGHT);

			await expect(entries(page)).toHaveText([expected]);
		});
	}

	test('leaves the click to the browser when the user may only view, also in an empty folder', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, { only: 'View' });
		const { x, y } = await emptySpace(screens);

		expect(await isTaken(page, () => page.mouse.click(x, y, RIGHT))).toBe(false);
		await expect(menu(page)).toHaveCount(0);
		await page.keyboard.press('Escape');
		await screens.open('photos');
		expect(await isTaken(page, () => page.getByText('This folder is empty').click(RIGHT))).toBe(false);

		await expect(menu(page)).toHaveCount(0);
	});

	for (const [where, find] of [
		['a heading', (page) => page.getByRole('heading', { name: 'Files' })],
		['the search field', (page) => page.getByRole('searchbox')],
		['the path', (page) => page.locator('.crumbs strong')],
		['the footer', (page) => page.locator('.foot > span')],
	] as [string, (page: Page) => Locator][]) {
		test(`leaves a click on ${where} to the browser`, async ({ page, lib, disk }) => {
			seed(disk);
			await openLibrary(page, lib);

			expect(await isTaken(page, () => find(page).click(RIGHT))).toBe(false);

			await expect(menu(page)).toHaveCount(0);
		});
	}

	for (const [name, find] of [
		['Rename', (page) => page.getByLabel('Name', { exact: true })],
		['Delete', (page) => page.locator('dialog[open]').getByRole('heading')],
		['Edit picture', (page) => page.locator('dialog[open] output')],
	] as [string, (page: Page) => Locator][]) {
		test(`leaves a click in the dialog of "${name}" to the browser`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tile('a.png').click(RIGHT);
			await entry(page, name).click();
			await expect(screens.dialog).toBeVisible();

			expect(await isTaken(page, () => find(page).click(RIGHT))).toBe(false);

			await expect(menu(page)).toHaveCount(0);
		});
	}

	test('leaves a text that was selected to the browser, so that it can be copied', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.open('photos');
		const words = page.getByText('This folder is empty');
		await words.evaluate((element) => window.getSelection()?.selectAllChildren(element));

		expect(await isTaken(page, () => words.click(RIGHT))).toBe(false);

		await expect(menu(page)).toHaveCount(0);
		expect(await page.evaluate(() => window.getSelection()?.toString())).toContain('This folder is empty');
	});
});

test.describe('within the window', () => {
	test('opens at the pointer, and to the other side of it where there is no room', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		const tile = await boxOf(screens.tile('a.png'));
		await page.mouse.click(tile.x + 20, tile.y + 20, RIGHT);
		const first = await boxOf(menu(page));
		expect(Math.abs(first.x - tile.x - 20)).toBeLessThanOrEqual(1);
		expect(Math.abs(first.y - tile.y - 20)).toBeLessThanOrEqual(1);
		await page.keyboard.press('Escape');

		// Without the details beside them the files reach the right edge.
		await page.setViewportSize({ width: 900, height: 720 });
		await screens.details.getByRole('button', { name: 'Close' }).click();
		const last = await screens.tiles.evaluateAll((tiles) => tiles
			.map((element) => element.getBoundingClientRect())
			.map(({ right, top }) => ({ x: right - 4, y: top + 20 }))
			.reduce((a, b) => (b.x > a.x ? b : a)));
		await page.mouse.click(last.x, last.y, RIGHT);
		const box = await boxOf(menu(page));
		expect(last.x + box.width).toBeGreaterThan(892);
		// The pointer is given in whole pixels, and the width of the menu is rounded: less than 1 and at most 0.5.
		expect(Math.abs(box.x + box.width - last.x)).toBeLessThanOrEqual(1.5);
	});

	/** Right-clicks on whatever lies nearest to each edge and corner. */
	async function expectRoomEverywhere(page: Page, at: Place, offset: Point): Promise<void> {
		const points = await at.locator('.tile, .folder, .node').evaluateAll((all) => {
			const seen = all
				.map((element) => element.getBoundingClientRect())
				.flatMap(({ left, top, right, bottom }) => [left + 4, right - 4].flatMap((x) => [top + 4, bottom - 4].map((y) => ({ x, y }))))
				.filter(({ x, y }) => document.elementFromPoint(x, y)?.closest('.tile, .folder, .node'));
			const most = (value: (point: { x: number; y: number }) => number): { x: number; y: number } => seen.reduce((a, b) => (value(b) > value(a) ? b : a));

			return [most(({ x }) => x), most(({ x }) => -x), most(({ y }) => y), most(({ y }) => -y), most(({ x, y }) => x + y), most(({ x, y }) => y - x)];
		});
		for (const { x, y } of points) {
			await page.mouse.click(offset.x + x, offset.y + y, RIGHT);
			await expect(menu(at)).toHaveCount(1);
			expect(await room(at), `at ${Math.round(x)}, ${Math.round(y)}`).toBeGreaterThanOrEqual(EDGE);
			await page.keyboard.press('Escape');
			await expect(menu(at)).toHaveCount(0);
		}
	}

	test('stays inside at every edge', async ({ page, lib, disk }) => {
		for (let index = 0; index < 40; index++) {
			disk.put(`n${index}.png`, solid(8, 8)).folderOf(`folder-${index}`);
		}
		const screens = await openLibrary(page, lib);
		await expect(node(screens, 'folder-1')).toBeVisible();

		await expectRoomEverywhere(page, page, { x: 0, y: 0 });
		await screens.main.evaluate((element) => element.scrollTo(0, element.scrollHeight));
		await expectRoomEverywhere(page, page, { x: 0, y: 0 });
	});

	test('stays inside the frame of the picker', async ({ page, lib, disk }) => {
		for (let index = 0; index < 40; index++) {
			disk.put(`n${index}.png`, solid(8, 8));
		}
		disk.folderOf('sub');
		const frame = await openPicker(page, lib, { multiple: true });
		await expect(frame.locator('.node')).toHaveCount(2);
		const { x, y } = await boxOf(page.locator('dialog iframe'));

		await expectRoomEverywhere(page, frame, { x, y });
	});

	test('can be scrolled in a window that is lower than it, and every entry can be reached', async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize({ width: 700, height: 250 });
		const screens = await openLibrary(page, lib);
		await screens.tile('a.png').click({ ...RIGHT, position: { x: 10, y: 5 } });
		await expect(menu(page)).toBeFocused();

		expect(await room(page)).toBeGreaterThanOrEqual(EDGE);
		expect(await menu(page).evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true);
		await page.keyboard.press('End');
		await expect(entry(page, 'Delete')).toBeFocused();
		await expect(entry(page, 'Delete')).toBeInViewport({ ratio: 0.9 });
		await page.keyboard.press('Home');
		await expect(entry(page, 'Information')).toBeInViewport({ ratio: 0.9 });
		const box = await boxOf(menu(page));
		await page.mouse.move(box.x + 20, box.y + box.height / 2);
		await page.mouse.wheel(0, 400);
		await expect.poll(() => menu(page).evaluate((element) => element.scrollTop)).toBeGreaterThan(20);
		await expect(menu(page)).toHaveCount(1);
		await entry(page, 'Delete').click();
		await expect(screens.dialog.getByRole('heading')).toHaveText('Delete a.png?');
	});

	test('moves no entry when a slow answer adds some, near the bottom of the tree', async ({ page, lib, disk }) => {
		for (let index = 10; index < 50; index++) {
			disk.folderOf(`f${index}`);
		}
		disk.folderOf('z/deep');
		const screens = await openLibrary(page, lib);
		await screens.tree.getByRole('button', { name: 'Open folder z' }).click();
		await expect(node(screens, 'deep')).toBeVisible();
		await screens.tree.evaluate((element) => element.scrollTo(0, element.scrollHeight));
		const { arrived, release } = await hold(page, (values) => values.get('r') === 'items' && values.has('perPage'));
		const places = (): Promise<Record<string, [number, number]>> => entries(page).evaluateAll((all) =>
			Object.fromEntries(all.map((element) => [element.textContent?.trim() ?? '', [Math.round(element.getBoundingClientRect().x), Math.round(element.getBoundingClientRect().y)]])));

		await node(screens, 'deep').click(RIGHT);
		await arrived;
		await page.waitForTimeout(200);
		const before = await places();
		const open = 'Open' in before ? await boxOf(entry(page, 'Open')) : null;
		release();
		await expect(entries(page)).toHaveText(FOLDER);

		expect(await room(page)).toBeGreaterThanOrEqual(EDGE);
		expect(await places()).toMatchObject(before);
		if (open !== null) {
			const under = await page.evaluate(([x, y]) => document.elementFromPoint(x, y)?.closest('[role=menuitem]')?.textContent?.trim(), [open.x + open.width / 2, open.y + open.height / 2] as const);
			expect(under).toBe('Open');
		}
	});
});

test.describe('closes', () => {
	async function openOn(page: Page, lib: string, disk: Disk, name = 'a.png'): Promise<Screens> {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile(name).click(RIGHT);
		await expect(menu(page)).toBeFocused();

		return screens;
	}

	test('with a click on another file, which is chosen', async ({ page, lib, disk }) => {
		const screens = await openOn(page, lib, disk, 'd.png');

		await screens.tile('a.png').click();

		await expect(menu(page)).toHaveCount(0);
		await expect(screens.tile('a.png')).toHaveAttribute('aria-selected', 'true');
	});

	test('with a click on nothing', async ({ page, lib, disk }) => {
		const screens = await openOn(page, lib, disk);
		const { x, y } = await emptySpace(screens);

		await page.mouse.click(x, y);

		await expect(menu(page)).toHaveCount(0);
	});

	test('when the files are scrolled', async ({ page, lib, disk }) => {
		for (let index = 0; index < 40; index++) {
			disk.put(`n${index}.png`, solid(8, 8));
		}
		const screens = await openLibrary(page, lib);
		await screens.tiles.first().click(RIGHT);
		await expect(menu(page)).toBeFocused();
		const { x, y } = await emptySpace(screens);

		await page.mouse.move(x, y);
		await page.mouse.wheel(0, 200);

		await expect(menu(page)).toHaveCount(0);
		await expect(screens.tiles.first()).toBeFocused();
	});

	test('when the window gets another size', async ({ page, lib, disk }) => {
		await openOn(page, lib, disk);

		await page.setViewportSize({ width: 1100, height: 700 });

		await expect(menu(page)).toHaveCount(0);
	});

	test('when the list changes under it, and the focus stays with the file', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		const { arrived, release } = await hold(page, (values) => values.get('r') === 'items');
		await page.getByLabel('Sort').selectOption('largest');
		await arrived;
		disk.put('new.png', solid(9, 9));
		await screens.tile('b.png').click(RIGHT);
		await expect(menu(page)).toBeVisible();

		release();

		await expect(screens.tile('new.png')).toBeVisible();
		await expect(menu(page)).toHaveCount(0);
		await expect(screens.tile('b.png')).toBeFocused();
	});

	test('with Escape in the picker, which stays open', async ({ page, lib, disk }) => {
		seed(disk);
		const frame = await openPicker(page, lib);
		await tileIn(frame, 'a.png').click(RIGHT);
		await expect(menu(frame)).toBeFocused();

		await page.keyboard.press('Escape');

		await expect(menu(frame)).toHaveCount(0);
		await expect(page.locator('dialog[open]')).toHaveCount(1);
		await expect(page.locator('#result')).toHaveText('');
		await expect(tileIn(frame, 'a.png')).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(page.locator('dialog')).toHaveCount(0);
		await expect(page.locator('#result')).toHaveText('null');
	});

	test('with Escape over the drawer of a narrow screen, which stays open', async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize({ width: 360, height: 640 });
		const screens = await openLibrary(page, lib);
		await page.getByRole('button', { name: 'Show folders' }).click();
		await node(screens, 'docs').click(RIGHT);
		await expect(entries(page)).toHaveText(FOLDER);

		await page.keyboard.press('Escape');

		await expect(menu(page)).toHaveCount(0);
		await expect(screens.tree).toBeVisible();
	});
});

test.describe('with the keyboard', () => {
	for (const key of ['Shift+F10', 'ContextMenu']) {
		test(`opens on a file with ${key}, on its first entry`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tile('b.png').focus();

			await page.keyboard.press(key);

			await expect(entries(page)).toHaveText(FILE);
			await expect(entry(page, 'Information')).toBeFocused();
			await expect(screens.tile('b.png')).toHaveAttribute('aria-selected', 'true');
			expect(Math.abs((await boxOf(menu(page))).x - (await boxOf(screens.tile('b.png'))).x)).toBeLessThanOrEqual(1);
			expect(await room(page)).toBeGreaterThanOrEqual(EDGE);
		});
	}

	test('opens on a folder, a folder in the tree and several files', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.folderCard('docs').getByRole('button', { name: 'docs', exact: true }).focus();
		await page.keyboard.press('Shift+F10');
		await expect(entry(page, 'Open')).toBeFocused();
		await expect(entries(page)).toHaveText(FOLDER);
		await page.keyboard.press('Escape');

		await node(screens, 'photos').focus();
		await page.keyboard.press('Shift+F10');
		await expect(menu(page)).toHaveAccessibleName('Actions for photos');
		await expect(entry(page, 'Open')).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(node(screens, 'photos')).toBeFocused();

		await chooseTwo(screens);
		await page.keyboard.press('Shift+F10');
		await expect(entries(page)).toHaveText(['Move', 'Delete']);
		await expect(entry(page, 'Move')).toBeFocused();
	});

	test('goes through the entries with the arrows, Home and End, and round at the ends', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tile('a.png').focus();
		await page.keyboard.press('Shift+F10');

		for (const [key, name] of [
			['ArrowDown', 'Edit picture'], ['ArrowDown', 'Copy address'], ['ArrowUp', 'Edit picture'], ['Home', 'Information'],
			['ArrowUp', 'Delete'], ['ArrowDown', 'Information'], ['End', 'Delete'],
		] as const) {
			await page.keyboard.press(key);
			await expect(entry(page, name), `after ${key}`).toBeFocused();
		}
	});

	test('starts at the first or the last entry with an arrow after a right click', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		for (const [key, name] of [['ArrowDown', 'Information'], ['ArrowUp', 'Delete']] as const) {
			await screens.tile('a.png').click(RIGHT);
			await expect(menu(page)).toBeFocused();
			await page.keyboard.press(key);
			await expect(entry(page, name)).toBeFocused();
			await page.keyboard.press('Escape');
		}
	});

	test('finds an entry by its first letter in Vietnamese, without its accents', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, { locale: 'vi' });
		await screens.tile('a.png').click(RIGHT);
		await expect(entries(page)).toHaveText(['Thông tin', 'Sửa ảnh', 'Chép địa chỉ', 'Tải về', 'Đổi tên', 'Di chuyển', 'Nhân bản', 'Xoá']);

		for (const [letter, name] of [['d', 'Đổi tên'], ['d', 'Di chuyển'], ['d', 'Đổi tên'], ['t', 'Thông tin'], ['t', 'Tải về'], ['x', 'Xoá'], ['q', 'Xoá']] as const) {
			await page.keyboard.press(letter);
			await expect(entry(page, name), `after ${letter}`).toBeFocused();
		}
	});

	for (const key of ['Enter', 'Space']) {
		test(`does what the entry says with ${key}, once`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tile('a.png').focus();
			await page.keyboard.press('Shift+F10');
			await page.keyboard.press('End');
			await page.keyboard.press(key);

			await expect(screens.dialog.getByRole('heading')).toHaveText('Delete a.png?');
			await expect(screens.button('Cancel')).toBeFocused();
			await expect(menu(page)).toHaveCount(0);
			expect(disk.has('a.png')).toBe(true);
		});
	}

	test('leaves the key to the browser where there is no menu', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.search.focus();

		const isLeft = await screens.search.evaluate((field) => field.dispatchEvent(new KeyboardEvent('keydown', { key: 'F10', shiftKey: true, bubbles: true, cancelable: true })));

		expect(isLeft).toBe(true);
		await expect(menu(page)).toHaveCount(0);
	});
});

test.describe('beside the "…" menu', () => {
	test('is the only menu that is open', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		const more = screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' });
		const { x, y } = await emptySpace(screens);
		const all = page.locator('.menu');

		for (const [open, label] of [
			[() => screens.tile('c.png').click(RIGHT), 'Actions for c.png'],
			[() => screens.folderCard('photos').click(RIGHT), 'Actions for photos'],
			[() => node(screens, 'docs').click(RIGHT), 'Actions for docs'],
			[() => page.mouse.click(x, y, RIGHT), 'Actions for Library'],
		] as [() => Promise<void>, string][]) {
			await more.click();
			await expect(more).toHaveAttribute('aria-expanded', 'true');
			await expect(menu(page)).toHaveCount(0);
			await expect(all).toHaveCount(1);

			await open();
			await expect(menu(page)).toHaveAccessibleName(label);
			await expect(all).toHaveCount(1);
			await expect(more).toHaveAttribute('aria-expanded', 'false');
		}
	});

	test('replaces the menu before it, and holds the focus', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);

		for (const name of ['d.png', 'b.png', 'a.png']) {
			await screens.tile(name).click(RIGHT);
			await expect(menu(page)).toHaveAccessibleName(`Actions for ${name}`);
			await expect(menu(page)).toHaveCount(1);
			await expect(menu(page)).toBeFocused();
		}
		await page.keyboard.press('ArrowDown');
		await page.keyboard.press('Shift+F10');
		await expect(menu(page)).toHaveCount(1);
	});

	test('does not find that one open again after the folder was opened and left', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' }).click();
		await expect(page.locator('.menu')).toHaveCount(1);

		await node(screens, 'docs').click();
		await expect(screens.folderCard('deep')).toBeVisible();
		await node(screens, 'Library').click();

		await expect(screens.folderCard('docs')).toBeVisible();
		await expect(page.locator('.menu')).toHaveCount(0);
		await expect(screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' })).toHaveAttribute('aria-expanded', 'false');
	});
});

test.describe('goes by the permissions', () => {
	test('of a user who may only view', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, { only: 'View' });

		await screens.tile('a.png').click(RIGHT);
		await expect(entries(page)).toHaveText(['Information', 'Copy address', 'Download']);
		await screens.folderCard('docs').click(RIGHT);
		await expect(entries(page)).toHaveText(['Open']);
		await node(screens, 'docs').click(RIGHT);
		await expect(entries(page)).toHaveText(['Open']);
	});

	test('and leaves several files to the browser when nothing works for them', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, { only: 'View' });
		await chooseTwo(screens);

		expect(await isTaken(page, () => screens.tile('a.png').click(RIGHT))).toBe(false);

		await expect(menu(page)).toHaveCount(0);
		await expect(foot(page)).toContainText('2 chosen');
	});

	const limited = (folders: Record<string, string>): { folders: string } => ({ folders: JSON.stringify(folders) });

	test('of the folder that holds the one in the tree: fewer than on the screen', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, limited({ docs: 'View' }));
		await screens.tree.getByRole('button', { name: 'Open folder docs' }).click();
		const asked = page.waitForResponse((response) => response.url().includes('perPage=1'));

		await node(screens, 'deep').click(RIGHT);
		await (await asked).finished();

		await page.waitForTimeout(200);
		await expect(entries(page)).toHaveText(['Open']);
	});

	test('of the folder that holds the one in the tree: more than on the screen', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, { only: 'View', ...limited({ docs: 'View,Rename' }) });
		await screens.tree.getByRole('button', { name: 'Open folder docs' }).click();

		await node(screens, 'deep').click(RIGHT);
		await expect(entries(page)).toHaveText(['Open', 'Rename']);
		await entry(page, 'Rename').click();
		await screens.dialog.getByLabel('Name').fill('low');
		await screens.button('Save').click();

		await expect(node(screens, 'low')).toBeVisible();
		expect(disk.list('docs')).toEqual(['low']);
	});

	test('of the folder in the tree itself, when it has its own', async ({ page, lib, disk }) => {
		seed(disk);
		// Nothing in docs may be changed, and neither may docs: the server refuses all three.
		const screens = await openLibrary(page, lib, limited({ docs: 'View' }));

		await node(screens, 'docs').click(RIGHT);

		await expect(menu(page)).toBeVisible();
		await page.waitForTimeout(200);
		await expect(entries(page)).toHaveText(['Open']);
	});

	test.describe('in the tree, which are asked for first', () => {
		/** Right-clicks on docs/deep while the answer about docs is held back. */
		async function askSlowly(page: Page, lib: string, disk: Disk): Promise<{ screens: Screens; release: () => void }> {
			seed(disk);
			const screens = await openLibrary(page, lib);
			await screens.tree.getByRole('button', { name: 'Open folder docs' }).click();
			await expect(node(screens, 'deep')).toBeVisible();
			const { arrived, release } = await hold(page, (values) => values.get('r') === 'items' && values.has('perPage'));
			await node(screens, 'deep').click(RIGHT);
			await arrived;

			return { screens, release };
		}

		test('shows every entry at once when the answer comes', async ({ page, lib, disk }) => {
			const { release } = await askSlowly(page, lib, disk);
			await expect(menu(page)).toHaveCount(0);

			release();

			await expect(entries(page)).toHaveText(FOLDER);
		});

		test('shows only Open after a second, also when the answer comes later', async ({ page, lib, disk }) => {
			const { release } = await askSlowly(page, lib, disk);
			await expect(entries(page)).toHaveText(['Open']);
			const answer = page.waitForResponse((response) => response.url().includes('perPage=1'));

			release();
			await (await answer).finished();

			await page.waitForTimeout(300);
			await expect(entries(page)).toHaveText(['Open']);
		});

		for (const [what, act] of [
			['a click', (screens) => screens.tile('a.png').click()],
			['a key', (screens) => screens.page.keyboard.press('ArrowDown')],
		] as [string, (screens: Screens) => Promise<void>][]) {
			test(`shows no menu after ${what} meanwhile`, async ({ page, lib, disk }) => {
				const { screens, release } = await askSlowly(page, lib, disk);
				await act(screens);

				release();

				// Longer than the second after which it would come without an answer.
				await page.waitForTimeout(1300);
				await expect(menu(page)).toHaveCount(0);
			});
		}

		test('shows the menu of a file that was asked for meanwhile, and no other', async ({ page, lib, disk }) => {
			const { screens, release } = await askSlowly(page, lib, disk);
			await screens.tile('a.png').click(RIGHT);

			release();

			await page.waitForTimeout(1300);
			await expect(menu(page)).toHaveCount(1);
			await expect(menu(page)).toHaveAccessibleName('Actions for a.png');
		});
	});

	test('of a folder in the tree while the folder that holds it is still being opened', async ({ page, lib, disk }) => {
		seed(disk);
		const screens = await openLibrary(page, lib, limited({ docs: 'View' }));
		await screens.tree.getByRole('button', { name: 'Open folder docs' }).click();
		await expect(node(screens, 'deep')).toBeVisible();
		const { arrived, release } = await hold(page, (values) => values.get('r') === 'items' && values.get('folder') === 'docs' && !values.has('perPage'));
		await node(screens, 'docs').click();
		await arrived;

		await node(screens, 'deep').click(RIGHT);

		await expect(menu(page)).toBeVisible();
		await page.waitForTimeout(200);
		await expect(entries(page)).toHaveText(['Open']);
		release();
	});

	test('of nobody when the question for them fails: there is only Open', async ({ page, lib, disk, messages }) => {
		messages.allow(/500/);
		seed(disk);
		const screens = await openLibrary(page, lib);
		await screens.tree.getByRole('button', { name: 'Open folder docs' }).click();
		await page.route((url) => url.searchParams.has('perPage'), (handler) => handler.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"It failed.","code":"server"}' }));
		const asked = page.waitForResponse((response) => response.url().includes('perPage=1'));

		await node(screens, 'deep').click(RIGHT);
		expect((await asked).status()).toBe(500);

		await page.waitForTimeout(200);
		await expect(entries(page)).toHaveText(['Open']);
		await expect(screens.notice).toHaveCount(0);
		await entry(page, 'Open').click();
		await expect(screens.tile('x.png')).toBeVisible();
	});
});

test.describe('and the floes', () => {
	for (const [on, name, button] of [['delete', 'Delete', 'Delete'], ['rename', 'Rename', 'Save'], ['move', 'Move', 'Move here']] as const) {
		for (const kind of ['question', 'refusal'] as const) {
			test(`shows the ${kind} after ${name}, readable in the dark example of the documentation`, async ({ page, lib, disk, messages }) => {
				messages.allow(/409/);
				seed(disk);
				const rule = kind === 'question' ? { on: [on], ask: 'The home page uses it.', button: 'Do it' } : { on: [on], refuse: 'The home page needs it.' };
				const screens = await openLibrary(page, lib, { styles: own(disk, lib, 'theme.css', documentedDark()), floes: JSON.stringify([rule]) });
				await screens.tile('a.png').click(RIGHT);
				await page.keyboard.press('End');
				await expect.poll(() => weakTexts(menu(page))).toEqual([]);

				await entry(page, name).click();
				if (on === 'rename') {
					await screens.dialog.getByLabel('Name').fill('new.png');
				} else if (on === 'move') {
					await screens.dialog.getByRole('button', { name: 'photos', exact: true }).click();
				}
				await screens.button(button).click();

				await expect(screens.dialog.getByRole('alert')).toHaveText(kind === 'question' ? 'The home page uses it.' : 'The home page needs it.');
				expect(disk.has('a.png')).toBe(true);
				await expect(screens.button(kind === 'question' ? 'Do it' : button)).toBeEnabled();
				await page.mouse.move(0, 0);
				await expect.poll(() => weakTexts(screens.dialog)).toEqual([]);

				await screens.button(kind === 'question' ? 'Do it' : 'Cancel').click();
				await expect(screens.dialog).toHaveCount(0);
				expect(disk.has('a.png')).toBe(kind === 'refusal');
				if (kind === 'refusal') {
					await expect(screens.tile('a.png')).toBeFocused();
				}
			});
		}
	}
});

/** Buttons and links with words, in their order. */
const offered = (part: Locator): Promise<string[]> =>
	part.locator('button, a').evaluateAll((all) => all.map((element) => element.getAttribute('aria-label') ?? element.textContent?.trim() ?? ''));

test.describe('the panel, the bar and the "…" menu', () => {
	for (const [only, panel, bar, card] of [
		['View,Upload,CreateFolder,Rename,Move,Copy,Delete,EditImage,EditDetails', FILE.slice(1), ['Move', 'Delete'], ['Rename', 'Move', 'Delete']],
		['View', ['Copy address', 'Download'], [], []],
		['View,Rename', ['Copy address', 'Download', 'Rename'], [], ['Rename']],
		['View,Move', ['Copy address', 'Download', 'Move'], ['Move'], ['Move']],
		['View,Copy', ['Copy address', 'Download', 'Duplicate'], [], []],
		['View,Delete', ['Copy address', 'Download', 'Delete'], ['Delete'], ['Delete']],
		['View,EditImage', ['Edit picture', 'Copy address', 'Download'], [], []],
	] as [string, string[], string[], string[]][]) {
		test(`offer what they did before with ${only}`, async ({ page, lib, disk }) => {
			seed(disk);
			const screens = await openLibrary(page, lib, { only });

			await screens.choose('a.png');
			await expect(screens.details).toBeVisible();
			expect(await offered(screens.details)).toEqual(['Close', ...panel]);
			await screens.tile('b.png').click({ modifiers: ['ControlOrMeta'] });
			await expect(foot(page)).toContainText('2 chosen');
			expect(await offered(foot(page))).toEqual([...bar, 'Clear']);
			const more = screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' });
			await expect(more).toHaveCount(card.length > 0 ? 1 : 0);
			if (card.length > 0) {
				await more.click();
				expect(await offered(screens.folderCard('docs').locator('.menu'))).toEqual(card);
			}
		});
	}
});
