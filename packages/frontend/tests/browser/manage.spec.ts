/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Page } from '@playwright/test';
import { expect, openLibrary, savedDetails, test } from './support';
import { quarters, solid } from './png';

test('creates a folder in the open folder and shows it in the grid and the tree', async ({ page, lib, disk }) => {
	disk.folderOf('parent');
	const screens = await openLibrary(page, lib);
	await screens.open('parent');

	await page.getByRole('button', { name: 'New folder' }).click();
	await screens.dialog.getByLabel('Name').fill('child');
	await screens.button('Create').click();

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.folderCard('child')).toBeVisible();
	expect(disk.list('parent')).toEqual(['child']);
	await screens.tree.getByRole('button', { name: 'Open folder parent' }).click();
	await expect(screens.tree.getByRole('button', { name: 'child', exact: true })).toBeVisible();
});

test('keeps the dialog of a new folder open and says the name exists, then accepts another name', async ({ page, lib, disk, messages }) => {
	messages.allow(/409/);
	disk.folderOf('taken');
	const screens = await openLibrary(page, lib);

	await page.getByRole('button', { name: 'New folder' }).click();
	await screens.dialog.getByLabel('Name').fill('taken');
	await screens.button('Create').click();

	await expect(screens.dialog.getByRole('alert')).toContainText('exists already');
	await expect(screens.dialog).toBeVisible();
	await expect(screens.dialog.getByLabel('Name')).toHaveValue('taken');
	await screens.dialog.getByLabel('Name').fill('free');
	await screens.button('Create').click();
	await expect(screens.dialog).toHaveCount(0);
	expect(disk.list()).toEqual(['free', 'taken']);
});

test('keeps the dialog open with the reason when a folder name can not be used', async ({ page, lib, disk, messages }) => {
	messages.allow(/4\d\d/);
	const screens = await openLibrary(page, lib);

	await page.getByRole('button', { name: 'New folder' }).click();
	await screens.dialog.getByLabel('Name').fill('..');
	await screens.button('Create').click();

	await expect(screens.dialog.getByRole('alert')).toBeVisible();
	await expect(screens.dialog).toBeVisible();
	expect(disk.list()).toEqual([]);
});

test('does not create a folder from a name of spaces only, and says so in the dialog', async ({ page, lib, disk, messages }) => {
	messages.allow(/4\d\d/);
	const screens = await openLibrary(page, lib);

	await page.getByRole('button', { name: 'New folder' }).click();
	await screens.dialog.getByLabel('Name').fill('   ');
	await screens.button('Create').click();

	await expect(screens.dialog.getByRole('alert')).toBeVisible();
	await expect(screens.dialog).toBeVisible();
	expect(disk.list()).toEqual([]);
});

test('closes a dialog with Cancel and changes nothing', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Rename' }).click();
	await screens.dialog.getByLabel('Name').fill('other.png');
	await screens.button('Cancel').click();

	await expect(screens.dialog).toHaveCount(0);
	expect(disk.list()).toEqual(['cat.png']);
	await expect(screens.tile('cat.png')).toBeVisible();
});

test('renames a file, selects its name without the extension, and keeps it chosen', async ({ page, lib, disk }) => {
	const picture = quarters(20, 20);
	disk.put('cat.png', picture);
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Rename' }).click();
	const field = screens.dialog.getByLabel('Name');
	await expect(field).toHaveValue('cat.png');
	await expect(field).toBeFocused();
	expect(await field.evaluate((input: HTMLInputElement) => [input.selectionStart, input.selectionEnd])).toEqual([0, 3]);
	await page.keyboard.type('kitten');
	await page.keyboard.press('Enter');

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.tile('kitten.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.tile('cat.png')).toHaveCount(0);
	expect(disk.list()).toEqual(['kitten.png']);
	expect(disk.read('kitten.png').equals(picture)).toBe(true);
	await expect(screens.details.getByRole('heading')).toHaveText('kitten.png');
});

test('keeps the dialog of a rename open and says the name exists', async ({ page, lib, disk, messages }) => {
	messages.allow(/409/);
	disk.put('cat.png', solid(8, 8)).put('dog.png', solid(9, 9));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Rename' }).click();
	await screens.dialog.getByLabel('Name').fill('dog.png');
	await screens.button('Save').click();

	await expect(screens.dialog.getByRole('alert')).toContainText('exists already');
	await expect(screens.dialog).toBeVisible();
	expect(disk.list()).toEqual(['cat.png', 'dog.png']);
	await screens.dialog.getByLabel('Name').fill('bird.png');
	await screens.button('Save').click();
	await expect(screens.dialog).toHaveCount(0);
	expect(disk.list()).toEqual(['bird.png', 'dog.png']);
});

test('refuses to rename a file to a type that is not allowed and keeps it as it is', async ({ page, lib, disk, messages }) => {
	messages.allow(/4\d\d/);
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Rename' }).click();
	await screens.dialog.getByLabel('Name').fill('cat.php');
	await screens.button('Save').click();

	await expect(screens.dialog.getByRole('alert')).toBeVisible();
	expect(disk.list()).toEqual(['cat.png']);
});

test('renames a folder from its menu, and the tree follows', async ({ page, lib, disk }) => {
	disk.put('old/in.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.folderCard('old').getByRole('button', { name: 'Actions for old' }).click();
	await screens.folderCard('old').getByRole('button', { name: 'Rename' }).click();
	await screens.dialog.getByLabel('Name').fill('new');
	await screens.button('Save').click();

	await expect(screens.folderCard('new')).toBeVisible();
	await expect(screens.folderCard('old')).toHaveCount(0);
	await expect(screens.tree.getByRole('button', { name: 'new', exact: true })).toBeVisible();
	await expect(screens.tree.getByRole('button', { name: 'old', exact: true })).toHaveCount(0);
	expect(disk.list()).toEqual(['new']);
	expect(disk.list('new')).toEqual(['in.png']);
});

test('moves a file into a folder chosen in the tree', async ({ page, lib, disk }) => {
	const picture = quarters(20, 20);
	disk.put('cat.png', picture).folderOf('a').put('a/inner/.keep.png', solid(4, 4));
	disk.folderOf('b');
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Move' }).click();
	await expect(screens.dialog.getByRole('heading')).toHaveText('Move to');
	await expect(screens.button('Move here')).toBeDisabled();
	await screens.dialog.getByRole('button', { name: 'b', exact: true }).click();
	await expect(screens.button('Move here')).toBeEnabled();
	await screens.button('Move here').click();

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.tile('cat.png')).toHaveCount(0);
	expect(disk.list()).toEqual(['a', 'b']);
	expect(disk.read('b/cat.png').equals(picture)).toBe(true);
	await expect(screens.root).toContainText('Nothing chosen');
});

test('moves several files at once with the button of the footer', async ({ page, lib, disk }) => {
	disk.put('one.png', solid(8, 8)).put('two.png', solid(9, 9)).put('three.png', solid(10, 10)).folderOf('target');
	const screens = await openLibrary(page, lib);
	await page.getByLabel('Sort').selectOption('name');
	await screens.tile('one.png').click();
	await screens.tile('three.png').click({ modifiers: ['ControlOrMeta'] });
	await expect(screens.root).toContainText('2 chosen');

	await page.locator('.foot').getByRole('button', { name: 'Move' }).click();
	await screens.dialog.getByRole('button', { name: 'target', exact: true }).click();
	await screens.button('Move here').click();

	await expect.poll(() => screens.names()).toEqual(['two.png']);
	expect(disk.list('target')).toEqual(['one.png', 'three.png']);
	await expect(screens.root).toContainText('Nothing chosen');
});

test('moves a folder, and does not offer the folder itself as a target', async ({ page, lib, disk }) => {
	disk.put('moving/in.png', solid(8, 8)).put('moving/deeper/x.png', solid(8, 8)).folderOf('target');
	const screens = await openLibrary(page, lib);

	await screens.folderCard('moving').getByRole('button', { name: 'Actions for moving' }).click();
	await screens.folderCard('moving').getByRole('button', { name: 'Move' }).click();
	await expect(screens.dialog.getByRole('button', { name: 'moving', exact: true })).toHaveCount(0);
	await screens.dialog.getByRole('button', { name: 'target', exact: true }).click();
	await screens.button('Move here').click();

	await expect(screens.folderCard('moving')).toHaveCount(0);
	expect(disk.list()).toEqual(['target']);
	expect(disk.list('target/moving')).toEqual(['deeper', 'in.png']);
	await expect(screens.tree.getByRole('button', { name: 'moving', exact: true })).toHaveCount(0);
});

test('keeps the dialog of a move open and says why when the name is taken in the target', async ({ page, lib, disk, messages }) => {
	messages.allow(/409/);
	disk.put('cat.png', solid(8, 8)).put('target/cat.png', solid(9, 9));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Move' }).click();
	await screens.dialog.getByRole('button', { name: 'target', exact: true }).click();
	await screens.button('Move here').click();

	await expect(screens.dialog.getByRole('alert')).toBeVisible();
	await expect(screens.dialog).toBeVisible();
	expect(disk.has('cat.png')).toBe(true);
});

test('duplicates a file next to the original', async ({ page, lib, disk }) => {
	const picture = quarters(20, 20);
	disk.put('cat.png', picture);
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Duplicate' }).click();

	await expect(screens.tiles).toHaveCount(2);
	const files = disk.list();
	expect(files).toHaveLength(2);
	expect(files).toContain('cat.png');
	for (const name of files) {
		expect(disk.read(name).equals(picture)).toBe(true);
	}
});

test('deletes a file after asking, and Cancel keeps it', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8)).put('dog.png', solid(9, 9));
	const screens = await openLibrary(page, lib);
	await page.getByLabel('Sort').selectOption('name');
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Delete' }).click();
	await expect(screens.dialog.getByRole('heading')).toHaveText('Delete cat.png?');
	await expect(screens.dialog).toContainText("This can't be undone.");
	await screens.button('Cancel').click();
	expect(disk.list()).toEqual(['cat.png', 'dog.png']);

	await screens.details.getByRole('button', { name: 'Delete' }).click();
	await screens.button('Delete').click();

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.tile('cat.png')).toHaveCount(0);
	await expect(screens.tile('dog.png')).toBeVisible();
	expect(disk.list()).toEqual(['dog.png']);
	await expect(screens.root).toContainText('Nothing chosen');
	await expect(screens.details).toHaveCount(0);
});

test('deletes several files with one question', async ({ page, lib, disk }) => {
	disk.put('a.png', solid(8, 8)).put('b.png', solid(9, 9)).put('c.png', solid(10, 10));
	const screens = await openLibrary(page, lib);
	await page.getByLabel('Sort').selectOption('name');
	await screens.tile('a.png').click();
	await screens.tile('c.png').click({ modifiers: ['Shift'] });
	await expect(screens.root).toContainText('3 chosen');

	await page.locator('.foot').getByRole('button', { name: 'Delete' }).click();
	await expect(screens.dialog.getByRole('heading')).toHaveText('Delete 3 files?');
	await screens.button('Delete').click();

	await expect(screens.tiles).toHaveCount(0);
	expect(disk.list()).toEqual([]);
});

test('deletes a folder with everything in it after saying so', async ({ page, lib, disk }) => {
	disk.put('doomed/in.png', solid(8, 8)).put('doomed/deep/x.png', solid(8, 8)).put('safe.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.folderCard('doomed').getByRole('button', { name: 'Actions for doomed' }).click();
	await screens.folderCard('doomed').getByRole('button', { name: 'Delete' }).click();
	await expect(screens.dialog.getByRole('heading')).toHaveText('Delete doomed?');
	await expect(screens.dialog).toContainText('Everything in the folder is deleted too.');
	await screens.button('Delete').click();

	await expect(screens.folderCard('doomed')).toHaveCount(0);
	await expect(screens.tree.getByRole('button', { name: 'doomed', exact: true })).toHaveCount(0);
	expect(disk.list()).toEqual(['safe.png']);
});

test('shows a failed delete in the dialog, and keeps the file', async ({ page, lib, disk, messages }) => {
	messages.allow(/4\d\d/);
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');
	await screens.details.getByRole('button', { name: 'Delete' }).click();
	disk.put('cat.png', solid(8, 8));
	await page.route('**/media.php?*r=delete*', (route) => route.fulfill({ status: 403, contentType: 'application/json', body: '{"error":"You are not allowed to do this.","code":"access_denied"}' }));

	await screens.button('Delete').click();

	await expect(screens.dialog.getByRole('alert')).toHaveText('You are not allowed to do this.');
	await expect(screens.dialog).toBeVisible();
	expect(disk.list()).toEqual(['cat.png']);
});

test('saves the alt text and the caption, and has them after a reload', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByLabel('Description (alt text)').fill('A blue square');
	await screens.details.getByLabel('Caption').fill('Made "for" <testing> & more');
	const saved = savedDetails(page, 'A blue square', 'Made "for" <testing> & more');
	await screens.details.getByLabel('Caption').press('Tab');

	await saved;
	await expect(screens.notice).toHaveText('Saved');
	await page.reload();
	await screens.ready();
	await screens.choose('cat.png');
	await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('A blue square');
	await expect(screens.details.getByLabel('Caption')).toHaveValue('Made "for" <testing> & more');
});

/** Keeps the first save on its way until it is released, and counts all that are sent. */
async function holdFirstSave(page: Page): Promise<{ count: () => number; release: () => void }> {
	let count = 0;
	let release = (): void => undefined;
	const released = new Promise<void>((resolve) => (release = resolve));
	await page.route('**/media.php?*r=details*', async (route) => {
		if (++count === 1) {
			await released;
		}
		await route.continue();
	});

	return { count: () => count, release: () => release() };
}

test('keeps both texts when the second is changed while the first is still being saved', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');
	const saves = await holdFirstSave(page);
	const saved = savedDetails(page, 'A cat', 'Mia');

	await screens.details.getByLabel('Description (alt text)').fill('A cat');
	await screens.details.getByLabel('Description (alt text)').press('Tab');
	await expect.poll(saves.count).toBe(1);
	await screens.details.getByLabel('Caption').fill('Mia');
	await screens.details.getByLabel('Caption').press('Tab');
	// Time enough for a second request, which must not overtake the first.
	await page.waitForTimeout(300);
	expect(saves.count()).toBe(1);
	saves.release();
	await saved;

	await expect(screens.notice).toHaveText('Saved');
	expect(saves.count()).toBe(2);
	await page.reload();
	await screens.ready();
	await screens.choose('cat.png');
	await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('A cat');
	await expect(screens.details.getByLabel('Caption')).toHaveValue('Mia');
});

test('keeps the original text when it is set back while the change is still being saved', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');
	const text = screens.details.getByLabel('Description (alt text)');
	const original = savedDetails(page, 'Original', '');
	await text.fill('Original');
	await text.press('Tab');
	await original;
	await expect(screens.notice).toHaveText('Saved');
	const saves = await holdFirstSave(page);

	await text.fill('Changed');
	await text.press('Tab');
	await expect.poll(saves.count).toBe(1);
	const setBack = savedDetails(page, 'Original', '');
	await text.fill('Original');
	await text.press('Tab');
	saves.release();
	await setBack;

	await page.reload();
	await screens.ready();
	await screens.choose('cat.png');
	await expect(text).toHaveValue('Original');
});

test('saves the alt text of the file it was typed for when another file is clicked at once', async ({ page, lib, disk }) => {
	disk.put('a.png', solid(8, 8)).put('b.png', solid(9, 9));
	disk.touch('a.png', 1_700_000_200).touch('b.png', 1_700_000_100);
	const screens = await openLibrary(page, lib);
	await screens.choose('a.png');

	await screens.details.getByLabel('Description (alt text)').fill('Text for a');
	await screens.tile('b.png').click();

	await expect(screens.tile('b.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('');
	// The save is on its way when the other file is chosen: a reload before the answer would cancel it.
	await expect(screens.notice).toHaveText('Saved');
	await page.reload();
	await screens.ready();
	await screens.choose('a.png');
	await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('Text for a');
	await screens.choose('b.png');
	await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('');
});

test('keeps the details of a file with its copy when the file is duplicated', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');
	await screens.details.getByLabel('Description (alt text)').fill('A cat');
	await screens.details.getByLabel('Description (alt text)').press('Tab');
	await expect(screens.notice).toHaveText('Saved');

	await screens.details.getByRole('button', { name: 'Duplicate' }).click();
	await expect(screens.tiles).toHaveCount(2);
	const copy = disk.list().find((name) => name !== 'cat.png') as string;
	await screens.choose(copy);

	await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('A cat');
});

test('offers the file for download with its own name and content', async ({ page, lib, disk }) => {
	const picture = quarters(20, 20);
	disk.put('cat.png', picture);
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	const download = page.waitForEvent('download');
	await screens.details.getByRole('link', { name: 'Download' }).click();
	const received = await download;

	expect(received.suggestedFilename()).toBe('cat.png');
	const path = await received.path();
	expect((await import('node:fs')).readFileSync(path).equals(picture)).toBe(true);
});

test('tells that the address was copied, or shows it', async ({ page, lib, disk, context, browserName }) => {
	if (browserName === 'chromium') {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);
	}
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');

	await screens.details.getByRole('button', { name: 'Copy address' }).click();

	await expect(screens.notice).toHaveText(new RegExp(`^Copied$|/uploads/${lib}/cat\\.png$`));
	if (browserName === 'chromium') {
		expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(`http://localhost:8000/uploads/${lib}/cat.png`);
	}
});

test('still shows a renamed folder with its files after a reload', async ({ page, lib, disk }) => {
	disk.put('a/x.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.folderCard('a').getByRole('button', { name: 'Actions for a' }).click();
	await screens.folderCard('a').getByRole('button', { name: 'Rename' }).click();
	await screens.dialog.getByLabel('Name').fill('b');
	await screens.button('Save').click();
	// A reload before the answer could cancel the request.
	await expect(screens.folderCard('b')).toBeVisible();
	await page.reload();
	await screens.ready();

	await expect(screens.folderCard('b')).toBeVisible();
	await screens.open('b');
	expect(await screens.names()).toEqual(['x.png']);
});
