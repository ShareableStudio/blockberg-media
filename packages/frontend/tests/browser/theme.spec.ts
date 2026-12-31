/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */
import type { Locator, Page } from '@playwright/test';
import { LETTER_WIDTH, makeFont } from './font';
import { colourOf, contrasts, documentedDark, own, weakTexts, withoutColorMix, type Colour } from './look';
import { pixelAt, quarters, readPng, solid, type Picture } from './png';
import { dropFiles, expect, openLibrary, test, transferOf, upload, type Disk, type Messages, type Screens } from './support';

const INK = 'rgb(17, 17, 17)';
const PAPER = 'rgb(255, 255, 255)';
const GREEN = 'rgb(11, 110, 79)';

/** The colours of the dark example in the documentation. */
const DARK = { paper: 'rgb(23, 25, 29)', text: 'rgb(236, 236, 236)', main: 'rgb(122, 162, 255)', onMain: 'rgb(16, 19, 26)', error: 'rgb(255, 154, 165)' };

const LOUD = `:root {
	--blockberg-media-paper: #ffd0e0; --blockberg-media-text: #004000; --blockberg-media-main: #a00000; --blockberg-media-main-text: #ffff00;
	--blockberg-media-selected: #0000a0; --blockberg-media-selected-text: #00ffff; --blockberg-media-quiet: #606000; --blockberg-media-line: #ff00ff;
	--blockberg-media-field: #ff8000; --blockberg-media-soft: #c0ffc0; --blockberg-media-error: #800080; --blockberg-media-focus: #ff0000;
}`;

function seed(disk: Disk): void {
	disk.folderOf('docs').put('cat.png', quarters(120, 80)).put('dog.png', solid(30, 20));
	disk.touch('cat.png', 1_700_000_200).touch('dog.png', 1_700_000_100);
}

async function openThemed(page: Page, lib: string, disk: Disk, css: string, values: Record<string, string> = {}): Promise<Screens> {
	return openLibrary(page, lib, { styles: own(disk, lib, 'theme.css', css), ...values });
}

/** What the screen shows there, one pixel for each of the page. */
async function look(page: Page, messages: Messages, clip: { x: number; y: number; width: number; height: number }): Promise<Picture> {
	expect(messages.found, 'Before the picture of the screen').toEqual([]);
	if (page.context().browser()?.browserType().name() === 'webkit') {
		// Playwright adds a stylesheet of its own to the page for a picture of WebKit, and the policy refuses it.
		messages.allow(/Refused to apply a stylesheet because its hash/, /style-src-elem inline/);
	}

	return readPng(await page.screenshot({ clip, scale: 'css', caret: 'initial' }));
}

async function openEditor(screens: Screens): Promise<Locator> {
	await screens.choose('cat.png');
	await screens.details.getByRole('button', { name: 'Edit picture' }).click();
	await expect(screens.dialog).toHaveClass(/editor/);

	return screens.dialog;
}

/** Makes the next save of the details fail, so that the error notice comes up. */
async function failToSave(page: Page, screens: Screens): Promise<void> {
	await page.route(/[?&]r=details/, (route) => route.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"The disk is full.","code":"server"}' }));
	await screens.details.getByLabel('Caption').fill('Mia');
	await screens.details.getByLabel('Caption').press('Tab');
	await expect(screens.notice).toHaveText('The disk is full.');
}

test('has the colours it always had without a theme', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openLibrary(page, lib);
	await screens.choose('cat.png');
	const main = page.getByRole('button', { name: 'Upload' });

	await expect(page.locator('body')).toHaveCSS('background-color', PAPER);
	await expect(page.locator('body')).toHaveCSS('color', INK);
	await expect(main).toHaveCSS('background-color', INK);
	await expect(main).toHaveCSS('color', PAPER);
	await expect(main).toHaveCSS('border-radius', '8px');
	await expect(page.locator('.node.is-current')).toHaveCSS('background-color', INK);
	await expect(page.locator('html')).toHaveCSS('color-scheme', 'light');
	const greys: [Locator, string, Colour][] = [
		[page.locator('.foot > span'), 'color', [0x63, 0x63, 0x63, 1]],
		[page.locator('.foot'), 'border-top-color', [0xdd, 0xdd, 0xdd, 1]],
		[screens.search, 'border-top-color', [0x8a, 0x8a, 0x8a, 1]],
		[screens.details.locator('.preview'), 'background-color', [0xf3, 0xf3, 0xf3, 1]],
	];
	for (const [element, property, colour] of greys) {
		expect(await colourOf(element, property), property).toEqual(colour);
	}
	await expect.poll(() => weakTexts(screens.root)).toEqual([]);
});

test('takes the main colour alone for the main button and everything chosen, and nothing else', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openThemed(page, lib, disk, ':root { --blockberg-media-main: #0b6e4f; }');
	await screens.choose('cat.png');

	const main = page.getByRole('button', { name: 'Upload' });
	await expect(main).toHaveCSS('background-color', GREEN);
	await expect(main).toHaveCSS('border-top-color', GREEN);
	await expect(main).toHaveCSS('color', PAPER);
	await expect(screens.tile('cat.png').locator('.tile-box')).toHaveCSS('background-color', GREEN);
	await expect(page.locator('.node.is-current')).toHaveCSS('background-color', GREEN);
	await expect(page.getByRole('button', { name: 'Grid' })).toHaveCSS('background-color', GREEN);
	await expect(page.locator('body')).toHaveCSS('background-color', PAPER);
	await expect(page.locator('body')).toHaveCSS('color', INK);
	await expect(page.getByRole('button', { name: 'New folder' })).toHaveCSS('border-top-color', INK);
	await expect.poll(() => weakTexts(screens.root)).toEqual([]);

	await page.getByRole('button', { name: 'New folder' }).click();
	await expect(screens.button('Create')).toHaveCSS('background-color', GREEN);
	await expect(screens.button('Cancel')).toHaveCSS('background-color', PAPER);
});

test('reads no variable without its full name', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openThemed(page, lib, disk, LOUD.replaceAll('--blockberg-media-', '--blockberg-'));

	await expect(page.locator('body')).toHaveCSS('background-color', PAPER);
	await expect(page.locator('body')).toHaveCSS('color', INK);
	await expect(page.getByRole('button', { name: 'Upload' })).toHaveCSS('background-color', INK);
	expect(await colourOf(screens.search, 'border-top-color')).toEqual([0x8a, 0x8a, 0x8a, 1]);
});

test('lets the last of several stylesheets win', async ({ page, lib, disk }) => {
	const first = own(disk, lib, 'first.css', ':root { --blockberg-media-main: #ff0000; --blockberg-media-radius: 3px; }');
	const last = own(disk, lib, 'last.css', ':root { --blockberg-media-main: #0b6e4f; }');
	await openLibrary(page, lib, { styles: `${first},${last}?v=2` });

	const main = page.getByRole('button', { name: 'Upload' });
	await expect(main).toHaveCSS('background-color', GREEN);
	await expect(main).toHaveCSS('border-radius', '3px');
});

test('shows every part in the dark example of the documentation', async ({ page, lib, disk, messages }) => {
	messages.allow(/500/);
	seed(disk);
	const screens = await openThemed(page, lib, disk, documentedDark());
	await expect(page.locator('html')).toHaveCSS('color-scheme', 'dark');
	await expect(page.locator('body')).toHaveCSS('background-color', DARK.paper);
	await expect(page.locator('body')).toHaveCSS('color', DARK.text);
	await expect(page.getByRole('button', { name: 'Upload' })).toHaveCSS('background-color', DARK.main);
	await expect(page.getByRole('button', { name: 'Upload' })).toHaveCSS('color', DARK.onMain);
	await expect(page.getByLabel('Sort')).toHaveCSS('background-color', DARK.paper);

	await page.getByRole('button', { name: 'Actions for docs' }).click();
	await expect(page.locator('.menu')).toHaveCSS('background-color', DARK.paper);
	await expect(page.locator('.menu')).toHaveCSS('border-top-color', DARK.text);
	await expect.poll(() => weakTexts(page.locator('.menu'))).toEqual([]);
	await page.keyboard.press('Escape');

	await page.getByRole('button', { name: 'New folder' }).click();
	await expect(screens.dialog).toHaveCSS('background-color', DARK.paper);
	await expect(screens.dialog).toHaveCSS('color', DARK.text);
	await expect(screens.dialog.getByLabel('Name')).toHaveCSS('background-color', DARK.paper);
	await expect.poll(() => weakTexts(screens.dialog)).toEqual([]);
	await screens.button('Cancel').click();

	const files = await transferOf(page, [upload('new.png', solid(4, 4))]);
	await screens.root.dispatchEvent('dragenter', { dataTransfer: files });
	await expect(page.locator('.drop')).toHaveCSS('color', PAPER);
	await expect(page.locator('.drop')).toHaveCSS('border-top-color', PAPER);
	expect(await colourOf(page.locator('.drop'), 'background-color')).toEqual([0, 0, 0, expect.closeTo(0.82, 1)]);
	await expect.poll(() => weakTexts(page.locator('.drop'))).toEqual([]);
	await screens.root.dispatchEvent('dragleave', { dataTransfer: files });

	await screens.choose('cat.png');
	await failToSave(page, screens);
	await expect(screens.notice).toHaveCSS('color', DARK.error);
	const [red, green, blue] = await colourOf(screens.notice, 'background-color');
	expect(Math.max(red, green, blue), 'The background of the error is dark too').toBeLessThan(70);
	await expect.poll(() => weakTexts(page.locator('.notice-place'))).toEqual([]);
});

test('shows the open list of a field in the colours of a dark theme', async ({ page, lib, disk, messages }) => {
	seed(disk);
	await openThemed(page, lib, disk, documentedDark());
	test.skip(!(await page.evaluate(() => CSS.supports('appearance', 'base-select'))), 'This browser shows the list of the system');
	const sort = page.getByLabel('Sort');
	await sort.click();
	const other = sort.getByRole('option', { name: 'Largest' });
	await expect(other).toBeVisible();
	await page.mouse.move(0, 0);

	await expect(sort.getByRole('option', { name: 'Newest' })).toHaveCSS('background-color', DARK.main);
	await expect(sort.getByRole('option', { name: 'Newest' })).toHaveCSS('color', DARK.onMain);
	await expect(other).toHaveCSS('color', DARK.text);
	const box = (await other.boundingBox()) as { x: number; y: number; width: number; height: number };
	const seen = await look(page, messages, { x: Math.round(box.x + box.width - 6), y: Math.round(box.y + box.height / 2), width: 2, height: 2 });
	expect(pixelAt(seen, 0, 0), 'The background of the list').toEqual([23, 25, 29]);
});

for (const isOld of [false, true]) {
	const browser = isOld ? 'without color-mix()' : 'with color-mix()';

	test(`can be read in the dark example, ${browser}`, async ({ page, lib, disk, messages }) => {
		messages.allow(/500|409/);
		seed(disk);
		if (isOld) {
			await withoutColorMix(page);
		}
		const screens = await openThemed(page, lib, disk, documentedDark());
		await screens.choose('cat.png');
		const readings = (await contrasts(screens.root)).map(({ what }) => what);
		expect(readings.filter((what) => what.startsWith('placeholder')), 'The search and the description').toHaveLength(2);
		await expect.poll(() => weakTexts(screens.root)).toEqual([]);

		await page.getByRole('button', { name: 'List' }).click();
		await dropFiles(page, [upload('run.exe', Buffer.from('MZ'), 'application/octet-stream')]);
		await expect(page.getByRole('alert')).toBeVisible();
		await failToSave(page, screens);
		await expect.poll(() => weakTexts(screens.root)).toEqual([]);

		await page.getByRole('button', { name: 'New folder' }).click();
		await screens.dialog.getByLabel('Name').fill('docs');
		await screens.button('Create').click();
		await expect(screens.dialog.getByRole('alert')).toBeVisible();
		await expect.poll(() => weakTexts(screens.dialog)).toEqual([]);
	});

	test(`can be read in the dark example by a user who may only view, ${browser}`, async ({ page, lib, disk }) => {
		seed(disk);
		if (isOld) {
			await withoutColorMix(page);
		}
		const screens = await openThemed(page, lib, disk, documentedDark(), { only: 'View' });
		await screens.choose('cat.png');

		const caption = screens.details.getByLabel('Caption');
		await expect(caption).toHaveAttribute('readonly', '');
		expect(Math.max(...(await colourOf(caption, 'background-color')).slice(0, 3)), 'The field is dark').toBeLessThan(70);
		await expect.poll(() => weakTexts(screens.root)).toEqual([]);
	});

	test(`shows placeholders in the quiet colour of a theme, ${browser}`, async ({ page, lib, disk }) => {
		if (isOld) {
			await withoutColorMix(page);
		}
		const screens = await openThemed(page, lib, disk, ':root { --blockberg-media-quiet: #800040; }');

		const [red, green, blue, alpha] = await colourOf(screens.search, 'color', '::placeholder');

		// As it is, or a little weaker: mixed with some of the white paper.
		expect(alpha).toBe(1);
		expect(red).toBeGreaterThanOrEqual(0x80 - 1);
		expect(red).toBeLessThan(0x80 + 25);
		expect(green).toBeLessThan(45);
		expect(blue).toBeGreaterThanOrEqual(0x40 - 1);
		expect(blue).toBeLessThan(0x40 + 35);
	});
}

test('looks the same in a browser without color-mix() when there is no theme', async ({ page, lib, disk }) => {
	seed(disk);
	const looks = async (): Promise<Record<string, Colour>> => {
		const screens = await openLibrary(page, lib);
		await screens.choose('cat.png');

		return {
			quiet: await colourOf(page.locator('.foot > span'), 'color'),
			line: await colourOf(page.locator('.foot'), 'border-top-color'),
			field: await colourOf(screens.search, 'border-top-color'),
			soft: await colourOf(screens.details.locator('.preview'), 'background-color'),
			placeholder: await colourOf(screens.search, 'color', '::placeholder'),
		};
	};
	const today = await looks();
	await withoutColorMix(page);

	expect(await looks()).toEqual(today);
});

test('gives a dialog an edge in a dark theme, and none without a theme', async ({ page, lib, disk, messages }) => {
	/** The colours just left of the dialog and a little further left. */
	const besideDialog = async (screens: Screens): Promise<{ edge: number[]; further: number[]; inside: number[] }> => {
		await page.getByRole('button', { name: 'New folder' }).click();
		const box = (await screens.dialog.boundingBox()) as { x: number; y: number; height: number };
		const left = Math.round(box.x);
		const seen = await look(page, messages, { x: left - 4, y: Math.round(box.y + box.height / 2), width: 8, height: 1 });

		return { edge: pixelAt(seen, 3, 0), further: pixelAt(seen, 1, 0), inside: pixelAt(seen, 6, 0) };
	};
	const distance = (one: number[], two: number[]): number => Math.max(...one.map((value, at) => Math.abs(value - (two[at] as number))));

	const light = await besideDialog(await openLibrary(page, lib));
	expect(light.inside).toEqual([255, 255, 255]);
	expect(distance(light.edge, light.further), 'Only the shadow is beside it').toBeLessThanOrEqual(3);

	test.skip(!(await page.evaluate(() => CSS.supports('color', 'light-dark(red, red)'))), 'This browser has no light-dark()');
	const dark = await besideDialog(await openThemed(page, lib, disk, documentedDark()));
	expect(dark.inside).toEqual([23, 25, 29]);
	expect(distance(dark.edge, dark.further), 'The edge can be told from the page').toBeGreaterThan(20);
	expect(distance(dark.edge, dark.inside), 'The edge can be told from the dialog').toBeGreaterThan(20);
});

test('keeps the picture editor dark in any theme', async ({ page, lib, disk }) => {
	seed(disk);
	/** Every colour in the editor, but not of the open list, which has the colours of the theme. */
	const colours = async (editor: Locator): Promise<string[]> => {
		await editor.getByRole('button', { name: 'Mirror' }).click();
		await page.mouse.move(0, 0);
		// The colours of a button change slowly.
		await expect(editor.getByRole('button', { name: 'Mirror' })).toHaveCSS('background-color', PAPER);
		await expect(editor.getByRole('button', { name: 'Save', exact: true })).toHaveCSS('background-color', PAPER);
		await page.waitForTimeout(250);

		return editor.evaluate((top) => [top, ...top.querySelectorAll('*:not(option)')].map((element) => {
			const { color, backgroundColor, borderTopColor, outlineColor, stroke, boxShadow } = getComputedStyle(element);

			return [element.tagName, element.className.toString(), color, backgroundColor, borderTopColor, outlineColor, stroke, boxShadow].join(' | ');
		}));
	};

	const plain = await openEditor(await openLibrary(page, lib));
	await expect(plain).toHaveCSS('background-color', INK);
	await expect(plain).toHaveCSS('color', PAPER);
	const expected = await colours(plain);
	expect(expected.length).toBeGreaterThan(20);
	await expect.poll(() => weakTexts(plain)).toEqual([]);

	const loud = await openEditor(await openThemed(page, lib, disk, LOUD));
	expect(await colours(loud)).toEqual(expected);
});

test('keeps the frame of the keyboard blue in the picture editor, and takes it from the theme elsewhere', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openThemed(page, lib, disk, LOUD);
	await screens.search.focus();
	await page.keyboard.press('Tab');
	expect(await colourOf(page.locator(':focus'), 'outline-color')).toEqual([255, 0, 0, 1]);

	const editor = await openEditor(screens);
	await editor.getByRole('group', { name: /^Crop/ }).focus();
	await page.keyboard.press('Tab');
	await expect(editor.getByRole('button', { name: 'Turn left' })).toBeFocused();

	expect(await colourOf(editor.locator(':focus'), 'outline-color')).toEqual([0x2f, 0x6b, 0xff, 1]);
});

for (const [where, viewport] of [['on a desktop', { width: 1280, height: 720 }], ['at 360 pixels', { width: 360, height: 640 }]] as const) {
	test(`can read the question of a floe in the dark example, ${where}`, async ({ page, lib, disk, messages }) => {
		messages.allow(/409/);
		await page.setViewportSize(viewport);
		seed(disk);
		const rule = { on: ['delete', 'edit'], ask: 'These pages use it:', lines: [['Home', '/pages/1'], ['A page without a link']], button: 'Go on' };
		const screens = await openThemed(page, lib, disk, documentedDark(), { floes: JSON.stringify([rule]) });
		/** The question, its lines and the buttons: all are there, on the screen, and strong enough. */
		const expectReadable = async (): Promise<void> => {
			await expect(screens.dialog.locator('.questions li')).toHaveText(['Home', 'A page without a link']);
			// It waits half a second, and what is switched off is not measured.
			await expect(screens.button('Go on')).toBeEnabled();
			await page.mouse.move(0, 0);
			const texts = (await contrasts(screens.dialog)).map(({ what }) => what).join('\n');
			for (const text of ['These pages use it:', 'Home', 'A page without a link', 'Cancel', 'Go on']) {
				expect(texts).toContain(`"${text}"`);
				await expect(screens.dialog.getByText(text, { exact: true })).toBeInViewport({ ratio: 1 });
			}
			await expect.poll(() => weakTexts(screens.dialog)).toEqual([]);
		};

		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();
		await screens.button('Delete').click();
		await expect(screens.dialog).toHaveCSS('background-color', DARK.paper);
		await expectReadable();
		await screens.button('Cancel').click();

		await screens.details.getByRole('button', { name: 'Edit picture' }).click();
		await page.getByRole('button', { name: 'Turn right' }).click();
		await screens.button('Save').click();
		await expect(screens.dialog).toHaveClass(/editor/);
		await expectReadable();
	});
}

test('has no round corner anywhere with a radius of 0px', async ({ page, lib, disk }) => {
	seed(disk);
	const screens = await openThemed(page, lib, disk, ':root { --blockberg-media-radius: 0px; }');
	const round = (): Promise<string[]> => page.locator('body').evaluate((body) => [...body.querySelectorAll('*')].flatMap((element) => {
		const { borderTopLeftRadius: first, borderBottomRightRadius: last } = getComputedStyle(element);

		return first === '0px' && last === '0px' ? [] : [`${element.tagName} ${element.className.toString()}: ${first} ${last}`];
	}));
	await screens.choose('cat.png');
	await page.getByRole('button', { name: 'Actions for docs' }).click();
	expect(await round()).toEqual([]);
	await page.keyboard.press('Escape');

	await page.getByRole('button', { name: 'New folder' }).click();
	expect(await round()).toEqual([]);
	await screens.button('Cancel').click();

	await openEditor(screens);
	expect(await round()).toEqual([]);
});

test('makes larger parts rounder than the radius of a theme', async ({ page, lib, disk }) => {
	const screens = await openThemed(page, lib, disk, ':root { --blockberg-media-radius: 12px; }');
	await page.getByRole('button', { name: 'New folder' }).click();

	await expect(screens.button('Create')).toHaveCSS('border-radius', '12px');
	await expect(screens.dialog).toHaveCSS('border-radius', '21px');
});

test('shows the question of the library with the corners, the font and the language of the application', async ({ page, lib, disk, messages }) => {
	messages.allow(/409/);
	disk.put('docs/data.sql', 'x').put('docs/run.exe', 'x');
	const css = ':root { --blockberg-media-radius: 3px; --blockberg-media-font: Georgia, serif; }';
	const screens = await openThemed(page, lib, disk, css, { fixed: 'vi', locale: 'en' });
	await screens.folderCard('docs').locator('.folder-more').click();
	await screens.folderCard('docs').getByRole('button', { name: 'Xoá', exact: true }).click();
	await screens.button('Xoá').click();

	const question = screens.dialog.locator('.questions');
	await expect(question).toHaveText('Thao tác này xoá cả 2 tệp thuộc loại không hiển thị ở đây.');
	await expect(question).toHaveCSS('border-radius', '3px');
	for (const part of [question.locator('p'), screens.button('Vẫn tiếp tục'), screens.button('Huỷ')]) {
		await expect(part).toHaveCSS('font-family', 'Georgia, serif');
	}
	expect(disk.list('docs')).toEqual(['data.sql', 'run.exe']);
});

test('takes the colour behind a dialog from the theme', async ({ page, lib, disk }) => {
	const css = ':root, ::backdrop { --blockberg-media-backdrop: rgb(20 30 60 / 60%); }';
	const screens = await openThemed(page, lib, disk, css);
	await page.getByRole('button', { name: 'New folder' }).click();

	expect(await colourOf(screens.dialog, 'background-color', '::backdrop')).toEqual([expect.closeTo(20, -1), expect.closeTo(30, -1), expect.closeTo(60, -1), expect.closeTo(0.6, 1)]);
});

test.describe('a font of the application', () => {
	const fontCss = (address: string): string => `@font-face { font-family: 'Wide Test'; src: url('${address}') format('truetype'); }
		:root { --blockberg-media-font: 'Wide Test', sans-serif; }`;
	const states = (page: Page): Promise<string[]> => page.evaluate(async () => {
		await Promise.allSettled([...document.fonts].map((font) => font.load()));

		return [...document.fonts].map(({ family, status }) => `${family.replace(/["']/g, '')} ${status}`);
	});

	test('is loaded from the same site and used, without a complaint of the policy', async ({ page, lib, disk }) => {
		const screens = await openThemed(page, lib, disk, fontCss(own(disk, lib, 'wide.ttf', makeFont('Wide Test'))));
		expect(await states(page)).toEqual(['Wide Test loaded']);

		const text = page.locator('.foot > span');
		await expect(text).toHaveText('Nothing chosen');
		// 14 letters of 14 pixels.
		await expect.poll(() => text.evaluate((element) => {
			const range = document.createRange();
			range.selectNodeContents(element);

			return Math.round(range.getBoundingClientRect().width);
		})).toBe(14 * 14 * LETTER_WIDTH);
		for (const part of [page.getByRole('button', { name: 'Upload' }), screens.search, page.getByLabel('Sort')]) {
			expect(await part.evaluate((element) => getComputedStyle(element).fontFamily)).toMatch(/^["']?Wide Test["']?, sans-serif$/);
		}
	});

	test('is not loaded from another site', async ({ page, lib, disk, messages }) => {
		messages.allow(/CSP violation: font-src|Content.Security.Policy|Refused to load the font|downloadable font/i);
		const asked: string[] = [];
		page.on('request', (request) => asked.push(request.url()));
		own(disk, lib, 'wide.ttf', makeFont('Wide Test'));

		// 127.0.0.1 and localhost are two sites for a browser, though they are the same server here.
		await openThemed(page, lib, disk, fontCss(`http://127.0.0.1:8000/uploads/${lib}/.look/wide.ttf`));

		expect(await states(page)).toEqual(['Wide Test error']);
		expect(asked.some((url) => url.includes('r=app'))).toBe(true);
	});
});
