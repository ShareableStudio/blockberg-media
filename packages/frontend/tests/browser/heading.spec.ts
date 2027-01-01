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
import { quarters, solid } from './png';
import { expect, openLibrary, test, type Screens } from './support';

/** What the page can be scrolled sideways, and what sticks out of the row at the top. */
async function sideways(page: Page): Promise<{ page: number; head: number }> {
	return page.evaluate(() => {
		const head = document.querySelector('.head') as HTMLElement;

		return { page: document.documentElement.scrollWidth - window.innerWidth, head: head.scrollWidth - head.clientWidth };
	});
}

/** The parts of the row at the top that can be seen, from left to right and line after line, must not lie over each other. */
async function headParts(page: Page): Promise<{ name: string; left: number; right: number; top: number; bottom: number }[]> {
	return page.locator('.head > *').evaluateAll((parts) => parts.filter((part) => part.checkVisibility()).map((part) => {
		const { left, right, top, bottom } = part.getBoundingClientRect();

		return { name: part.getAttribute('aria-label') ?? part.tagName, left, right, top, bottom };
	}));
}

async function expectHeadInOrder(page: Page, width: number): Promise<void> {
	expect(await sideways(page)).toEqual({ page: 0, head: 0 });
	const parts = await headParts(page);
	expect(parts.length).toBeGreaterThan(3);
	for (const [index, part] of parts.entries()) {
		expect(part.left, part.name).toBeGreaterThanOrEqual(0);
		expect(part.right, part.name).toBeLessThanOrEqual(width);
		for (const other of parts.slice(index + 1)) {
			const isApart = part.right <= other.left + 0.5 || other.right <= part.left + 0.5 || part.bottom <= other.top + 0.5 || other.bottom <= part.top + 0.5;
			expect(isApart, `${part.name} and ${other.name}`).toBe(true);
		}
	}
}

/** The title and the buttons are in one row, and the search is below them. */
async function expectOneRowAboveSearch(head: Locator, count: number): Promise<void> {
	const { middles, bottom, search } = await head.evaluate((element) => {
		const boxes = [...element.children].filter((part) => part.checkVisibility() && !part.matches('.search')).map((part) => part.getBoundingClientRect());

		return {
			middles: boxes.map((box) => (box.top + box.bottom) / 2),
			bottom: Math.max(...boxes.map((box) => box.bottom)),
			search: (element.querySelector('.search') as HTMLElement).getBoundingClientRect().top,
		};
	});
	expect(middles).toHaveLength(count);
	expect(Math.max(...middles) - Math.min(...middles)).toBeLessThanOrEqual(1);
	expect(search).toBeGreaterThanOrEqual(bottom);
}

const heading = (page: Page): Locator => page.getByRole('heading', { level: 1 });

async function isOnScreen(element: Locator): Promise<boolean> {
	const box = await element.boundingBox();

	return box !== null && box.x + box.width > 0;
}

test.describe('the title', () => {
	test('is our name in both languages without an option', async ({ page, lib }) => {
		await openLibrary(page, lib);
		await expect(heading(page)).toHaveText('Blockberg Media');
		await expect(page).toHaveTitle('Blockberg Media');

		await page.getByRole('button', { name: 'Tiếng Việt' }).click();

		await expect(heading(page)).toHaveText('Blockberg Media');
		await expect(page).toHaveTitle('Blockberg Media');
	});

	test('is the text of the application, and stays after switching the language', async ({ page, lib }) => {
		await openLibrary(page, lib, { title: 'Our <b>pictures</b> & "more"' });
		await expect(heading(page)).toHaveText('Our <b>pictures</b> & "more"');
		await expect(page.locator('h1 b')).toHaveCount(0);
		await expect(page).toHaveTitle('Our <b>pictures</b> & "more"');

		await page.getByRole('button', { name: 'Tiếng Việt' }).click();

		await expect(page.locator('html')).toHaveAttribute('lang', 'vi');
		await expect(page).toHaveTitle('Our <b>pictures</b> & "more"');
	});

	test('that is empty leaves a name for screen readers and for the page, in the language of the user', async ({ page, lib }) => {
		await openLibrary(page, lib, { title: '' });
		await expect(heading(page)).toHaveText('Library');
		expect(await isOnScreen(heading(page).locator('span'))).toBe(false);
		await expect(page).toHaveTitle('Library');

		await page.getByRole('button', { name: 'Tiếng Việt' }).click();

		await expect(heading(page)).toHaveText('Thư viện');
		expect(await isOnScreen(heading(page).locator('span'))).toBe(false);
		await expect(page).toHaveTitle('Thư viện');
	});

	test('that is empty leaves no gap before the search', async ({ page, lib }) => {
		const screens = await openLibrary(page, lib, { title: '' });

		// The padding of the row alone.
		expect((await screens.search.boundingBox())?.x).toBeCloseTo(16, 0);
	});
});

test.describe('the logo', () => {
	test('is shown before the title, in its own proportions, and is no news for screen readers', async ({ page, lib, disk }) => {
		await openLibrary(page, lib, { logo: own(disk, lib, 'logo.png', quarters(800, 100)), title: 'Our pictures' });
		const logo = heading(page).locator('img');
		await expect.poll(() => logo.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBe(800);

		expect(await logo.boundingBox()).toMatchObject({ width: 160, height: 20 });
		expect((await logo.boundingBox())?.x).toBeLessThan((await heading(page).locator('span').boundingBox())?.x ?? 0);
		await expect(logo).toHaveAttribute('alt', '');
		await expect(heading(page)).toHaveAccessibleName('Our pictures');
	});

	test('that is tall is no higher than the buttons', async ({ page, lib, disk }) => {
		await openLibrary(page, lib, { logo: own(disk, lib, 'logo.png', quarters(100, 400)) });
		const logo = heading(page).locator('img');

		await expect.poll(async () => (await logo.boundingBox())?.height).toBe(32);
		expect((await logo.boundingBox())?.width).toBe(8);
	});

	test('stands alone with an empty title, which screen readers still get', async ({ page, lib, disk }) => {
		await openLibrary(page, lib, { logo: own(disk, lib, 'logo.png', solid(64, 32)), title: '' });

		await expect(heading(page).locator('img')).toBeVisible();
		expect(await isOnScreen(heading(page).locator('span'))).toBe(false);
		await expect(heading(page)).toHaveAccessibleName('Library');
	});

	test('alone keeps our name beside it', async ({ page, lib, disk }) => {
		await openLibrary(page, lib, { logo: own(disk, lib, 'logo.png', solid(64, 32)) });

		await expect(heading(page).locator('span')).toHaveText('Blockberg Media');
		expect(await isOnScreen(heading(page).locator('span'))).toBe(true);
	});
});

const LONG = {
	'words': 'The pictures, videos and documents of every department of our company, since the beginning '.repeat(3).trim(),
	'one word': 'Pictures'.repeat(40),
};
for (const width of [1200, 360]) {
	for (const [kind, title] of Object.entries(LONG)) {
		for (const hasLogo of [true, false]) {
			test(`fits a long title of ${kind} ${hasLogo ? 'and a wide logo' : 'without a logo'} at ${width} pixels`, async ({ page, lib, disk }) => {
				await page.setViewportSize({ width, height: 760 });
				const logo = own(disk, lib, 'logo.png', quarters(1600, 100));

				await openLibrary(page, lib, { title, url: '1', ...(hasLogo ? { logo } : {}) });

				if (hasLogo) {
					await expect.poll(() => page.locator('h1 img').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBe(1600);
					expect(await isOnScreen(page.locator('h1 span')), 'A phone has room for the logo only').toBe(width > 760);
				}
				await expectHeadInOrder(page, width);
				if (width < 560) {
					await expectOneRowAboveSearch(page.locator('.head'), 5);
				}
				await expect(heading(page)).toHaveAccessibleName(title);
			});
		}
	}

	test(`keeps the row at the top in order without a heading at ${width} pixels`, async ({ page, lib }) => {
		await page.setViewportSize({ width, height: 760 });
		await openLibrary(page, lib, { title: '', url: '1' });

		await expectHeadInOrder(page, width);
		if (width < 560) {
			await expectOneRowAboveSearch(page.locator('.head'), 5);
		}
	});
}

test.describe('a phone held upright', () => {
	for (const width of [390, 375, 360, 320]) {
		for (const [language, upload] of Object.entries({ en: 'Upload', vi: 'Tải lên' })) {
			for (const hasUrl of [false, true]) {
				test(`has the title and every button in one row at ${width} pixels, ${language}${hasUrl ? ', with the button for a web address' : ''}`, async ({ page, lib }) => {
					await page.setViewportSize({ width, height: 760 });
					await openLibrary(page, lib, { fixed: language, ...(hasUrl ? { url: '1' } : {}) });

					await expectHeadInOrder(page, width);
					await expectOneRowAboveSearch(page.locator('.head'), hasUrl ? 5 : 4);
					const room = await page.getByRole('button', { name: upload, exact: true }).evaluate((button) => {
						const range = document.createRange();
						range.selectNodeContents(button);
						const { paddingLeft, paddingRight } = getComputedStyle(button);

						return button.clientWidth - parseFloat(paddingLeft) - parseFloat(paddingRight) - range.getBoundingClientRect().width;
					});
					expect(room, 'The button has room for its text').toBeGreaterThanOrEqual(-1);
					if (width >= 360 && !hasUrl) {
						// Wider letters may cut the title, so the font is not left to the system.
						await page.locator('html').evaluate((html) => html.style.setProperty('--blockberg-media-font', '"Liberation Sans", Arial'));
						await expect(heading(page)).toHaveCSS('font-family', /^"?Liberation Sans/);
						expect(await heading(page).evaluate((element) => element.scrollWidth > element.clientWidth), 'The title has room').toBe(false);
					}
				});
			}
		}
	}

	for (const [language, upload] of Object.entries({ en: 'Upload', vi: 'Tải lên' })) {
		for (const isWide of [false, true]) {
			test(`has the button to close the picker in the same row at 320 pixels, ${language}${isWide ? ', with wide letters' : ''}`, async ({ page, lib }) => {
				await page.setViewportSize({ width: 320, height: 760 });
				const options = { url: `/media.php?lib=${lib}&url=1`, locale: language };
				await page.goto(`/page.html?lib=${lib}&options=${encodeURIComponent(JSON.stringify(options))}`);
				await page.waitForFunction(() => 'BlockbergMedia' in window);
				await page.locator('#open').click();

				const frame = page.frameLocator('dialog iframe');
				const button = frame.getByRole('button', { name: upload, exact: true });
				await expect(button).toBeVisible();
				if (isWide) {
					await button.evaluate((element) => {
						element.style.letterSpacing = '2px';
					});
				}
				await expectOneRowAboveSearch(frame.locator('.head'), 6);
			});
		}
	}
});

test.describe('a language fixed by the application', () => {
	const switches = (page: Page): Locator => page.getByRole('button', { name: /^(English|Tiếng Việt)$/ });
	const expectVietnamese = async (page: Page, screens: Screens): Promise<void> => {
		await expect(page.locator('html')).toHaveAttribute('lang', 'vi');
		await expect(page.getByRole('button', { name: 'Tải lên' })).toBeVisible();
		await expect(screens.search).toHaveAttribute('placeholder', 'Tìm trong Thư viện');
		await expect(switches(page)).toHaveCount(0);
	};

	test('has no button to change it', async ({ page, lib }) => {
		await expectVietnamese(page, await openLibrary(page, lib, { fixed: 'vi' }));
	});

	test('wins over the address', async ({ page, lib }) => {
		await expectVietnamese(page, await openLibrary(page, lib, { fixed: 'vi', locale: 'en' }));
	});

	test('wins over the choice that was remembered, and leaves it as it is', async ({ page, lib }) => {
		await openLibrary(page, lib, { locale: 'vi' });
		await page.getByRole('button', { name: 'English' }).click();
		await expect(page.locator('html')).toHaveAttribute('lang', 'en');

		await expectVietnamese(page, await openLibrary(page, lib, { fixed: 'vi' }));

		await openLibrary(page, lib);
		await expect(page.getByRole('button', { name: 'Upload' })).toBeVisible();
	});

	test('names an empty title in that language', async ({ page, lib }) => {
		await openLibrary(page, lib, { fixed: 'vi', title: '' });

		await expect(page).toHaveTitle('Thư viện');
		await expect(heading(page)).toHaveText('Thư viện');
	});

	test('is another thing than a language in the address, which has the button', async ({ page, lib }) => {
		await openLibrary(page, lib, { locale: 'vi' });

		await expect(page.getByRole('button', { name: 'Tải lên' })).toBeVisible();
		await expect(switches(page)).toHaveText('English');
	});

	test('wins over the option of the picker', async ({ page, lib }) => {
		const options = { url: `/media.php?lib=${lib}&fixed=vi`, locale: 'en' };
		await page.goto(`/page.html?lib=${lib}&options=${encodeURIComponent(JSON.stringify(options))}`);
		await page.waitForFunction(() => 'BlockbergMedia' in window);
		await page.locator('#open').click();

		const frame = page.frameLocator('dialog iframe');
		await expect(frame.getByRole('button', { name: 'Chèn', exact: true })).toBeVisible();
		await expect(frame.locator('html')).toHaveAttribute('lang', 'vi');
	});
});

test.describe('the button for the language', () => {
	const buttons = (page: Page): Locator => page.locator('button', { hasText: /^\s*(English|Tiếng Việt)\s*$/ });
	/** How many can be seen, with the menu of the folders open where there is one. */
	const countVisible = async (page: Page, width: number): Promise<number> => {
		if (width <= 760) {
			await page.getByRole('button', { name: /^(Show folders|Mở danh sách thư mục)$/ }).click();
			await expect(page.locator('.side')).toHaveClass(/is-open/);
			await expect(page.locator('.side')).toBeVisible();
		}

		return buttons(page).filter({ visible: true }).count();
	};

	for (const width of [390, 560, 760, 761, 1000, 1280]) {
		test(`is there once at ${width} pixels, ${width <= 760 ? 'in the menu of the folders' : 'in the head'}`, async ({ page, lib }) => {
			await page.setViewportSize({ width, height: 700 });
			await openLibrary(page, lib);

			expect(await countVisible(page, width)).toBe(1);

			await expect(page.locator(width <= 760 ? '.side' : '.head').getByRole('button', { name: 'Tiếng Việt' })).toBeVisible();
		});
	}

	for (const width of [390, 1280]) {
		test(`is not there with a language of the application at ${width} pixels`, async ({ page, lib }) => {
			await page.setViewportSize({ width, height: 700 });
			await openLibrary(page, lib, { fixed: 'vi' });

			expect(await countVisible(page, width)).toBe(0);
		});
	}
});
