/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { expect, expectNameAndCloseAfterScrolling, LONG_NAME, openLibrary, places, test, type Disk } from './support';
import { makePng, quarters, solid } from './png';

const WIDE = { width: 1280, height: 800 };
const NARROW = { width: 900, height: 800 };

const HINT = 'Choose one file to see its details';

/** Newest first: a.png, b.png, and so on. */
function seed(disk: Disk): void {
	disk.folderOf('docs').folderOf('photos');
	for (const [index, name] of ['a.png', 'b.png', 'c.png', 'd.png', 'e.png', 'f.png'].entries()) {
		disk.put(name, quarters(60, 40)).touch(name, 1_700_000_600 - index * 100);
	}
}

for (const [size, viewport] of Object.entries({ 'a wide': WIDE, 'a narrow': NARROW })) {
	test(`keeps every file and folder in its place while files are chosen, on ${size} screen`, async ({ page, lib, disk }) => {
		seed(disk);
		await page.setViewportSize(viewport);
		const screens = await openLibrary(page, lib);
		const clear = page.getByRole('button', { name: 'Clear', exact: true });
		const before = await places(page);
		expect(before).toHaveLength(8);

		// The first tile is added second: on a narrow screen the details lie over the tiles on the right.
		for (const add of ['key', 'tick box']) {
			await screens.choose('b.png');
			await expect(screens.details).toBeVisible();
			expect(await places(page), 'One file is chosen').toEqual(before);

			if (add === 'key') {
				await screens.tile('a.png').click({ modifiers: ['ControlOrMeta'] });
			} else {
				await screens.tile('a.png').locator('.tile-box').click();
			}
			await expect(screens.root).toContainText('2 chosen');
			await expect(screens.details).toHaveCount(0);
			expect(await places(page), `A second file is chosen with the ${add}`).toEqual(before);

			await clear.click();
			await expect(screens.root).toContainText('Nothing chosen');
			expect(await places(page), 'Clear was pressed').toEqual(before);
		}
	});
}

for (const [what, name] of Object.entries({ 'a short name': 'cat.png', 'a very long name': LONG_NAME })) {
	test(`keeps the name and the button to close on top of the scrolled details, with ${what}`, async ({ page, lib, disk }) => {
		disk.put(name, quarters(60, 40));
		await page.setViewportSize({ width: 1280, height: 500 });
		const screens = await openLibrary(page, lib);
		await screens.choose(name);

		await expectNameAndCloseAfterScrolling(screens);

		await screens.details.getByRole('button', { name: 'Close', exact: true }).click();
		await expect(screens.details).toHaveCount(0);
	});
}

test('says where the details will be, until one file is chosen', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize(WIDE);
	const screens = await openLibrary(page, lib);
	const hint = page.getByText(HINT);
	await expect(hint).toBeVisible();

	await screens.choose('a.png');
	await expect(screens.details).toBeVisible();
	await expect(hint).toHaveCount(0);

	await screens.tile('b.png').click({ modifiers: ['ControlOrMeta'] });
	await expect(screens.root).toContainText('2 chosen');
	await expect(screens.details).toHaveCount(0);
	await expect(hint).toBeVisible();
});

test('keeps no place for the details where they lie over the files', async ({ page, lib, disk }) => {
	seed(disk);
	await page.setViewportSize(NARROW);
	const screens = await openLibrary(page, lib);
	const hint = page.getByText(HINT);
	await expect(hint).toBeHidden();

	await screens.choose('b.png');
	await screens.tile('a.png').click({ modifiers: ['ControlOrMeta'] });

	await expect(screens.root).toContainText('2 chosen');
	await expect(hint).toBeHidden();
});

test('sorts with the keyboard in the list that has our own style', async ({ page, lib, disk }) => {
	disk
		.put('b-small.png', solid(4, 4))
		.put('a-middle.png', makePng(40, 40, (x) => [x * 5, 0, 0]))
		.put('c-large.png', makePng(120, 120, (x, y) => [(x * 7) % 256, (y * 13) % 256, (x * y) % 256]));
	disk.touch('b-small.png', 1_700_000_300).touch('a-middle.png', 1_700_000_200).touch('c-large.png', 1_700_000_100);
	const screens = await openLibrary(page, lib);
	test.skip(!(await page.evaluate(() => CSS.supports('appearance', 'base-select'))), 'This browser shows the list of the system');
	const sort = page.getByLabel('Sort');
	const isOpen = (): Promise<boolean> => sort.evaluate((select) => select.matches(':open'));
	await expect(sort).toHaveCSS('appearance', 'base-select');
	expect(await screens.names()).toEqual(['b-small.png', 'a-middle.png', 'c-large.png']);

	await sort.focus();
	await page.keyboard.press('Space');
	await expect.poll(isOpen).toBe(true);
	await expect(sort.getByRole('option', { name: 'Newest' })).toBeFocused();
	await page.keyboard.press('ArrowDown');
	await page.keyboard.press('Enter');

	await expect.poll(isOpen).toBe(false);
	await expect(sort).toHaveValue('name');
	await expect.poll(() => screens.names()).toEqual(['a-middle.png', 'b-small.png', 'c-large.png']);
	await expect(sort).toBeFocused();
});
