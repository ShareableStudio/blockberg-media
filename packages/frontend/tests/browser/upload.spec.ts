/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { dropFiles, expect, openLibrary, test, transferOf, upload } from './support';
import { quarters, solid } from './png';

const requestsTo = (page: import('@playwright/test').Page, route: string): string[] => {
	const found: string[] = [];
	page.on('request', (request) => {
		if (new URL(request.url()).searchParams.get('r') === route) {
			found.push(request.method());
		}
	});

	return found;
};

test('uploads with the Upload button, shows the file and chooses it', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib);
	const picture = quarters(60, 40);

	const chooser = page.waitForEvent('filechooser');
	await page.getByRole('button', { name: 'Upload' }).click();
	await (await chooser).setFiles(upload('cat.png', picture));

	await expect(screens.tile('cat.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.notice).toHaveText('1 uploaded');
	await expect(screens.details.getByRole('heading')).toHaveText('cat.png');
	expect(disk.read('cat.png').equals(picture)).toBe(true);
	await expect(screens.root).toContainText('1 chosen');
});

test('limits the file chooser to the types the library allows', async ({ page, lib }) => {
	await openLibrary(page, lib);

	const accept = await page.locator('input[type=file]').getAttribute('accept');

	expect(accept?.split(',')).toEqual(expect.arrayContaining(['.png', '.jpg', '.pdf']));
	expect(accept).not.toMatch(/\.(php|exe|svg|html)/);
	await expect(page.locator('input[type=file]')).toHaveAttribute('multiple', '');
});

test('uploads several files into the folder that is open', async ({ page, lib, disk }) => {
	disk.folderOf('sub');
	const screens = await openLibrary(page, lib);
	await screens.open('sub');

	await page.locator('input[type=file]').setInputFiles([upload('one.png', solid(8, 8)), upload('two.png', solid(9, 9)), upload('three.png', solid(10, 10))]);

	await expect(screens.tiles).toHaveCount(3);
	await expect(screens.notice).toHaveText('3 uploaded');
	expect(disk.list('sub')).toEqual(['one.png', 'three.png', 'two.png']);
	expect(disk.list()).toEqual(['sub']);
	await expect(screens.root).toContainText('3 chosen');
});

test('uploads by dropping files, and says where they go while they are dragged', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib);
	const transfer = await transferOf(page, [upload('dropped.png', solid(12, 12))]);

	await screens.root.dispatchEvent('dragenter', { dataTransfer: transfer });
	await expect(page.locator('.drop')).toHaveText('Drop to upload into Library');
	await screens.root.dispatchEvent('dragover', { dataTransfer: transfer });
	await screens.root.dispatchEvent('drop', { dataTransfer: transfer });

	await expect(screens.tile('dropped.png')).toBeVisible();
	await expect(page.locator('.drop')).toHaveCount(0);
	expect(disk.has('dropped.png')).toBe(true);
});

test('names the open folder in the drop message', async ({ page, lib, disk }) => {
	disk.folderOf('photos');
	const screens = await openLibrary(page, lib);
	await screens.open('photos');
	const transfer = await transferOf(page, [upload('x.png', solid(8, 8))]);

	await screens.root.dispatchEvent('dragenter', { dataTransfer: transfer });

	await expect(page.locator('.drop')).toHaveText('Drop to upload into photos');
});

test('takes a dragged text or link for no upload', async ({ page, lib }) => {
	const screens = await openLibrary(page, lib);
	const requests = requestsTo(page, 'upload');

	await screens.root.dispatchEvent('dragenter', { dataTransfer: await page.evaluateHandle(() => {
		const data = new DataTransfer();
		data.setData('text/plain', 'just text');

		return data;
	}) });

	await expect(page.locator('.drop')).toHaveCount(0);
	expect(requests).toEqual([]);
});

test('takes the file chooser with no files for no upload', async ({ page, lib }) => {
	await openLibrary(page, lib);
	const requests = requestsTo(page, 'upload');

	await page.locator('input[type=file]').setInputFiles([]);

	expect(requests).toEqual([]);
});

test('refuses a type that is not allowed before anything is sent, and says which file', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib);
	const requests = requestsTo(page, 'upload');

	await dropFiles(page, [upload('run.exe', Buffer.from('MZ'), 'application/octet-stream'), upload('page.php', Buffer.from('<?php'), 'text/x-php')]);

	const failed = page.getByRole('alert').filter({ hasText: 'was not uploaded' });
	await expect(failed).toContainText('run.exe was not uploaded');
	await expect(failed).toContainText('page.php was not uploaded');
	await expect(failed).toContainText('This type of file is not allowed.');
	expect(requests).toEqual([]);
	expect(disk.list()).toEqual([]);
	await expect(screens.tiles).toHaveCount(0);
});

test('refuses a file that is larger than the limit, with the limit in the message', async ({ page, lib, disk }) => {
	await openLibrary(page, lib);
	const requests = requestsTo(page, 'upload');

	await dropFiles(page, [upload('big.png', Buffer.alloc(21 * 1024 * 1024, 1))]);

	const failed = page.getByRole('alert').filter({ hasText: 'big.png was not uploaded' });
	await expect(failed).toContainText('The file is too large. The limit is 20 MB.');
	expect(requests).toEqual([]);
	expect(disk.list()).toEqual([]);
});

test('uploads the good files of a drop and reports the others', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib);

	await dropFiles(page, [upload('good.png', solid(8, 8)), upload('bad.exe', Buffer.from('MZ'), 'application/octet-stream')]);

	await expect(screens.tile('good.png')).toBeVisible();
	await expect(page.getByRole('alert')).toContainText('bad.exe was not uploaded');
	expect(disk.list()).toEqual(['good.png']);
});

test('shows what the server says about a file that is not what its name says', async ({ page, lib, disk, messages }) => {
	messages.allow(/415/);
	const screens = await openLibrary(page, lib);

	await dropFiles(page, [upload('evil.png', Buffer.from('<?php echo 1; ?>'))]);

	const failed = page.getByRole('alert').filter({ hasText: 'evil.png was not uploaded' });
	await expect(failed).toBeVisible();
	await expect(failed.locator('li')).toContainText(/\S+ \S+ \S+/);
	expect(disk.list()).toEqual([]);
	await expect(screens.tiles).toHaveCount(0);
	await failed.getByRole('button', { name: 'Close' }).click();
	await expect(failed).toHaveCount(0);
});

test('keeps an existing file when another file with the same name is uploaded', async ({ page, lib, disk }) => {
	const original = solid(8, 8);
	disk.put('cat.png', original);
	const screens = await openLibrary(page, lib);

	await dropFiles(page, [upload('cat.png', solid(9, 9))]);

	await expect(screens.tiles).toHaveCount(2);
	expect(disk.read('cat.png').equals(original)).toBe(true);
	expect(disk.list()).toHaveLength(2);
});

test('does not upload when the library has no Upload permission', async ({ page, lib, disk }) => {
	const screens = await openLibrary(page, lib, { only: 'View' });
	const requests = requestsTo(page, 'upload');

	await dropFiles(page, [upload('x.png', solid(8, 8))]);

	await expect(page.getByRole('button', { name: 'Upload' })).toHaveCount(0);
	await expect(page.locator('.drop')).toHaveCount(0);
	await expect(screens.tiles).toHaveCount(0);
	expect(requests).toEqual([]);
	expect(disk.list()).toEqual([]);
});

test('uploads from a web address and keeps the dialog open with the reason when the address is refused', async ({ page, lib, disk, messages }) => {
	messages.allow(/4\d\d/);
	const screens = await openLibrary(page, lib, { url: '1' });

	await page.getByRole('button', { name: 'From a web address' }).click();
	await screens.dialog.getByLabel('Web address').fill('http://127.0.0.1/secret.png');
	await screens.button('Upload').click();

	await expect(screens.dialog.getByRole('alert')).toContainText('This address is not on the public internet.');
	await expect(screens.dialog).toBeVisible();
	await expect(screens.dialog.getByLabel('Web address')).toHaveValue('http://127.0.0.1/secret.png');
	expect(disk.list()).toEqual([]);
});
