/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { FrameLocator, Page } from '@playwright/test';
import { expect, openInPopup, savedDetails, test, type Disk } from './support';
import { quarters, solid } from './png';

interface Picked {
	id: string;
	size: number;
	url: string;
	[key: string]: unknown;
}

const PDF = '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n';

async function openPage(page: Page, lib: string, options: Record<string, unknown> = {}, values: Record<string, string> = {}): Promise<FrameLocator> {
	const query = new URLSearchParams({ lib, options: JSON.stringify(options), ...values });
	await page.goto(`/page.html?${query}`);
	// The script of the picker is loaded after the page: wait for the global.
	await page.waitForFunction(() => 'BlockbergMedia' in window);

	return page.frameLocator('dialog iframe');
}

/** Opens with the keyboard, so that the button has the focus in every browser, which a click does not give in Safari. */
async function open(page: Page): Promise<void> {
	await page.locator('#open').focus();
	await page.keyboard.press('Enter');
	await expect(page.locator('dialog[open]')).toBeVisible();
}

const result = (page: Page): Promise<string> => page.locator('#result').evaluate((element) => element.textContent ?? '');

/** The result that the page printed, once there is one. */
async function chosenBy<T = Picked>(page: Page): Promise<T> {
	await expect(page.locator('#result')).not.toHaveText('');

	return JSON.parse(await result(page)) as T;
}

function seed(disk: Disk): void {
	disk.put('cat.png', quarters(60, 40)).put('dog.png', solid(30, 20)).put('doc.pdf', PDF);
	disk.touch('cat.png', 1_700_000_300).touch('dog.png', 1_700_000_200).touch('doc.pdf', 1_700_000_100);
}

test('gives the file that was chosen, with everything a page needs to use it', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);

	await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
	await frame.getByRole('button', { name: 'Insert', exact: true }).click();

	await expect(page.locator('dialog')).toHaveCount(0);
	const chosen = await chosenBy(page);
	expect(Object.keys(chosen).sort()).toEqual(['alt', 'caption', 'height', 'id', 'mime', 'modified', 'name', 'size', 'type', 'url', 'width']);
	expect(chosen).toMatchObject({ id: 'cat.png', name: 'cat.png', url: `/uploads/${lib}/cat.png`, mime: 'image/png', type: 'image', width: 60, height: 40, alt: '', caption: '' });
	expect(chosen.size).toBe(disk.size('cat.png'));
	const served = await page.request.get(chosen.url);
	expect(served.status()).toBe(200);
});

test('gives the description and the caption that were saved before', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);
	await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
	await frame.getByLabel('Description (alt text)').fill('A cat in a box');
	await frame.getByLabel('Caption').fill('Mia');
	const saved = savedDetails(page, 'A cat in a box', 'Mia');
	await frame.getByLabel('Caption').press('Tab');
	await saved;
	await expect(frame.locator('.notice')).toHaveText('Saved');

	await frame.getByRole('button', { name: 'Insert', exact: true }).click();

	expect(await chosenBy(page)).toMatchObject({ alt: 'A cat in a box', caption: 'Mia' });
});

test('does not offer Insert before something is chosen', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);

	await expect(frame.getByRole('button', { name: 'Insert', exact: true })).toBeDisabled();
	await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
	await expect(frame.getByRole('button', { name: 'Insert', exact: true })).toBeEnabled();
	await frame.getByRole('button', { name: 'Clear' }).click();
	await expect(frame.getByRole('button', { name: 'Insert', exact: true })).toBeDisabled();
});

test('inserts at once with a double click', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);

	await frame.getByRole('option', { name: 'dog.png', exact: true }).dblclick();

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await chosenBy(page)).toMatchObject({ id: 'dog.png' });
});

test('inserts at once with Enter on a file', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);
	await frame.getByRole('option', { name: 'dog.png', exact: true }).focus();

	await page.keyboard.press('Enter');

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await chosenBy(page)).toMatchObject({ id: 'dog.png' });
});

test('does not edit a picture on a double click, as the picture is wanted', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40));
	const frame = await openPage(page, lib);
	await open(page);

	await frame.getByRole('option', { name: 'cat.png', exact: true }).dblclick();

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await chosenBy(page)).toMatchObject({ id: 'cat.png' });
});

test('wants one file: with two chosen it does not insert', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);

	await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
	await frame.getByRole('option', { name: 'dog.png', exact: true }).click({ modifiers: ['ControlOrMeta'] });

	await expect(frame.locator('.foot')).toContainText('2 chosen');
	await expect(frame.getByRole('button', { name: 'Insert', exact: true })).toBeDisabled();
});

test('gives a list, in the order of choosing, when several files are wanted', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { multiple: true });
	await open(page);

	await frame.getByRole('option', { name: 'dog.png', exact: true }).click();
	await frame.getByRole('option', { name: 'cat.png', exact: true }).click({ modifiers: ['ControlOrMeta'] });
	await expect(frame.getByRole('button', { name: 'Insert 2' })).toBeEnabled();
	await frame.getByRole('button', { name: 'Insert 2' }).click();

	await expect(page.locator('dialog')).toHaveCount(0);
	const chosen = await chosenBy<Picked[]>(page);
	expect(Array.isArray(chosen)).toBe(true);
	expect(chosen.map((file) => file.id)).toEqual(['dog.png', 'cat.png']);
});

test('gives a list of one when several are wanted and one is chosen', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { multiple: true });
	await open(page);

	await frame.getByRole('option', { name: 'dog.png', exact: true }).click();
	await frame.getByRole('button', { name: 'Insert', exact: true }).click();

	expect((await chosenBy<Picked[]>(page)).map((file) => file.id)).toEqual(['dog.png']);
});

test('shows only the kinds that were asked for, in the list and in the file chooser', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { types: ['image'] });
	await open(page);

	await expect(frame.locator('.tile')).toHaveCount(2);
	await expect(frame.getByRole('option', { name: 'doc.pdf', exact: true })).toHaveCount(0);
	await expect(frame.getByLabel('Type')).toHaveCount(0);
	const accept = await frame.locator('input[type=file]').getAttribute('accept');
	expect(accept).toContain('.png');
	expect(accept).not.toContain('.pdf');
});

test('shows only documents when documents are asked for', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { types: ['document'] });
	await open(page);

	await expect(frame.locator('.tile')).toHaveCount(1);
	await expect(frame.getByRole('option', { name: 'doc.pdf', exact: true })).toBeVisible();
});

test('shows only the MIME types that were asked for', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { types: ['application/pdf'] });
	await open(page);

	await expect(frame.locator('.tile')).toHaveCount(1);
	await expect(frame.getByRole('option', { name: 'doc.pdf', exact: true })).toBeVisible();
});

test('refuses to upload a kind that was not asked for', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { types: ['image'] });
	await open(page);

	await frame.locator('input[type=file]').setInputFiles({ name: 'more.pdf', mimeType: 'application/pdf', buffer: Buffer.from(PDF) });

	await expect(frame.getByRole('alert')).toContainText('more.pdf was not uploaded');
	expect(disk.list()).not.toContain('more.pdf');
});

test('uploads in the picker, chooses the new file, and sends the token of the application', async ({ page, lib, disk }) => {
	const frame = await openPage(page, lib, { csrf: { header: 'X-Host-Token', token: 'host-123' } });
	const posts: Record<string, string>[] = [];
	page.on('request', (request) => {
		if (request.method() === 'POST') {
			posts.push(request.headers());
		}
	});
	await open(page);

	await frame.locator('input[type=file]').setInputFiles({ name: 'new.png', mimeType: 'image/png', buffer: solid(10, 10) });

	await expect(frame.getByRole('option', { name: 'new.png', exact: true })).toHaveAttribute('aria-selected', 'true');
	expect(posts).toHaveLength(1);
	expect(posts[0]?.['x-host-token']).toBe('host-123');
	expect(posts[0]?.['x-csrf-token']).toBeTruthy();
	await frame.getByRole('button', { name: 'Insert', exact: true }).click();
	expect(await chosenBy(page)).toMatchObject({ id: 'new.png' });
	expect(disk.list()).toEqual(['new.png']);
});

test('opens in the folder that was asked for and gives the path of what is chosen there', async ({ page, lib, disk }) => {
	disk.put('sub/deep/x.png', solid(8, 8));
	const frame = await openPage(page, lib, { folder: 'sub/deep' });
	await open(page);

	await expect(frame.locator('.crumbs')).toContainText('Library/sub/deep');
	await frame.getByRole('option', { name: 'x.png', exact: true }).dblclick();

	expect(await chosenBy(page)).toMatchObject({ id: 'sub/deep/x.png', url: `/uploads/${lib}/sub/deep/x.png` });
});

test('shows the picker in Vietnamese when asked', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { locale: 'vi' });
	await open(page);

	await expect(frame.getByRole('button', { name: 'Chèn', exact: true })).toBeVisible();
	await expect(frame.getByRole('button', { name: 'Tải lên' })).toBeVisible();
	await expect(frame.locator('html')).toHaveAttribute('lang', 'vi');
});

test('has no language switch, and no upload for a user who may only view', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib, { url: `/media.php?lib=${lib}&only=View` });
	await open(page);

	await expect(frame.getByRole('button', { name: 'Tiếng Việt' })).toHaveCount(0);
	await expect(frame.getByRole('button', { name: 'Upload' })).toHaveCount(0);
	await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
	await frame.getByRole('button', { name: 'Insert', exact: true }).click();
	expect(await chosenBy(page)).toMatchObject({ id: 'cat.png' });
});

test('answers null when the user closes the library with its own button', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);

	await frame.getByRole('button', { name: 'Close' }).click();

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
});

test('answers null on Escape, and gives the focus back to the button that opened it', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);
	await frame.locator('h1').click();

	await page.keyboard.press('Escape');

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
	await expect(page.locator('#open')).toBeFocused();
});

test('answers null on Escape when the focus has not entered the screens yet', async ({ page, lib, disk }) => {
	seed(disk);
	await openPage(page, lib);
	await open(page);
	await expect(page.frameLocator('dialog iframe').locator('.media')).toBeVisible();

	await page.keyboard.press('Escape');

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
	await expect(page.locator('#open')).toBeFocused();
});

test('closes only a dialog of the screens on Escape, then the library on the next', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);
	await frame.getByRole('button', { name: 'New folder' }).click();
	await expect(frame.locator('dialog[open]')).toBeVisible();

	await page.keyboard.press('Escape');

	await expect(frame.locator('dialog[open]')).toHaveCount(0);
	await expect(page.locator('dialog[open]')).toHaveCount(1);
	expect(await result(page)).toBe('');
	await frame.getByRole('option', { name: 'cat.png', exact: true }).focus();
	await page.keyboard.press('Escape');
	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
});

test('keeps Insert usable with the details of the file open, at the width of a tablet', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize({ width: 900, height: 700 });
	const frame = await openPage(page, lib);
	await open(page);

	await frame.getByRole('option', { name: 'cat.png', exact: true }).click();

	await expect(frame.locator('aside.details')).toBeVisible();
	const insert = frame.getByRole('button', { name: 'Insert', exact: true });
	await expect.poll(() => insert.evaluate((button) => {
		const box = button.getBoundingClientRect();

		return document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === button;
	})).toBe(true);
	await insert.click({ timeout: 5000 });
	expect(await chosenBy(page)).toMatchObject({ id: 'cat.png' });
});

test('does not open the details when the tick box is clicked on a narrow screen', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize({ width: 900, height: 700 });
	const frame = await openPage(page, lib, { multiple: true });
	await open(page);

	await frame.getByRole('option', { name: 'cat.png', exact: true }).locator('.tile-box').click();

	await expect(frame.getByRole('option', { name: 'cat.png', exact: true })).toHaveAttribute('aria-selected', 'true');
	await expect(frame.locator('aside.details')).toHaveCount(0);
});

test('closes the folder list of a narrow screen first on Escape', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize({ width: 600, height: 800 });
	const frame = await openPage(page, lib);
	await open(page);
	await frame.getByRole('button', { name: 'Show folders' }).click();
	await expect(frame.locator('.side')).toHaveClass(/is-open/);

	await page.keyboard.press('Escape');

	await expect(frame.locator('.side')).not.toHaveClass(/is-open/);
	await expect(page.locator('dialog[open]')).toHaveCount(1);
});

test('answers null when the dark background is clicked', async ({ page, lib, disk }) => {
	seed(disk);
	await openPage(page, lib);
	await open(page);

	await page.mouse.click(8, 8);

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
});

test('stays open when the screens in the frame are clicked', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);

	await frame.locator('h1').click();
	await frame.locator('.main').click({ position: { x: 5, y: 5 } });

	await expect(page.locator('dialog[open]')).toHaveCount(1);
	expect(await result(page)).toBe('');
});

test('can be opened again after it was closed, with a result of its own each time', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);
	await frame.getByRole('option', { name: 'cat.png', exact: true }).dblclick();
	await expect(page.locator('#result')).toContainText('cat.png');

	await open(page);
	await frame.getByRole('button', { name: 'Close' }).click();

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
});

test('is not changed by the styles of the page around it', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	await open(page);
	await expect(frame.locator('.media')).toBeVisible();

	const dialog = (await page.locator('dialog').boundingBox()) as { x: number; y: number; width: number; height: number };
	const iframe = (await page.locator('dialog iframe').boundingBox()) as { width: number; height: number };
	const view = page.viewportSize() as { width: number; height: number };
	expect(dialog).toMatchObject({ x: 0, y: 0 });
	expect(dialog.width).toBeCloseTo(view.width, 0);
	expect(dialog.height).toBeCloseTo(view.height, 0);
	expect(iframe.height).toBeGreaterThan(view.height * 0.85);
	expect(iframe.width).toBeGreaterThan(view.width * 0.9);
	expect(await page.locator('dialog iframe').evaluate((element) => getComputedStyle(element).borderTopWidth)).toBe('0px');
});

test('has a close button of its own that the styles of the page do not change, when the screens can not load', async ({ page, lib, disk, messages }) => {
	messages.allow(/Failed to load|ERR_|NetworkError|abort|blocked/i);
	seed(disk);
	await page.route('**/media.php?*r=app*', (route) => route.abort());
	await openPage(page, lib);
	await open(page);

	const button = page.locator('dialog > button');
	await expect(button).toHaveText('Close');
	expect(await button.evaluate((element) => getComputedStyle(element).textTransform)).toBe('none');
	expect(await button.evaluate((element) => getComputedStyle(element).position)).toBe('absolute');
	await button.click();

	await expect(page.locator('dialog')).toHaveCount(0);
	expect(await result(page)).toBe('null');
});

test('refuses an address on another site, and opens nothing', async ({ page, lib, messages }) => {
	messages.allow(/same site/);
	await openPage(page, lib, { url: 'https://evil.example/media.php' });

	await page.locator('#open').click();

	await expect(page.locator('dialog')).toHaveCount(0);
	await expect(page.locator('iframe')).toHaveCount(0);
	expect(await result(page)).toBe('');
});

test('is not shown in a frame of another site', async ({ page, lib, messages }) => {
	messages.allow(/frame|Refused|blocked|ancestor/i);
	// 127.0.0.1 and localhost are two sites for a browser, though they are the same server here.
	await page.goto('http://127.0.0.1:8000/page.html');
	await page.evaluate((address) => {
		const frame = document.createElement('iframe');
		frame.id = 'foreign';
		frame.src = address;
		document.body.append(frame);
	}, `http://localhost:8000/media.php?r=app&lib=${lib}`);

	await page.waitForTimeout(1500);

	// A frame that was refused shows an error page of the browser, never the screens. Some browsers keep the address.
	for (const frame of page.frames().filter((found) => found.url().includes('media.php'))) {
		const html = await Promise.race([frame.content(), new Promise<string>((resolve) => setTimeout(() => resolve(''), 2000))]);
		expect(html).not.toContain('id="app"');
		expect(html).not.toContain('Blockberg Media');
	}
	expect(await page.locator('#foreign').count()).toBe(1);
});

test('keeps the styles of the screens out of the page', async ({ page, lib, disk }) => {
	seed(disk);
	const frame = await openPage(page, lib);
	const before = await page.evaluate(() => [getComputedStyle(document.body).overflow, getComputedStyle(document.body).fontFamily, getComputedStyle(document.querySelector('#open') as Element).borderTopWidth]);
	await open(page);
	await expect(frame.locator('.media')).toBeVisible();

	await frame.getByRole('button', { name: 'Close' }).click();

	const after = await page.evaluate(() => [getComputedStyle(document.body).overflow, getComputedStyle(document.body).fontFamily, getComputedStyle(document.querySelector('#open') as Element).borderTopWidth]);
	expect(after).toEqual(before);
});

test.describe('a button with data-blockberg-media', () => {
	const state = (page: Page): Promise<{ value: string; src: string | null; alt: string; events: string[]; submitted: boolean }> =>
		page.evaluate(() => ({
			value: (document.getElementById('cover') as HTMLInputElement).value,
			src: document.getElementById('preview')?.getAttribute('src') ?? null,
			alt: (document.getElementById('preview') as HTMLImageElement).alt,
			events: (window as unknown as { __events: string[] }).__events,
			submitted: (window as unknown as { __submitted?: boolean }).__submitted === true,
		}));

	test('fills the field and the picture, tells the field, and does not submit the form', async ({ page, lib, disk }) => {
		seed(disk);
		const frame = await openPage(page, lib);
		await page.locator('#icon').click();

		await expect(page.locator('dialog[open]')).toBeVisible();
		await expect(frame.locator('.tile')).toHaveCount(2);
		await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
		await frame.getByLabel('Description (alt text)').fill('A cat');
		await frame.getByLabel('Description (alt text)').press('Tab');
		await expect(frame.locator('.notice')).toHaveText('Saved');
		await frame.getByRole('button', { name: 'Insert', exact: true }).click();

		await expect(page.locator('dialog')).toHaveCount(0);
		expect(await state(page)).toEqual({ value: `/uploads/${lib}/cat.png`, src: `/uploads/${lib}/cat.png`, alt: 'A cat', events: ['input', 'change'], submitted: false });
	});

	test('changes nothing when the library is closed', async ({ page, lib, disk }) => {
		seed(disk);
		const frame = await openPage(page, lib);
		await page.locator('#pick').click();

		await frame.getByRole('button', { name: 'Close' }).click();

		await expect(page.locator('dialog')).toHaveCount(0);
		expect(await state(page)).toEqual({ value: '', src: null, alt: '', events: [], submitted: false });
	});

	test('opens with the keyboard, and the focus comes back to the button', async ({ page, lib, disk }) => {
		seed(disk);
		const frame = await openPage(page, lib);
		await page.locator('#pick').focus();

		await page.keyboard.press('Enter');
		await expect(page.locator('dialog[open]')).toBeVisible();
		await frame.getByRole('option', { name: 'dog.png', exact: true }).dblclick();

		await expect(page.locator('dialog')).toHaveCount(0);
		expect((await state(page)).value).toBe(`/uploads/${lib}/dog.png`);
		await expect(page.locator('#pick')).toBeFocused();
		expect((await state(page)).submitted).toBe(false);
	});
});

test.describe('a static copy of the picker', () => {
	test('finds the library by data-url, for a button and for open()', async ({ page, lib, disk }) => {
		seed(disk);
		await page.goto(`/static.html?lib=${lib}`);
		await page.waitForFunction(() => 'BlockbergMedia' in window);
		const frame = page.frameLocator('dialog iframe');

		await page.locator('#pick').click();
		await expect(page.locator('dialog[open]')).toBeVisible();
		await expect(frame.locator('.tile')).toHaveCount(2);
		await frame.getByRole('option', { name: 'cat.png', exact: true }).click();
		await frame.getByRole('button', { name: 'Insert', exact: true }).click();
		await expect(page.locator('dialog')).toHaveCount(0);
		await expect(page.locator('#cover')).toHaveValue(`/uploads/${lib}/cat.png`);
		await expect(page.locator('#preview')).toHaveAttribute('src', `/uploads/${lib}/cat.png`);

		await open(page);
		await frame.getByRole('option', { name: 'dog.png', exact: true }).click();
		await frame.getByRole('button', { name: 'Insert', exact: true }).click();
		expect((await chosenBy(page)).url).toBe(`/uploads/${lib}/dog.png`);
	});
});

test.describe('in a pop-up of the page', () => {
	test('fills the element, without a shade and without a close button of ours', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const { body, frame, screens } = await openInPopup(page);

		await expect(screens.locator('.tile')).toHaveCount(3);

		expect(await frame.boundingBox()).toEqual(await body.boundingBox());
		await expect(frame).toHaveCSS('border-top-width', '0px');
		await expect(page.locator('dialog')).toHaveCount(0);
		await expect(page.getByRole('button', { name: 'Close' })).toHaveCount(0);
		await expect(screens.getByRole('button', { name: 'Close' })).toHaveCount(0);
	});

	test('gives the file that was chosen, and takes only the frame away', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const { body, frame, screens, answer } = await openInPopup(page);

		await screens.getByRole('option', { name: 'cat.png', exact: true }).click();
		await screens.getByRole('button', { name: 'Insert', exact: true }).click();

		await expect(answer).toContainText('"id":"cat.png"');
		await expect(frame).toHaveCount(0);
		await expect(body).toBeVisible();
	});

	test('gives a list when several files are wanted', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const { frame, screens, answer } = await openInPopup(page, { multiple: true });

		await screens.getByRole('option', { name: 'dog.png', exact: true }).click();
		await screens.getByRole('option', { name: 'cat.png', exact: true }).click({ modifiers: ['ControlOrMeta'] });
		await screens.getByRole('button', { name: 'Insert 2' }).click();

		await expect(answer).not.toHaveText('');
		expect((JSON.parse(await answer.innerText()) as Picked[]).map((file) => file.id)).toEqual(['dog.png', 'cat.png']);
		await expect(frame).toHaveCount(0);
	});

	test('inserts with a double click, also a file that the details open over', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const { screens, answer } = await openInPopup(page);

		await screens.getByRole('option', { name: 'dog.png', exact: true }).dblclick();

		await expect(answer).toContainText('"id":"dog.png"');
	});

	test('answers null on Escape in the screens, and leaves the pop-up to the page', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const { body, frame, screens, answer } = await openInPopup(page);
		await expect(screens.locator('.tile')).toHaveCount(3);

		await page.keyboard.press('Escape');

		await expect(answer).toHaveText('null');
		await expect(frame).toHaveCount(0);
		await expect(body).toBeVisible();
	});

	for (const [name, close] of Object.entries({
		'removes the element': (body: Element) => body.remove(),
		'removes the whole pop-up': (body: Element) => body.parentElement?.remove(),
		'empties the element': (body: Element) => body.replaceChildren(),
	})) {
		test(`answers null when the page ${name}`, async ({ page, lib, disk }) => {
			seed(disk);
			await openPage(page, lib);
			const { body, screens, answer } = await openInPopup(page);
			await expect(screens.locator('.tile')).toHaveCount(3);

			await body.evaluate(close);

			await expect(answer).toHaveText('null');
			await expect(page.locator('iframe')).toHaveCount(0);
		});
	}

	test('gives each of two pop-ups its own answer', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const one = await openInPopup(page, {}, 'one');
		const two = await openInPopup(page, {}, 'two');
		await expect(one.screens.locator('.tile')).toHaveCount(3);

		await two.screens.getByRole('option', { name: 'dog.png', exact: true }).click();
		await two.screens.getByRole('button', { name: 'Insert', exact: true }).click();

		await expect(two.answer).toContainText('"id":"dog.png"');
		await expect(one.answer).toHaveText('');
		await one.screens.getByRole('option', { name: 'cat.png', exact: true }).click();
		await one.screens.getByRole('button', { name: 'Insert', exact: true }).click();
		await expect(one.answer).toContainText('"id":"cat.png"');
	});

	test('answers null on Escape in a modal dialog of the page, after a dialog of the screens', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const { frame, screens, answer } = await openInPopup(page, {}, 'popup', 'dialog');
		await screens.getByRole('button', { name: 'New folder' }).click();
		await expect(screens.locator('dialog[open]')).toBeVisible();

		await page.keyboard.press('Escape');

		await expect(screens.locator('dialog[open]')).toHaveCount(0);
		await expect(page.locator('#popup[open]')).toHaveCount(1);
		await expect(answer).toHaveText('');
		await screens.getByRole('option', { name: 'cat.png', exact: true }).focus();
		await page.keyboard.press('Escape');
		await expect(answer).toHaveText('null');
		await expect(frame).toHaveCount(0);
	});

	test('can be opened again in the same pop-up', async ({ page, lib, disk }) => {
		seed(disk);
		await openPage(page, lib);
		const first = await openInPopup(page);
		await expect(first.screens.locator('.tile')).toHaveCount(3);
		await page.keyboard.press('Escape');
		await expect(first.answer).toHaveText('null');

		const second = await openInPopup(page);
		await second.screens.getByRole('option', { name: 'cat.png', exact: true }).dblclick();

		await expect(second.answer).toContainText('"id":"cat.png"');
	});

	test('fits a pop-up on a screen of 360 pixels, with Insert in reach', async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize({ width: 360, height: 640 });
		await openPage(page, lib);
		const { body, frame, screens, answer } = await openInPopup(page);

		await screens.getByRole('option', { name: 'cat.png', exact: true }).click();

		expect(await frame.boundingBox()).toEqual(await body.boundingBox());
		expect((await frame.boundingBox())?.width).toBeLessThanOrEqual(360);
		expect(await screens.locator('html').evaluate((html) => html.scrollWidth - html.clientWidth)).toBeLessThanOrEqual(0);
		await screens.getByRole('button', { name: 'Insert', exact: true }).click({ timeout: 5000 });
		await expect(answer).toContainText('"id":"cat.png"');
	});
});
