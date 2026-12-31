/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Locator, Page } from '@playwright/test';
import { arrowOf, colourOf, documentedDark, own, pressesOn, weakTexts } from './look';
import { coveredOnTheWayBack, detailsTakeTouches, dropFiles, expect, expectNameAndCloseAfterScrolling, LONG_NAME, openLibrary, places, test, upload } from './support';
import { quarters, readPng, solid } from './png';

/** Whether anything can be scrolled sideways: the page, or the part with the files. */
async function sidewaysOverflow(page: Page): Promise<{ page: number; main: number }> {
	return page.evaluate(() => ({
		page: document.documentElement.scrollWidth - window.innerWidth,
		main: (document.querySelector('main.main') as HTMLElement).scrollWidth - (document.querySelector('main.main') as HTMLElement).clientWidth,
	}));
}

test('runs on a small screen', async ({ page }) => {
	await page.goto('/page.html');

	expect(page.viewportSize()?.width).toBeLessThanOrEqual(760);
	expect(await page.evaluate(() => 'ontouchstart' in window)).toBe(true);
});

test('keeps the folders in a drawer that opens with a button and closes again', async ({ page, lib, disk }) => {
	disk.put('a/in-a.png', solid(8, 8)).put('z/in-z.png', solid(8, 8)).put('top.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await expect(screens.tree).toBeHidden();

	await page.getByRole('button', { name: 'Show folders' }).click();

	await expect(screens.tree).toBeVisible();
	await expect(page.locator('.shade')).toBeVisible();
	await expect(page.getByRole('button', { name: 'Show folders' })).toHaveAttribute('aria-expanded', 'true');
	await screens.tree.getByRole('button', { name: 'a', exact: true }).click();
	await expect(screens.tree).toBeHidden();
	await expect(screens.crumbs).toContainText('Library/a');
	expect(await screens.names()).toEqual(['in-a.png']);

	await page.getByRole('button', { name: 'Show folders' }).click();
	await expect(screens.tree).toBeVisible();
	await page.locator('.shade').click({ position: { x: 340, y: 300 } });
	await expect(screens.tree).toBeHidden();
	await page.getByRole('button', { name: 'Show folders' }).click();
	await page.keyboard.press('Escape');
	await expect(screens.tree).toBeHidden();
});

test('puts the drawer inside the screen', async ({ page, lib, disk }) => {
	disk.folderOf('a');
	const screens = await openLibrary(page, lib);

	await page.getByRole('button', { name: 'Show folders' }).click();

	// It slides in: wait until it stops.
	await expect.poll(async () => (await screens.tree.boundingBox())?.x).toBe(0);
	const box = (await screens.tree.boundingBox()) as { x: number; y: number; width: number; height: number };
	const view = page.viewportSize() as { width: number; height: number };
	expect(box.x).toBeGreaterThanOrEqual(0);
	expect(box.x + box.width).toBeLessThanOrEqual(view.width);
	expect(box.height).toBeGreaterThanOrEqual(view.height - 2);
});

test('shows the details of a file on the whole screen above the footer, and can be closed', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40));
	const screens = await openLibrary(page, lib);

	await screens.tile('cat.png').click();

	await expect(screens.details).toBeVisible();
	const panel = (await screens.details.boundingBox()) as { x: number; y: number; width: number; height: number };
	const view = page.viewportSize() as { width: number; height: number };
	const foot = (await page.locator('.foot').boundingBox()) as { y: number; height: number };
	expect([panel.x, panel.y]).toEqual([0, 0]);
	expect(panel.width).toBeCloseTo(view.width, 0);
	expect(panel.y + panel.height).toBeCloseTo(foot.y, 0);
	expect(foot.y + foot.height).toBeCloseTo(view.height, 0);
	await expect(screens.details).toHaveCSS('border-radius', '0px');
	await detailsTakeTouches(screens);
	// Neither the head nor a file shows through anywhere.
	expect(await screens.details.evaluate((element) => {
		const { width, height } = element.getBoundingClientRect();
		const others: string[] = [];
		for (let x = 10; x < width; x += 20) {
			for (let y = 5; y < height; y += 10) {
				const there = document.elementFromPoint(x, y);
				if (there === null || !element.contains(there)) {
					others.push(`${x} ${y}: ${there?.className}`);
				}
			}
		}

		return others;
	})).toEqual([]);
	await expect(screens.details.getByRole('button', { name: 'Delete' })).toBeVisible();
	await screens.details.getByRole('button', { name: 'Close' }).click();
	await expect(screens.details).toHaveCount(0);
	await expect(screens.tile('cat.png')).toHaveAttribute('aria-selected', 'true');
});

test('does not scroll sideways, whatever is long', async ({ page, lib, disk }) => {
	const long = 'a-very-long-file-name-that-does-not-fit-on-a-phone-screen-at-all-even-if-it-tries-hard.png';
	disk
		.put(long, quarters(60, 40))
		.put('a-folder-with-a-name-that-is-also-too-long-for-the-screen-of-a-phone-really/inner-folder-with-another-long-name/x.png', solid(8, 8))
		.put('short.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	expect((await sidewaysOverflow(page)).page).toBeLessThanOrEqual(0);
	expect((await sidewaysOverflow(page)).main).toBeLessThanOrEqual(0);

	await page.getByRole('button', { name: 'List' }).click();
	expect((await sidewaysOverflow(page)).page).toBeLessThanOrEqual(0);
	expect((await sidewaysOverflow(page)).main).toBeLessThanOrEqual(0);
	await screens.tile(long).click();
	expect((await sidewaysOverflow(page)).page).toBeLessThanOrEqual(0);
	await screens.details.getByRole('button', { name: 'Close' }).click();
	await screens.open('a-folder-with-a-name-that-is-also-too-long-for-the-screen-of-a-phone-really');
	await screens.open('inner-folder-with-another-long-name');
	expect((await sidewaysOverflow(page)).page).toBeLessThanOrEqual(0);
	expect((await sidewaysOverflow(page)).main).toBeLessThanOrEqual(0);
});

test('does not scroll sideways in the editor, and its buttons are on the screen', async ({ page, lib, disk }) => {
	disk.put('pic.png', quarters(120, 80));
	const screens = await openLibrary(page, lib);
	await screens.choose('pic.png');

	await screens.details.getByRole('button', { name: 'Edit picture' }).click();
	await expect(screens.dialog).toHaveClass(/editor/);

	const view = page.viewportSize() as { width: number; height: number };
	expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
	for (const name of ['Cancel', 'Save as a copy', 'Save', 'Turn left', 'Turn right', 'Mirror']) {
		const box = (await screens.dialog.getByRole('button', { name, exact: true }).boundingBox()) as { x: number; y: number; width: number; height: number };
		expect(box.x, name).toBeGreaterThanOrEqual(0);
		expect(box.x + box.width, name).toBeLessThanOrEqual(view.width + 0.5);
		expect(box.y + box.height, name).toBeLessThanOrEqual(view.height + 0.5);
	}
});

test('uploads with the Upload button, which is on the screen and large enough to touch', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib);
	const button = page.getByRole('button', { name: 'Upload' });
	const box = (await button.boundingBox()) as { x: number; y: number; width: number; height: number };
	const view = page.viewportSize() as { width: number; height: number };

	expect(box.x).toBeGreaterThanOrEqual(0);
	expect(box.x + box.width).toBeLessThanOrEqual(view.width);
	expect(box.height).toBeGreaterThanOrEqual(36);
	const chooser = page.waitForEvent('filechooser');
	await button.tap();
	await (await chooser).setFiles(upload('phone.png', solid(10, 10)));

	await expect(screens.tile('phone.png')).toBeVisible();
	expect(disk.list()).toEqual(['phone.png']);
	expect((await sidewaysOverflow(page)).page).toBeLessThanOrEqual(0);
});

test('shows the failure of an upload on the screen', async ({ page, lib }) => {
	await openLibrary(page, lib);

	await dropFiles(page, [upload('run.exe', Buffer.from('MZ'), 'application/octet-stream')]);

	const failed = page.getByRole('alert');
	await expect(failed).toContainText('run.exe was not uploaded');
	const box = (await failed.boundingBox()) as { x: number; width: number };
	expect(box.x).toBeGreaterThanOrEqual(0);
	expect(box.x + box.width).toBeLessThanOrEqual((page.viewportSize() as { width: number }).width);
});

/** Scrolls to it as a finger would, and says whether it can then be touched: on the screen, with nothing over it. */
async function expectTouchable(page: Page, item: Locator, name: string): Promise<void> {
	await item.scrollIntoViewIfNeeded();
	const view = page.viewportSize() as { width: number; height: number };
	const box = (await item.boundingBox()) as { x: number; y: number; width: number; height: number };
	expect(box.x, name).toBeGreaterThanOrEqual(0);
	expect(box.x + box.width, name).toBeLessThanOrEqual(view.width + 0.5);
	expect(await item.evaluate((element) => {
		// The first line of it: between two lines of a link there may be nothing of the link.
		const { x, y, width, height } = element.getClientRects()[0] as DOMRect;
		// The part of it that is on the screen: a button with many words may be higher than that.
		const top = Math.max(0, y);
		const bottom = Math.min(window.innerHeight, y + height);
		const there = document.elementFromPoint(x + width / 2, (top + bottom) / 2);

		return bottom - top > 8 && there !== null && (element === there || element.contains(there));
	}), `${name} can be touched`).toBe(true);
	await item.tap({ trial: true, timeout: 5000 });
}

const LONG_WORD = 'Donaudampfschifffahrtsgesellschaftskapitaensmuetzenabzeichenverordnung';
const LONG_QUESTION = {
	ask: `These pages use it, and each of them will show a gap: ${LONG_WORD}`,
	lines: [['A page with a rather long title that needs more than one line', '/pages/1'], [LONG_WORD, `/pages/${LONG_WORD}`]],
	repeat: 60,
	button: `Yes, I have read all of this and I want to go on although every page will show a gap: ${LONG_WORD}`,
};

test('keeps a long question and a long button in a dialog within 360 pixels, with everything in reach', async ({ page, lib, disk, messages }) => {
	messages.allow(/409/);
	await page.setViewportSize({ width: 360, height: 640 });
	disk.put('cat.png', quarters(60, 40));
	const screens = await openLibrary(page, lib, { floes: JSON.stringify([{ on: ['delete'], ...LONG_QUESTION }]) });
	await screens.tile('cat.png').click();
	await screens.details.getByRole('button', { name: 'Delete' }).tap();

	await screens.button('Delete').tap();

	await expect(screens.dialog.locator('.questions li')).toHaveCount(120);
	expect(await screens.dialog.evaluate((dialog) => dialog.scrollWidth - dialog.clientWidth)).toBeLessThanOrEqual(0);
	expect((await sidewaysOverflow(page)).page).toBeLessThanOrEqual(0);
	await expectTouchable(page, screens.dialog.locator('.questions p'), 'the question');
	await expectTouchable(page, screens.dialog.locator('.questions a').first(), 'the first line');
	await expectTouchable(page, screens.dialog.locator('.questions a').last(), 'the last line');
	await expectTouchable(page, screens.button('Cancel'), 'Cancel');
	await expectTouchable(page, screens.button(/^Yes, I have read/), 'the button to go on');
	await screens.button(/^Yes, I have read/).tap();
	await expect(screens.dialog).toHaveCount(0);
	expect(disk.list()).toEqual([]);
});

test('keeps a long question and a long button in the editor within 360 pixels, with everything in reach', async ({ page, lib, disk, messages }) => {
	messages.allow(/409/);
	await page.setViewportSize({ width: 360, height: 640 });
	disk.put('pic.png', quarters(120, 80));
	const screens = await openLibrary(page, lib, { floes: JSON.stringify([{ on: ['edit'], ...LONG_QUESTION }]) });
	await screens.tile('pic.png').click();
	await screens.details.getByRole('button', { name: 'Edit picture' }).tap();
	await page.getByRole('button', { name: 'Turn right' }).tap();

	await screens.button('Save').tap();

	await expect(screens.dialog.locator('.questions li')).toHaveCount(120);
	expect(await screens.dialog.evaluate((dialog) => dialog.scrollWidth - dialog.clientWidth)).toBeLessThanOrEqual(0);
	await expectTouchable(page, screens.dialog.locator('.questions p'), 'the question');
	await expectTouchable(page, screens.dialog.locator('.questions a').last(), 'the last line');
	await expectTouchable(page, screens.button('Cancel'), 'Cancel');
	await expectTouchable(page, screens.button('Save as a copy'), 'Save as a copy');
	await expectTouchable(page, screens.button(/^Yes, I have read/), 'the button to go on');
	await expectTouchable(page, screens.dialog.getByRole('button', { name: 'Turn right' }), 'Turn right');
	await screens.button(/^Yes, I have read/).tap();
	await expect(screens.dialog).toHaveCount(0);
	expect([readPng(disk.read('pic.png')).width, readPng(disk.read('pic.png')).height]).toEqual([80, 120]);
});

test('puts the search box in a line of its own, as wide as the screen', async ({ page, lib }) => {
	const screens = await openLibrary(page, lib);

	const box = (await screens.search.boundingBox()) as { x: number; width: number };
	const view = page.viewportSize() as { width: number };

	expect(box.width).toBeGreaterThan(view.width * 0.8);
	expect(box.x + box.width).toBeLessThanOrEqual(view.width);
});

test('shows the picker over the whole screen and gives the file chosen with a tap', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40));
	await page.goto(`/page.html?lib=${lib}&options=${encodeURIComponent('{}')}`);
	await page.waitForFunction(() => 'BlockbergMedia' in window);

	await page.locator('#open').tap();

	const view = page.viewportSize() as { width: number; height: number };
	const frame = (await page.locator('dialog iframe').boundingBox()) as { x: number; y: number; width: number; height: number };
	expect(frame).toMatchObject({ x: 0, y: 0 });
	expect(frame.width).toBeCloseTo(view.width, 0);
	expect(frame.height).toBeCloseTo(view.height, 0);
	const screens = page.frameLocator('dialog iframe');
	await screens.getByRole('option', { name: 'cat.png', exact: true }).tap();
	await expect(screens.locator('aside.details')).toBeVisible();
	const insert = screens.getByRole('button', { name: 'Insert', exact: true });
	await expect(insert).toBeEnabled();
	// Nothing, such as the panel with the details of the file, may lie over the button.
	await expect.poll(() => insert.evaluate((button) => {
		const box = button.getBoundingClientRect();

		return document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === button;
	}), { message: 'The Insert button can be touched' }).toBe(true);
	await insert.tap({ timeout: 5000 });

	await expect(page.locator('dialog')).toHaveCount(0);
	await expect(page.locator('#result')).toContainText('"id":"cat.png"');
});

test('does not open the details when the tick box of a file is touched', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40)).put('dog.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.tile('cat.png').locator('.tile-box').tap();

	await expect(screens.tile('cat.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.details).toHaveCount(0);
	await screens.tile('dog.png').tap();
	await expect(screens.details).toBeVisible();
});

for (const view of ['Grid', 'List']) {
	test(`ticks a file with a touch 14 pixels off its tick box, and opens the details with one on the picture: ${view}`, async ({ page, lib, disk }) => {
		const beside = { 'left.png': [-14, 0], 'right.png': [14, 0], 'above.png': [0, -14], 'below.png': [0, 14] } as const;
		for (const name of Object.keys(beside)) {
			disk.put(name, quarters(60, 40));
		}
		const screens = await openLibrary(page, lib);
		await page.getByRole('button', { name: view, exact: true }).tap();

		for (const [name, [right, down]] of Object.entries(beside)) {
			const tile = screens.tile(name);
			await tile.scrollIntoViewIfNeeded();
			const box = (await tile.locator('.tile-box').boundingBox()) as { x: number; y: number; width: number; height: number };
			await page.touchscreen.tap(box.x + box.width / 2 + right, box.y + box.height / 2 + down);

			await expect(tile, name).toHaveAttribute('aria-selected', 'true');
			await expect(page.locator('.foot'), name).toContainText('1 chosen');
			await expect(screens.details, name).toHaveCount(0);
			await page.getByRole('button', { name: 'Clear', exact: true }).tap();
			await expect(tile, name).toHaveAttribute('aria-selected', 'false');
		}

		await screens.tile('left.png').locator('.preview').tap();
		await expect(screens.details).toBeVisible();
	});
}

for (const [what, name] of Object.entries({ 'a short name': 'cat.png', 'a very long name': LONG_NAME })) {
	test(`keeps the name and the button to close on top of the scrolled details, with ${what}`, async ({ page, lib, disk }) => {
		await page.setViewportSize({ width: 412, height: 480 });
		disk.put(name, quarters(60, 40));
		const screens = await openLibrary(page, lib);
		await screens.tile(name).tap();

		await expectNameAndCloseAfterScrolling(screens);

		const head = (await screens.details.locator('.details-head').boundingBox()) as { height: number };
		expect(head.height, 'The name leaves room for the rest').toBeLessThan(120);
		await screens.details.getByRole('button', { name: 'Close', exact: true }).tap();
		await expect(screens.details).toHaveCount(0);
	});

	test(`does not hide the focus under the name on the way back through the details, with ${what}`, async ({ page, lib, disk }) => {
		await page.setViewportSize({ width: 412, height: 400 });
		disk.put(name, quarters(60, 40));
		const screens = await openLibrary(page, lib);
		await screens.tile(name).tap();
		await expect(screens.details).toBeVisible();

		expect(await coveredOnTheWayBack(screens)).toEqual([]);
	});
}

/** What a phone sends for a finger that is held on an item. */
async function holdFinger(item: Locator): Promise<void> {
	await item.evaluate((element) => {
		const { x, y } = element.getBoundingClientRect();
		element.dispatchEvent(new PointerEvent('contextmenu', { pointerType: 'touch', bubbles: true, cancelable: true, clientX: x + 20, clientY: y + 20 }));
	});
}

test('keeps several ticked files when a finger is held on another one, and works on that alone', async ({ page, lib, disk }) => {
	disk.put('a.png', solid(8, 8)).put('b.png', solid(8, 8)).put('c.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.tile('a.png').locator('.tile-box').tap();
	await screens.tile('b.png').locator('.tile-box').tap();

	await holdFinger(screens.tile('c.png'));

	await expect(page.getByRole('menu')).toHaveAccessibleName('Actions for c.png');
	await expect(screens.tile('c.png')).toHaveClass(/has-menu/);
	await expect(page.locator('.foot')).toContainText('2 chosen');
	await page.getByRole('menuitem', { name: 'Delete' }).tap();
	await screens.button('Delete').tap();
	await expect(screens.tile('c.png')).toHaveCount(0);
	await expect(page.locator('.foot')).toContainText('2 chosen');
	expect(disk.list()).toEqual(['a.png', 'b.png']);
});

test('chooses the file a finger is held on when only one other is ticked, without the details', async ({ page, lib, disk }) => {
	disk.put('a.png', solid(8, 8)).put('b.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.tile('a.png').locator('.tile-box').tap();

	await holdFinger(screens.tile('b.png'));

	await expect(page.getByRole('menu')).toBeVisible();
	await expect(screens.tile('b.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.tile('a.png')).toHaveAttribute('aria-selected', 'false');
	await expect(screens.details).toHaveCount(0);
	await page.getByRole('menuitem', { name: 'Information' }).tap();
	await expect(screens.details).toBeVisible();
});

test('keeps no place for the details, which lie over the files', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40));
	const screens = await openLibrary(page, lib);

	await expect(screens.tile('cat.png')).toBeVisible();
	await expect(page.getByText('Choose one file to see its details')).toBeHidden();
});

test('leaves the head, the footer, and every file and folder in their place under the details', async ({ page, lib, disk }) => {
	disk.folderOf('docs').folderOf('photos');
	for (const name of ['a.png', 'b.png', 'c.png', 'd.png']) {
		disk.put(name, quarters(60, 40));
	}
	const screens = await openLibrary(page, lib);
	const parts = async (): Promise<unknown[]> => Promise.all(['.head', '.main', '.foot'].map((part) => page.locator(part).boundingBox()));
	const before = await places(page);
	expect(before).toHaveLength(6);
	const partsBefore = await parts();
	expect(partsBefore).not.toContain(null);

	await screens.choose('a.png');

	await expect(screens.details).toBeVisible();
	expect(await parts()).toEqual(partsBefore);
	expect(await places(page)).toEqual(before);
});

test('gives a tap on the arrow of a field to the field', async ({ page, lib, disk }) => {
	disk.put('a.png', solid(8, 8)).put('b.png', solid(8, 8)).touch('a.png', 1_700_000_100).touch('b.png', 1_700_000_200);
	const screens = await openLibrary(page, lib);
	for (const name of ['Type', 'Sort']) {
		const field = page.getByLabel(name, { exact: true });
		const pressed = await pressesOn(field);
		const { x, y } = await arrowOf(field);
		await page.touchscreen.tap(x, y);
		await expect.poll(pressed, name).toBe('touch');
		await page.keyboard.press('Escape');
	}

	await page.getByLabel('Sort').selectOption('name');
	await expect.poll(() => screens.names()).toEqual(['a.png', 'b.png']);
});

test('gives the details no shadow, and the line under the name the colour of the theme', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40));
	const plain = await openLibrary(page, lib);
	await plain.tile('cat.png').click();
	await expect(plain.details).toHaveCSS('box-shadow', 'none');

	const dark = await openLibrary(page, lib, { styles: own(disk, lib, 'theme.css', documentedDark()) });
	await dark.tile('cat.png').click();
	await expect(dark.details).toHaveCSS('background-color', 'rgb(23, 25, 29)');
	await expect(dark.details).toHaveCSS('box-shadow', 'none');
	await expect(dark.details.locator('.details-head')).toHaveCSS('background-color', 'rgb(23, 25, 29)');
	expect(await colourOf(dark.details.locator('.details-head'), 'border-bottom-color'), 'The line of the dark example').toEqual([53, 55, 59, 1]);
	expect(await colourOf(page.locator('.foot'), 'border-top-color')).toEqual([53, 55, 59, 1]);
	await expect.poll(() => weakTexts(dark.details)).toEqual([]);
});

test('takes the colour behind the drawer from the theme', async ({ page, lib, disk }) => {
	await openLibrary(page, lib, { styles: own(disk, lib, 'theme.css', ':root { --blockberg-media-backdrop: rgb(200 0 0); }') });

	await page.getByRole('button', { name: 'Show folders' }).click();

	await expect(page.locator('.shade')).toHaveCSS('background-color', 'rgb(200, 0, 0)');
});

test('changes the language with a touch in the menu of the folders, and keeps it', async ({ page, lib }) => {
	const screens = await openLibrary(page, lib);
	await expect(page.getByRole('button', { name: 'Tiếng Việt' })).toHaveCount(0);
	await page.getByRole('button', { name: 'Show folders' }).tap();
	await expect.poll(async () => (await screens.tree.boundingBox())?.x).toBe(0);

	const button = screens.tree.getByRole('button', { name: 'Tiếng Việt' });
	await expectTouchable(page, button, 'the button for the language');
	expect(((await button.boundingBox()) as { height: number }).height).toBeGreaterThanOrEqual(36);
	await button.tap();

	await expect(page.locator('html')).toHaveAttribute('lang', 'vi');
	await expect(screens.tree.getByRole('button', { name: 'English' })).toBeVisible();
	await page.reload();
	await expect(page.locator('html')).toHaveAttribute('lang', 'vi');
});

test('has no button for the language in the picker', async ({ page, lib }) => {
	await page.goto(`/page.html?lib=${lib}&options=${encodeURIComponent('{}')}`);
	await page.waitForFunction(() => 'BlockbergMedia' in window);
	await page.locator('#open').tap();
	const frame = page.frameLocator('dialog iframe');

	await frame.getByRole('button', { name: 'Show folders' }).tap();

	await expect(frame.locator('.side')).toBeVisible();
	await expect(frame.locator('.side').getByRole('button', { name: 'Library', exact: true })).toBeVisible();
	await expect(frame.getByText(/^\s*(English|Tiếng Việt)\s*$/)).toHaveCount(0);
});
