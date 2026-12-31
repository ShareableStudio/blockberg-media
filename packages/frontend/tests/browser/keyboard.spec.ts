/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Page } from '@playwright/test';
import { coveredOnTheWayBack, expect, LONG_NAME, openLibrary, test, type Disk, type Screens } from './support';
import { quarters, solid } from './png';

function seed(disk: Disk): void {
	for (const [index, name] of ['a.png', 'b.png', 'c.png', 'd.png', 'e.png'].entries()) {
		disk.put(name, solid(8 + index, 8));
		disk.touch(name, 1_700_000_500 - index * 100);
	}
}

const focusedTile = (page: Page): Promise<string | null> => page.evaluate(() => document.activeElement?.getAttribute('aria-label') ?? null);

async function focusFirstTile(page: Page, screens: Screens): Promise<void> {
	await screens.tile('a.png').focus();
	expect(await focusedTile(page)).toBe('a.png');
}

test('reaches the grid with the Tab key, and the grid is one stop', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await expect(screens.tiles).toHaveCount(5);
	await expect(page.locator('.tile[tabindex="0"]')).toHaveCount(1);
	await expect(page.locator('.tile[tabindex="-1"]')).toHaveCount(4);

	await page.getByRole('searchbox').focus();
	let steps = 0;
	while ((await page.evaluate(() => document.activeElement?.getAttribute('role'))) !== 'option' && steps++ < 30) {
		await page.keyboard.press('Tab');
	}

	expect(await focusedTile(page)).toBe('a.png');
	await page.keyboard.press('Tab');
	expect(await page.evaluate(() => document.activeElement?.getAttribute('role'))).not.toBe('option');
});

test('moves through the files with the arrow keys, Home and End, and stops at the ends', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await focusFirstTile(page, screens);

	await page.keyboard.press('ArrowRight');
	expect(await focusedTile(page)).toBe('b.png');
	await page.keyboard.press('ArrowRight');
	expect(await focusedTile(page)).toBe('c.png');
	await page.keyboard.press('ArrowLeft');
	expect(await focusedTile(page)).toBe('b.png');
	await page.keyboard.press('End');
	expect(await focusedTile(page)).toBe('e.png');
	await page.keyboard.press('ArrowRight');
	expect(await focusedTile(page)).toBe('e.png');
	await page.keyboard.press('Home');
	expect(await focusedTile(page)).toBe('a.png');
	await page.keyboard.press('ArrowLeft');
	expect(await focusedTile(page)).toBe('a.png');
	await page.keyboard.press('ArrowUp');
	expect(await focusedTile(page)).toBe('a.png');
});

test('moves down and up by a row', async ({ page, lib, disk }) => {
	for (let n = 1; n <= 30; n++) {
		disk.put(`pic-${String(n).padStart(2, '0')}.png`, solid(4, 4));
	}
	const screens = await openLibrary(page, lib);
	await page.getByLabel('Sort').selectOption('name');
	await expect.poll(() => screens.tiles.count()).toBe(30);
	// The same 30 files are shown before and after the sort arrives: wait for the order, or the focus lands on a tile of the old one.
	await expect(screens.tiles.first()).toHaveAttribute('aria-label', 'pic-01.png');
	const columns = await screens.tiles.evaluateAll((tiles) => tiles.filter((tile) => (tile as HTMLElement).offsetTop === (tiles[0] as HTMLElement).offsetTop).length);
	expect(columns).toBeGreaterThan(1);
	await screens.tiles.first().focus();

	await page.keyboard.press('ArrowDown');
	expect(await focusedTile(page)).toBe(`pic-${String(1 + columns).padStart(2, '0')}.png`);
	await page.keyboard.press('ArrowUp');
	expect(await focusedTile(page)).toBe('pic-01.png');
});

test('chooses with Space, adds with Space, and the Tab stop follows the focus', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await focusFirstTile(page, screens);

	await page.keyboard.press('Space');
	await page.keyboard.press('ArrowRight');
	await page.keyboard.press('ArrowRight');
	await page.keyboard.press('Space');

	await expect(screens.tile('a.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.tile('b.png')).toHaveAttribute('aria-selected', 'false');
	await expect(screens.tile('c.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.root).toContainText('2 chosen');
	await expect(screens.tile('c.png')).toHaveAttribute('tabindex', '0');
	await page.keyboard.press('Space');
	await expect(screens.tile('c.png')).toHaveAttribute('aria-selected', 'false');
});

for (const [what, name] of Object.entries({ 'a short name': 'cat.png', 'a very long name': LONG_NAME })) {
	test(`does not hide the focus under the name on the way back through the details, with ${what}`, async ({ page, lib, disk }) => {
		disk.put(name, quarters(60, 40));
		await page.setViewportSize({ width: 1280, height: 440 });
		const screens = await openLibrary(page, lib);
		await screens.choose(name);
		await expect(screens.details).toBeVisible();

		expect(await coveredOnTheWayBack(screens)).toEqual([]);
	});
}

test('opens the editor of a picture with Enter, and Escape gives the focus back to the picture', async ({ page, lib, disk }) => {
	disk.put('pic.png', quarters(60, 40));
	const screens = await openLibrary(page, lib);
	await screens.tile('pic.png').focus();

	await page.keyboard.press('Enter');

	await expect(screens.dialog).toHaveClass(/editor/);
	await expect(screens.tile('pic.png')).toHaveAttribute('aria-selected', 'true');
	await page.keyboard.press('Escape');
	await expect(screens.dialog).toHaveCount(0);
	expect(await focusedTile(page)).toBe('pic.png');
});

test('asks before it deletes with the Delete key, and everything is reachable from the keyboard', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await focusFirstTile(page, screens);
	await page.keyboard.press('Space');

	await page.keyboard.press('Delete');
	await expect(screens.dialog.getByRole('heading')).toHaveText('Delete a.png?');
	await expect(screens.button('Cancel')).toBeFocused();
	await page.keyboard.press('Escape');
	await expect(screens.dialog).toHaveCount(0);
	expect(await focusedTile(page)).toBe('a.png');
	expect(disk.list()).toHaveLength(5);

	await page.keyboard.press('Delete');
	await page.keyboard.press('Tab');
	await expect(screens.button('Delete')).toBeFocused();
	await page.keyboard.press('Enter');

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.tile('a.png')).toHaveCount(0);
	expect(disk.list()).toEqual(['b.png', 'c.png', 'd.png', 'e.png']);
});

/** The browser tells that a dialog was closed a moment after it closed. A key pressed in between must not get lost. */
test('asks again when the Delete key comes right after the dialog was closed', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await focusFirstTile(page, screens);
	await page.keyboard.press('Space');
	await page.keyboard.press('Delete');
	await expect(screens.button('Cancel')).toBeFocused();

	await screens.button('Cancel').evaluate((cancel: HTMLElement) => {
		cancel.click();
		document.activeElement?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Delete', bubbles: true, cancelable: true }));
	});

	await expect(screens.dialog.getByRole('heading')).toHaveText('Delete a.png?');
	expect(disk.list()).toHaveLength(5);
});

test('opens the picture editor again when Enter comes right after it was closed', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await focusFirstTile(page, screens);
	await page.keyboard.press('Enter');
	await expect(screens.dialog).toHaveClass(/editor/);

	await screens.button('Cancel').evaluate((cancel: HTMLElement) => {
		cancel.click();
		document.activeElement?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
	});

	await expect(screens.dialog).toHaveClass(/editor/);
	// Not only for the moment until the browser tells that the first one was closed.
	await page.waitForTimeout(200);
	await expect(screens.dialog).toHaveCount(1);
	await page.keyboard.press('Escape');
	await expect(screens.dialog).toHaveCount(0);
	expect(await focusedTile(page)).toBe('a.png');
});

test('does nothing on the Delete key when nothing is chosen', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await focusFirstTile(page, screens);

	await page.keyboard.press('Delete');

	await expect(screens.dialog).toHaveCount(0);
});

test('keeps the focus inside a dialog while it is open, or leaves it to the browser, never to the page behind', async ({ page, lib }) => {
	const screens = await openLibrary(page, lib);
	await page.getByRole('button', { name: 'New folder' }).click();

	for (let step = 0; step < 8; step++) {
		await page.keyboard.press('Tab');
		expect(await page.evaluate(() => document.activeElement === document.body || document.activeElement?.closest('dialog') !== null)).toBe(true);
	}
	for (let step = 0; step < 8; step++) {
		await page.keyboard.press('Shift+Tab');
		expect(await page.evaluate(() => document.activeElement === document.body || document.activeElement?.closest('dialog') !== null)).toBe(true);
	}
	await page.keyboard.press('Escape');
	await expect(screens.dialog).toHaveCount(0);
});

test('fills a dialog and sends it with Enter, from the keyboard only', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib);
	await page.getByRole('button', { name: 'New folder' }).focus();
	await page.keyboard.press('Enter');

	await expect(screens.dialog.getByLabel('Name')).toBeFocused();
	await page.keyboard.type('made-by-keys');
	await page.keyboard.press('Enter');

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.folderCard('made-by-keys')).toBeVisible();
	expect(disk.list()).toEqual(['made-by-keys']);
	await expect(page.getByRole('button', { name: 'New folder' })).toBeFocused();
});

test('opens the menu of a folder with the keyboard, closes it with Escape, and Escape does not close more', async ({ page, lib, disk }) => {
	disk.folderOf('sub');
	const screens = await openLibrary(page, lib);
	const more = screens.folderCard('sub').getByRole('button', { name: 'Actions for sub' });
	await more.focus();

	await page.keyboard.press('Enter');
	await expect(more).toHaveAttribute('aria-expanded', 'true');
	await page.keyboard.press('Tab');
	await expect(screens.folderCard('sub').getByRole('button', { name: 'Rename' })).toBeFocused();
	await page.keyboard.press('Escape');

	await expect(more).toHaveAttribute('aria-expanded', 'false');
	await expect(screens.folderCard('sub').getByRole('button', { name: 'Rename' })).toHaveCount(0);
});

test('chooses the menu entry of a folder with the keyboard', async ({ page, lib, disk }) => {
	disk.put('sub/x.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.folderCard('sub').getByRole('button', { name: 'Actions for sub' }).focus();

	await page.keyboard.press('Enter');
	await page.keyboard.press('Tab');
	await page.keyboard.press('Enter');
	await page.keyboard.type('renamed');
	await page.keyboard.press('Enter');

	await expect(screens.folderCard('renamed')).toBeVisible();
	expect(disk.list()).toEqual(['renamed']);
});

test.describe('the crop box', () => {
	const WIDTH = 120;
	const HEIGHT = 80;

	async function open(page: Page, lib: string, disk: Disk): Promise<Screens> {
		disk.put('pic.png', quarters(WIDTH, HEIGHT));
		const screens = await openLibrary(page, lib);
		await screens.tile('pic.png').focus();
		await page.keyboard.press('Enter');
		await expect(screens.dialog).toHaveClass(/editor/);
		await expect.poll(async () => (await page.locator('.editor-frame').boundingBox())?.width ?? 0).toBeGreaterThan(200);

		return screens;
	}

	test('is reached with the Tab key, has a name that says how it works, and starts as the whole picture', async ({ page, lib, disk }) => {
		await open(page, lib, disk);
		const crop = page.getByRole('group', { name: /^Crop\. Arrow keys move it/ });

		let steps = 0;
		while (!(await crop.evaluate((element) => element === document.activeElement)) && steps++ < 20) {
			await page.keyboard.press('Tab');
		}

		await expect(crop).toBeFocused();
		await expect(page.locator('output')).toHaveText(`${WIDTH} × ${HEIGHT}`);
	});

	test('changes only the width with Shift and Left or Right, and only the height with Up or Down, when it is free', async ({ page, lib, disk }) => {
		await open(page, lib, disk);
		await page.locator('.crop').focus();

		for (let press = 0; press < 10; press++) {
			await page.keyboard.press('Shift+ArrowLeft');
		}
		await expect(page.locator('output')).toHaveText(`${WIDTH - 10} × ${HEIGHT}`);
		for (let press = 0; press < 5; press++) {
			await page.keyboard.press('Shift+ArrowUp');
		}
		await expect(page.locator('output')).toHaveText(`${WIDTH - 10} × ${HEIGHT - 5}`);
		await page.keyboard.press('Shift+ArrowRight');
		await expect(page.locator('output')).toHaveText(`${WIDTH - 9} × ${HEIGHT - 5}`);
		await page.keyboard.press('Shift+ArrowDown');
		await expect(page.locator('output')).toHaveText(`${WIDTH - 9} × ${HEIGHT - 4}`);
	});

	test('moves with the arrow keys, but never out of the picture', async ({ page, lib, disk }) => {
		await open(page, lib, disk);
		await page.locator('.crop').focus();
		for (let press = 0; press < 20; press++) {
			await page.keyboard.press('Shift+ArrowLeft');
		}
		const frame = (await page.locator('.editor-frame').boundingBox()) as { x: number; y: number; width: number; height: number };
		const start = (await page.locator('.crop').boundingBox()) as { x: number; y: number; width: number; height: number };

		await page.keyboard.press('ArrowRight');
		await page.keyboard.press('ArrowRight');
		await page.keyboard.press('ArrowRight');
		const moved = (await page.locator('.crop').boundingBox()) as { x: number; y: number; width: number; height: number };
		const scale = frame.width / WIDTH;
		expect(moved.x - start.x).toBeCloseTo(3 * scale, 0);
		expect(moved.y).toBeCloseTo(start.y, 0);
		expect(moved.width).toBeCloseTo(start.width, 0);

		for (let press = 0; press < 30; press++) {
			await page.keyboard.press('ArrowRight');
			await page.keyboard.press('ArrowDown');
		}
		const end = (await page.locator('.crop').boundingBox()) as { x: number; y: number; width: number; height: number };
		expect(end.x + end.width).toBeLessThanOrEqual(frame.x + frame.width + 1);
		expect(end.y + end.height).toBeLessThanOrEqual(frame.y + frame.height + 1);

		for (let press = 0; press < 60; press++) {
			await page.keyboard.press('ArrowLeft');
			await page.keyboard.press('ArrowUp');
		}
		const origin = (await page.locator('.crop').boundingBox()) as { x: number; y: number };
		expect(origin.x).toBeGreaterThanOrEqual(frame.x - 1);
		expect(origin.y).toBeGreaterThanOrEqual(frame.y - 1);
	});

	test('keeps its shape when it is resized from the keyboard', async ({ page, lib, disk }) => {
		await open(page, lib, disk);
		await page.getByRole('button', { name: '1:1' }).click();
		await page.locator('.crop').focus();

		for (let press = 0; press < 12; press++) {
			await page.keyboard.press('Shift+ArrowUp');
		}

		const [width, height] = ((await page.locator('output').textContent()) as string).split(' × ').map(Number) as [number, number];
		expect(Math.abs(width - height)).toBeLessThanOrEqual(1);
		expect(width).toBeLessThan(HEIGHT);
	});

	test('leaves the other keys alone', async ({ page, lib, disk }) => {
		const screens = await open(page, lib, disk);
		await page.locator('.crop').focus();

		await page.keyboard.press('a');
		await page.keyboard.press('Shift');

		await expect(page.locator('output')).toHaveText(`${WIDTH} × ${HEIGHT}`);
		await expect(screens.dialog).toHaveClass(/editor/);
	});

	test('has buttons that work with the keyboard', async ({ page, lib, disk }) => {
		await open(page, lib, disk);
		await page.getByRole('button', { name: 'Mirror' }).focus();

		await page.keyboard.press('Enter');
		await expect(page.getByRole('button', { name: 'Mirror' })).toHaveAttribute('aria-pressed', 'true');
		await page.keyboard.press('Space');
		await expect(page.getByRole('button', { name: 'Mirror' })).toHaveAttribute('aria-pressed', 'false');
		await page.getByRole('button', { name: 'Turn right' }).focus();
		await page.keyboard.press('Enter');

		await expect(page.locator('output')).toHaveText(`${HEIGHT} × ${WIDTH}`);
	});
});
