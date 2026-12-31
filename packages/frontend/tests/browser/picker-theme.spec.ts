/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */
import type { FrameLocator, Page } from '@playwright/test';
import { own } from './look';
import { solid } from './png';
import { expect, openInPopup, test, type Messages } from './support';

const THEME = `:root {
	--blockberg-media-backdrop: rgb(20 30 60 / 70%); --blockberg-media-paper: #17191d; --blockberg-media-text: #ececec;
	--blockberg-media-radius: 4px; --blockberg-media-font: Georgia, serif; --blockberg-media-main: #ff0000;
}`;

/** Rules of a page that has no manners. None is marked as important: those are what the picker has to win over. */
const RUDE = `
	* { letter-spacing: 9px; box-sizing: content-box; }
	div, dialog, iframe, button { margin: 40px; padding: 33px; transform: rotate(4deg); opacity: 0.4; filter: blur(2px); }
	dialog, body dialog[open] { display: inline; position: static; width: 50px; background: red; border: 9px solid lime; color: red; }
	html body dialog iframe { width: 10px; height: 10px; background: red; border-radius: 50px; visibility: hidden; }
	html body dialog button { background: lime; color: red; border: 5px dotted red; border-radius: 50px; font: italic 40px cursive; text-transform: uppercase; }
	:root { --radius: 99px; --paper: red; --ink: red; }
`;

async function openPicker(page: Page, lib: string, css: string, address = `/media.php?lib=${lib}`): Promise<FrameLocator> {
	await page.goto(`/page.html?lib=${lib}&options=${encodeURIComponent(JSON.stringify({ url: address }))}`);
	await page.waitForFunction(() => 'BlockbergMedia' in window);
	if (css !== '') {
		await page.addStyleTag({ content: css });
	}
	// Not a click: the rude rules move the button of the page.
	await page.evaluate(() => (document.querySelector('#open') as HTMLElement).click());
	await expect(page.locator('dialog[open]')).toHaveCount(1);

	return page.frameLocator('dialog iframe');
}

/** The Close button of the picker is there only as long as the screens are not. */
async function withoutScreens(page: Page, messages: Messages): Promise<void> {
	messages.allow(/Failed to load|ERR_|NetworkError|abort|blocked/i);
	await page.route('**/media.php?*r=app*', (route) => route.abort());
}

/** Everything the browser computed for the parts of the picker, but for the variables. */
async function computed(page: Page): Promise<Record<string, Record<string, string>>> {
	return page.evaluate(() => Object.fromEntries(['dialog', 'dialog > iframe', 'dialog > button'].map((selector) => {
		const style = getComputedStyle(document.querySelector(selector) as Element);

		return [selector, Object.fromEntries([...style].filter((name) => !name.startsWith('--')).map((name) => [name, style.getPropertyValue(name)]))];
	})));
}

test('gives the frame the look it always had on a page without a theme', async ({ page, lib, messages }) => {
	await withoutScreens(page, messages);
	await openPicker(page, lib, '');

	await expect(page.locator('dialog')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0.6)');
	await expect(page.locator('dialog iframe')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
	await expect(page.locator('dialog iframe')).toHaveCSS('border-radius', '14px');
	const close = page.locator('dialog > button');
	await expect(close).toHaveCSS('background-color', 'rgb(255, 255, 255)');
	await expect(close).toHaveCSS('color', 'rgb(17, 17, 17)');
	await expect(close).toHaveCSS('border-top-color', 'rgb(17, 17, 17)');
	await expect(close).toHaveCSS('border-radius', '8px');
	await expect(close).toHaveCSS('font-family', 'system-ui, sans-serif');
});

test('takes the theme of the page for the frame and its Close button', async ({ page, lib, messages }) => {
	await withoutScreens(page, messages);
	await openPicker(page, lib, THEME);

	await expect(page.locator('dialog')).toHaveCSS('background-color', 'rgba(20, 30, 60, 0.7)');
	await expect(page.locator('dialog iframe')).toHaveCSS('background-color', 'rgb(23, 25, 29)');
	await expect(page.locator('dialog iframe')).toHaveCSS('border-radius', '7px');
	const close = page.locator('dialog > button');
	await expect(close).toHaveCSS('background-color', 'rgb(23, 25, 29)');
	await expect(close).toHaveCSS('color', 'rgb(236, 236, 236)');
	await expect(close).toHaveCSS('border-top-color', 'rgb(236, 236, 236)');
	await expect(close).toHaveCSS('border-radius', '4px');
	await expect(close).toHaveCSS('font-family', 'Georgia, serif');
	await expect(close).toHaveCSS('font-weight', '600');
});

test('reads no variable of the page without its full name', async ({ page, lib, messages }) => {
	await withoutScreens(page, messages);
	await openPicker(page, lib, THEME.replaceAll('--blockberg-media-', '--blockberg-'));

	await expect(page.locator('dialog')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0.6)');
	await expect(page.locator('dialog > button')).toHaveCSS('color', 'rgb(17, 17, 17)');
});

for (const [name, theme] of Object.entries({ 'without a theme': '', 'with a theme': THEME })) {
	test(`is not changed by the rules of a rude page, ${name}`, async ({ page, lib, messages }) => {
		await withoutScreens(page, messages);
		await openPicker(page, lib, theme);
		const expected = await computed(page);
		expect(Object.keys(expected.dialog ?? {}).length).toBeGreaterThan(100);

		await openPicker(page, lib, RUDE + theme);

		expect(await page.locator('#open').evaluate((button) => getComputedStyle(button).letterSpacing), 'The rules do apply to the page').toBe('9px');
		expect(await computed(page)).toEqual(expected);
	});
}

test('does not give the theme of the page to the screens, which have their own', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const frame = await openPicker(page, lib, THEME);

	await expect(frame.locator('.media')).toBeVisible();
	await expect(frame.locator('body')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
	await expect(frame.getByRole('button', { name: 'Upload' })).toHaveCSS('background-color', 'rgb(17, 17, 17)');
});

test('shows the screens in the theme of the library', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const address = own(disk, lib, 'theme.css', THEME);
	const frame = await openPicker(page, lib, '', `/media.php?lib=${lib}&title=Ours&styles=${encodeURIComponent(address)}`);

	await expect(frame.locator('body')).toHaveCSS('background-color', 'rgb(23, 25, 29)');
	await expect(frame.getByRole('button', { name: 'Upload' })).toHaveCSS('background-color', 'rgb(255, 0, 0)');
	await expect(frame.getByRole('heading', { level: 1 })).toHaveText('Ours');
	await expect(page.locator('dialog iframe')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
	await expect(page.locator('dialog > button')).toHaveCount(0);
});

test.describe('in a pop-up of the page', () => {
	/** The frame as the browser computed it, on a page with these rules. */
	async function frameOn(page: Page, lib: string, css: string): Promise<Record<string, string>> {
		await page.goto(`/page.html?lib=${lib}`);
		await page.waitForFunction(() => 'BlockbergMedia' in window);
		await page.addStyleTag({ content: css });
		const { frame, screens } = await openInPopup(page);
		await expect(screens.locator('.media')).toBeVisible();

		return frame.evaluate((element) => {
			const style = getComputedStyle(element);

			return Object.fromEntries([...style].filter((name) => !name.startsWith('--')).map((name) => [name, style.getPropertyValue(name)]));
		});
	}

	test('takes the paper of the theme, and has no round corners of its own', async ({ page, lib }) => {
		expect(await frameOn(page, lib, THEME)).toMatchObject({ 'background-color': 'rgb(23, 25, 29)', 'border-top-left-radius': '0px' });
	});

	test('is not changed by the rules of a rude page', async ({ page, lib }) => {
		// The size of the pop-up is the page's own; only the frame in it is ours.
		const size = '#popup { width: 700px !important; max-width: none !important; } #popup .body { margin: 0; padding: 0; }';
		const expected = await frameOn(page, lib, size);
		expect(Object.keys(expected).length).toBeGreaterThan(100);

		const rude = await frameOn(page, lib, RUDE.replaceAll('html body dialog', 'html body') + size);

		expect(rude).toEqual(expected);
	});
});
