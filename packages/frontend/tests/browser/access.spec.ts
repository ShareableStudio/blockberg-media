/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { readFileSync } from 'node:fs';
import { dropFiles, expect, openLibrary, savedDetails, test, upload } from './support';
import { quarters, solid } from './png';

const vi = JSON.parse(readFileSync(new URL('../../lang/vi.json', import.meta.url), 'utf8')) as Record<string, string> & { errors: Record<string, string> };

test.describe('permissions', () => {
	test('shows no button that changes anything when the user may only view', async ({ page, lib, disk }) => {
		disk.put('cat.png', quarters(20, 20)).put('sub/x.png', solid(8, 8));
		const screens = await openLibrary(page, lib, { only: 'View' });

		await expect(page.getByRole('button', { name: 'New folder' })).toHaveCount(0);
		await expect(page.getByRole('button', { name: 'Upload' })).toHaveCount(0);
		await expect(page.getByRole('button', { name: 'From a web address' })).toHaveCount(0);
		await expect(page.locator('input[type=file]')).toHaveCount(0);
		await expect(screens.folderCard('sub').getByRole('button', { name: /^Actions for/ })).toHaveCount(0);
		await screens.choose('cat.png');
		for (const name of ['Edit picture', 'Rename', 'Move', 'Duplicate', 'Delete']) {
			await expect(screens.details.getByRole('button', { name })).toHaveCount(0);
		}
		await expect(screens.details.getByRole('button', { name: 'Copy address' })).toBeVisible();
		await expect(screens.details.getByRole('link', { name: 'Download' })).toBeVisible();
		await expect(screens.details.getByLabel('Description (alt text)')).toHaveAttribute('readonly', '');
		await expect(screens.details.getByLabel('Caption')).toHaveAttribute('readonly', '');
		await screens.tile('cat.png').click({ modifiers: ['ControlOrMeta'] });
		await expect(page.locator('.foot').getByRole('button', { name: 'Delete' })).toHaveCount(0);
		await expect(page.locator('.foot').getByRole('button', { name: 'Move' })).toHaveCount(0);
	});

	test('does nothing on Delete, double click or a drop when the user may only view', async ({ page, lib, disk }) => {
		disk.put('cat.png', quarters(20, 20));
		const screens = await openLibrary(page, lib, { only: 'View' });
		await screens.tile('cat.png').focus();
		await page.keyboard.press('Space');

		await page.keyboard.press('Delete');
		await screens.tile('cat.png').dblclick();
		await dropFiles(page, [upload('new.png', solid(8, 8))]);

		await expect(screens.dialog).toHaveCount(0);
		expect(disk.list()).toEqual(['cat.png']);
	});

	test('gives each permission its own button', async ({ page, lib, disk }) => {
		disk.put('cat.png', quarters(20, 20));
		const screens = await openLibrary(page, lib, { only: 'View,Upload,Rename' });

		await expect(page.getByRole('button', { name: 'Upload' })).toBeVisible();
		await expect(page.getByRole('button', { name: 'New folder' })).toHaveCount(0);
		await screens.choose('cat.png');
		await expect(screens.details.getByRole('button', { name: 'Rename' })).toBeVisible();
		await expect(screens.details.getByRole('button', { name: 'Delete' })).toHaveCount(0);
		await expect(screens.details.getByRole('button', { name: 'Move' })).toHaveCount(0);
	});

	test('offers "Save as a copy" in the picture editor only with the permission to copy', async ({ page, lib, disk }) => {
		disk.put('cat.png', quarters(20, 20));
		const withoutCopy = await openLibrary(page, lib, { only: 'View,EditImage' });
		await withoutCopy.choose('cat.png');
		await withoutCopy.details.getByRole('button', { name: 'Edit picture' }).click();
		await expect(withoutCopy.dialog).toHaveClass(/editor/);

		await expect(withoutCopy.button('Save')).toBeVisible();
		await expect(withoutCopy.button('Save as a copy')).toHaveCount(0);

		const withCopy = await openLibrary(page, lib, { only: 'View,EditImage,Copy' });
		await withCopy.choose('cat.png');
		await withCopy.details.getByRole('button', { name: 'Edit picture' }).click();
		await expect(withCopy.dialog).toHaveClass(/editor/);

		await expect(withCopy.button('Save')).toBeVisible();
		await expect(withCopy.button('Save as a copy')).toBeVisible();
	});

	test('lets the user create folders only with that permission', async ({ page, lib }) => {
		await openLibrary(page, lib, { only: 'View,CreateFolder' });

		await expect(page.getByRole('button', { name: 'New folder' })).toBeVisible();
		await expect(page.getByRole('button', { name: 'Upload' })).toHaveCount(0);
	});

	test('saves the description with the permission to edit details, and shows it read only without', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, { only: 'View,EditDetails' });
		await screens.choose('cat.png');

		await screens.details.getByLabel('Description (alt text)').fill('A cat');
		await screens.details.getByLabel('Description (alt text)').press('Tab');

		await expect(screens.notice).toHaveText('Saved');
	});

	test('tells a user who may not view that nothing is here, in a page without the screens', async ({ page, lib, disk, messages }) => {
		messages.allow(/403/);
		disk.put('secret.png', solid(8, 8));

		const response = await page.goto(`/media.php?r=app&lib=${lib}&nobody=1`);

		expect(response?.status()).toBe(403);
		await expect(page.locator('body')).toContainText('Nobody may use this library yet');
		await expect(page.locator('#app')).toHaveCount(0);
		await expect(page.locator('.tile')).toHaveCount(0);
		await expect(page.locator('script')).toHaveCount(0);
		expect(await page.content()).not.toContain('secret.png');
	});

	test('refuses a user who may do other things but not view', async ({ page, lib, messages }) => {
		messages.allow(/403/);

		const response = await page.goto(`/media.php?r=app&lib=${lib}&only=Upload`);

		expect(response?.status()).toBe(403);
		await expect(page.locator('body')).toContainText('You are not allowed to do this.');
	});

	test('sends the files of the screens to anybody, as they hold nothing private', async ({ page, lib }) => {
		const script = await page.request.get(`/media.php?r=asset&name=app.js&lib=${lib}&nobody=1`);
		const picker = await page.request.get(`/media.php?r=picker.js&lib=${lib}&nobody=1`);

		expect(script.status()).toBe(200);
		expect(script.headers()['content-type']).toBe('text/javascript; charset=utf-8');
		expect(picker.status()).toBe(200);
		expect((await picker.text()).length).toBeGreaterThan(500);
	});

	test('answers the API with an error and no file names when the user may not view', async ({ page, lib, disk }) => {
		disk.put('secret.png', solid(8, 8));

		const response = await page.request.get(`/media.php?r=items&folder=&lib=${lib}&nobody=1`);

		expect(response.status()).toBe(403);
		expect(await response.text()).not.toContain('secret.png');
	});
});

test.describe('names that hold HTML', () => {
	// The library refuses names with < > " | * ? : and shows no file that has one, so the HTML is written with entities:
	// a page that took the name for HTML would show a picture and no text.
	const evil = '&lt;img src=x onerror=window.__xss=1&gt;.png';
	const bold = "a&amp;b &lt;b&gt;bold&lt;&#47;b&gt; 'q'.png";
	const folder = '&lt;i&gt;folder';

	test('are shown as text in the grid, the details, the dialogs and the search box', async ({ page, lib, disk }) => {
		disk.put(evil, solid(8, 8)).put(bold, solid(9, 9)).put(`${folder}/inner.png`, solid(8, 8));
		const screens = await openLibrary(page, lib);

		await expect(screens.tile(evil)).toBeVisible();
		await expect(screens.tile(bold)).toBeVisible();
		await expect(screens.tile(evil).locator('.tile-name')).toHaveText(evil);
		await expect(screens.tile(bold).locator('.tile-name')).toHaveText(bold);
		await expect(screens.folderCard(folder)).toBeVisible();

		await screens.choose(evil);
		await expect(screens.details.getByRole('heading')).toHaveText(evil);
		await expect(screens.details).not.toContainText('<img');
		await screens.details.getByRole('button', { name: 'Delete' }).click();
		await expect(screens.dialog.getByRole('heading')).toHaveText(`Delete ${evil}?`);
		await screens.button('Cancel').click();
		await screens.details.getByRole('button', { name: 'Rename' }).click();
		await expect(screens.dialog.getByLabel('Name')).toHaveValue(evil);
		await screens.button('Cancel').click();

		await screens.open(folder);
		await expect(screens.crumbs).toContainText(`Library/${folder}`);
		await expect(screens.search).toHaveAttribute('placeholder', `Search in ${folder}`);
		await expect(screens.tree.getByRole('button', { name: folder, exact: true })).toHaveCount(1);

		expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
		await expect(page.locator('.media b, .media i, .media script')).toHaveCount(0);
		await expect(page.locator('.media img[onerror]')).toHaveCount(0);
	});

	test('are shown as text in the list view and after a search', async ({ page, lib, disk }) => {
		disk.put(evil, solid(8, 8));
		const screens = await openLibrary(page, lib);
		await page.getByRole('button', { name: 'List' }).click();

		await screens.search.fill('onerror=window');

		await expect(screens.tile(evil)).toBeVisible();
		await expect(page.locator('.media img[onerror]')).toHaveCount(0);
		expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
	});

	test('are shown as text in the notice and the failure of an upload', async ({ page, lib }) => {
		await openLibrary(page, lib);

		await dropFiles(page, [upload('<img src=x onerror=window.__xss=1>.exe', Buffer.from('MZ'), 'application/octet-stream')]);

		await expect(page.getByRole('alert')).toContainText('<img src=x onerror=window.__xss=1>.exe was not uploaded');
		await expect(page.locator('.media img[onerror]')).toHaveCount(0);
		expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
	});

	test('are shown as text in a description and a caption that were saved', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib);
		await screens.choose('cat.png');
		await screens.details.getByLabel('Caption').fill('<img src=x onerror=window.__xss=1>');
		await screens.details.getByLabel('Description (alt text)').fill('</textarea><img src=x onerror=window.__xss=1>');
		const saved = savedDetails(page, '</textarea><img src=x onerror=window.__xss=1>', '<img src=x onerror=window.__xss=1>');
		await screens.details.getByLabel('Description (alt text)').press('Tab');
		await saved;
		await expect(screens.notice).toHaveText('Saved');

		await page.reload();
		await screens.ready();
		await screens.choose('cat.png');

		await expect(screens.details.getByLabel('Caption')).toHaveValue('<img src=x onerror=window.__xss=1>');
		await expect(screens.details.getByLabel('Description (alt text)')).toHaveValue('</textarea><img src=x onerror=window.__xss=1>');
		await expect(page.locator('.media img[onerror]')).toHaveCount(0);
		expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
	});
});

test.describe('Vietnamese', () => {
	test('shows the screens in Vietnamese when the address asks for it', async ({ page, lib, disk }) => {
		disk.put('ảnh đẹp.png', solid(8, 8));
		const screens = await openLibrary(page, lib, { locale: 'vi' });

		await expect(page.locator('html')).toHaveAttribute('lang', 'vi');
		await expect(page.getByRole('button', { name: 'Tải lên' })).toBeVisible();
		await expect(page.getByRole('button', { name: 'Thư mục mới' })).toBeVisible();
		await expect(screens.search).toHaveAttribute('placeholder', 'Tìm trong Thư viện');
		await expect(screens.root).toContainText('Chưa chọn tệp nào');
		await screens.choose('ảnh đẹp.png');
		await expect(screens.root).toContainText('Đã chọn 1');
		await expect(screens.details.getByLabel('Chú thích')).toBeVisible();
		await expect(screens.details.getByRole('button', { name: 'Xoá' })).toBeVisible();
		await screens.details.getByRole('button', { name: 'Xoá' }).click();
		await expect(screens.dialog.getByRole('heading')).toHaveText('Xoá ảnh đẹp.png?');
		await expect(screens.button('Huỷ')).toBeVisible();
	});

	test('says why a file is refused in Vietnamese', async ({ page, lib }) => {
		await openLibrary(page, lib, { locale: 'vi' });

		await dropFiles(page, [upload('run.exe', Buffer.from('MZ'), 'application/octet-stream'), upload('big.png', Buffer.alloc(21 * 1024 * 1024, 1))]);

		const failed = page.getByRole('alert');
		await expect(failed).toContainText('Không tải lên được run.exe');
		await expect(failed).toContainText(vi.errors.file_type as string);
		await expect(failed).toContainText('Tệp quá lớn. Tối đa 20 MB.');
	});

	test('shows a message of the server in Vietnamese, not in English', async ({ page, lib, disk, messages }) => {
		messages.allow(/409/);
		disk.folderOf('taken');
		const screens = await openLibrary(page, lib, { locale: 'vi' });

		await page.getByRole('button', { name: 'Thư mục mới' }).click();
		await screens.dialog.getByLabel('Tên').fill('taken');
		await screens.button('Tạo').click();

		await expect(screens.dialog.getByRole('alert')).toHaveText(vi.errors.conflict as string);
	});

	test('switches the language with the button, and remembers it', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib);
		await expect(page.locator('html')).toHaveAttribute('lang', 'en');

		await page.getByRole('button', { name: 'Tiếng Việt' }).click();

		await expect(page.locator('html')).toHaveAttribute('lang', 'vi');
		await expect(page.getByRole('button', { name: 'Tải lên' })).toBeVisible();
		await expect(page.getByRole('button', { name: 'English' })).toBeVisible();
		await page.reload();
		await screens.ready();
		await expect(page.getByRole('button', { name: 'Tải lên' })).toBeVisible();
		await page.getByRole('button', { name: 'English' }).click();
		await expect(page.getByRole('button', { name: 'Upload' })).toBeVisible();
	});

	test('takes the language of the address before the one that was remembered', async ({ page, lib }) => {
		await openLibrary(page, lib, { locale: 'vi' });
		await page.getByRole('button', { name: 'English' }).click();

		await page.goto(`/media.php?r=app&lib=${lib}&locale=vi`);

		await expect(page.getByRole('button', { name: 'Tải lên' })).toBeVisible();
	});

	test('ignores a language that is not offered', async ({ page, lib }) => {
		await page.goto(`/media.php?r=app&lib=${lib}&locale=${encodeURIComponent('fr" onload="alert(1)')}`);

		await expect(page.locator('.media')).toBeVisible();
		await expect(page.locator('html')).toHaveAttribute('lang', 'en');
		expect(await page.locator('html').getAttribute('data-locale')).toBeNull();
		expect(await page.locator('html').getAttribute('onload')).toBeNull();
	});
});

test.describe('the other values of the address', () => {
	test('stay with the library through the requests, so the host application keeps its own values', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const seen: string[] = [];
		page.on('request', (request) => seen.push(request.url()));

		const screens = await openLibrary(page, lib, { site: 'main-shop' });

		expect(await screens.names()).toEqual(['cat.png']);
		const api = seen.filter((url) => /[?&]r=(config|items)\b/.test(url));
		expect(api).toHaveLength(2);
		for (const url of api) {
			expect(new URL(url).searchParams.get('site')).toBe('main-shop');
			expect(new URL(url).searchParams.get('lib')).toBe(lib);
		}
		const assets = seen.filter((url) => url.includes('r=asset'));
		expect(assets).toHaveLength(2);
		for (const url of assets) {
			expect(new URL(url).searchParams.get('site')).toBe('main-shop');
		}
	});
});
