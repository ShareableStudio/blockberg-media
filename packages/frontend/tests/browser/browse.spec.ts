/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { expect, openLibrary, test } from './support';
import { makePng, quarters, solid } from './png';

const PDF = '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n';

test('shows the files and the folders of the top folder with their facts', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40)).put('docs/readme.pdf', PDF).folderOf('empty');

	const screens = await openLibrary(page, lib);

	expect(await screens.names()).toEqual(['cat.png']);
	await expect(screens.tile('cat.png')).toContainText('60 × 40');
	await expect(screens.folderCard('docs')).toBeVisible();
	await expect(screens.folderCard('empty')).toBeVisible();
	await expect(screens.root).toContainText('Nothing chosen');
	await expect(screens.tile('cat.png').locator('img')).toBeVisible();
	await expect(page.locator('h1')).toHaveText('Blockberg Media');
});

test('opens a folder, goes back through the crumbs, and shows how deep it is', async ({ page, lib, disk }) => {
	disk.put('a/b/c/deep.png', solid(8, 8)).put('a/b/mid.png', solid(8, 8)).put('top.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.open('a');
	await screens.open('b');
	await screens.open('c');

	expect(await screens.names()).toEqual(['deep.png']);
	await expect(screens.crumbs).toContainText('Library/a/b/c');
	await screens.crumbs.getByRole('button', { name: 'b', exact: true }).click();
	await expect(screens.crumbs.locator('strong')).toHaveText('b');
	await expect.poll(() => screens.names()).toEqual(['mid.png']);
	await screens.crumbs.getByRole('button', { name: 'Library' }).click();
	await expect.poll(() => screens.names()).toEqual(['top.png']);
});

test('shows the folders as a tree that opens and leads to the folder that is shown', async ({ page, lib, disk }) => {
	disk.put('a/b/in-b.png', solid(8, 8)).put('a/in-a.png', solid(8, 8)).put('z/in-z.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	const tree = screens.tree;

	await expect(tree.getByRole('button', { name: 'a', exact: true })).toBeVisible();
	await expect(tree.getByRole('button', { name: 'b', exact: true })).toHaveCount(0);
	await tree.getByRole('button', { name: 'Open folder a' }).click();
	await tree.getByRole('button', { name: 'b', exact: true }).click();

	await expect(screens.crumbs).toContainText('Library/a/b');
	await expect.poll(() => screens.names()).toEqual(['in-b.png']);
	await expect(tree.getByRole('button', { name: 'b', exact: true })).toHaveAttribute('aria-current', 'true');
	await expect(tree.getByRole('button', { name: 'a', exact: true })).not.toHaveAttribute('aria-current', 'true');
	await tree.getByRole('button', { name: 'Library' }).click();
	await expect.poll(() => screens.names()).toEqual([]);
});

test('opens the tree down to a folder that is opened from the grid', async ({ page, lib, disk }) => {
	disk.put('a/b/in-b.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.open('a');
	await screens.open('b');

	await expect(screens.tree.getByRole('button', { name: 'b', exact: true })).toHaveAttribute('aria-current', 'true');
});

test('starts in the folder named in the address', async ({ page, lib, disk }) => {
	disk.put('a/b/in-b.png', solid(8, 8));

	const screens = await openLibrary(page, lib, { folder: 'a/b' });

	expect(await screens.names()).toEqual(['in-b.png']);
	await expect(screens.crumbs).toContainText('Library/a/b');
});

test('falls back to the top folder when the folder in the address is gone', async ({ page, lib, disk, messages }) => {
	disk.put('top.png', solid(8, 8));
	messages.allow(/404/);

	const screens = await openLibrary(page, lib, { folder: 'nowhere/at-all' });

	expect(await screens.names()).toEqual(['top.png']);
	await expect(screens.crumbs.locator('strong')).toHaveText('Library');
});

test('finds files by a part of the name and says when there are none', async ({ page, lib, disk }) => {
	disk.put('cat-one.png', solid(8, 8)).put('cat-two.png', solid(8, 8)).put('dog.png', solid(8, 8));
	disk.touch('cat-one.png', 1_700_000_300).touch('cat-two.png', 1_700_000_200).touch('dog.png', 1_700_000_100);
	const screens = await openLibrary(page, lib);

	await screens.search.fill('cat');
	await expect.poll(() => screens.names()).toEqual(['cat-one.png', 'cat-two.png']);
	await screens.search.fill('cat-t');
	await expect.poll(() => screens.names()).toEqual(['cat-two.png']);
	await screens.search.fill('zebra');
	await expect(screens.main).toContainText('Nothing found');
	expect(await screens.names()).toEqual([]);
	await screens.search.fill('');
	await expect.poll(() => screens.names()).toHaveLength(3);
});

test('names the folder in the search box and forgets the search in another folder', async ({ page, lib, disk }) => {
	disk.put('sub/a.png', solid(8, 8)).put('sub/b.png', solid(8, 8)).put('top.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await expect(screens.search).toHaveAttribute('placeholder', 'Search in Library');
	await screens.open('sub');
	await expect(screens.search).toHaveAttribute('placeholder', 'Search in sub');

	await screens.search.fill('a.png');
	await expect.poll(() => screens.names()).toEqual(['a.png']);
	await screens.crumbs.getByRole('button', { name: 'Library' }).click();

	await expect(screens.search).toHaveValue('');
	await expect.poll(() => screens.names()).toEqual(['top.png']);
});

test('sorts by name, newest and largest, and remembers the sort', async ({ page, lib, disk }) => {
	disk
		.put('b-middle.png', makePng(40, 40, (x) => [x * 5, 0, 0]))
		.put('a-small.png', solid(4, 4))
		.put('c-large.png', makePng(120, 120, (x, y) => [(x * 7) % 256, (y * 13) % 256, (x * y) % 256]));
	disk.touch('a-small.png', 1_700_000_300).touch('b-middle.png', 1_700_000_200).touch('c-large.png', 1_700_000_100);
	const screens = await openLibrary(page, lib);
	const sort = page.getByLabel('Sort');

	expect(await screens.names()).toEqual(['a-small.png', 'b-middle.png', 'c-large.png']);
	await sort.selectOption('largest');
	await expect.poll(() => screens.names()).toEqual(['c-large.png', 'b-middle.png', 'a-small.png']);
	await sort.selectOption('name');
	await expect.poll(() => screens.names()).toEqual(['a-small.png', 'b-middle.png', 'c-large.png']);
	await sort.selectOption('largest');
	await expect.poll(() => screens.names()).toEqual(['c-large.png', 'b-middle.png', 'a-small.png']);

	await page.reload();
	await screens.ready();
	await expect(sort).toHaveValue('largest');
	expect(await screens.names()).toEqual(['c-large.png', 'b-middle.png', 'a-small.png']);
});

test('filters by the kind of file', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8)).put('guide.pdf', PDF);
	const screens = await openLibrary(page, lib);
	const type = page.getByLabel('Type');

	expect(await screens.names()).toEqual(expect.arrayContaining(['cat.png', 'guide.pdf']));
	await type.selectOption('image');
	await expect.poll(() => screens.names()).toEqual(['cat.png']);
	await type.selectOption('document');
	await expect.poll(() => screens.names()).toEqual(['guide.pdf']);
	await type.selectOption('video');
	await expect(screens.main).toContainText('Nothing found');
	await type.selectOption('');
	await expect.poll(() => screens.names()).toHaveLength(2);
});

test('shows a list instead of a grid and remembers it', async ({ page, lib, disk }) => {
	disk.put('cat.png', solid(8, 8));
	const screens = await openLibrary(page, lib);
	await expect(screens.main).not.toHaveClass(/is-list/);
	await expect(page.getByRole('button', { name: 'Grid' })).toHaveAttribute('aria-pressed', 'true');

	await page.getByRole('button', { name: 'List' }).click();
	await expect(screens.main).toHaveClass(/is-list/);
	await expect(page.getByRole('button', { name: 'List' })).toHaveAttribute('aria-pressed', 'true');

	await page.reload();
	await screens.ready();
	await expect(screens.main).toHaveClass(/is-list/);
	await page.getByRole('button', { name: 'Grid' }).click();
	await page.reload();
	await screens.ready();
	await expect(screens.main).not.toHaveClass(/is-list/);
});

test('says an empty folder is empty and where to drop files', async ({ page, lib }) => {
	const screens = await openLibrary(page, lib);

	await expect(screens.main).toContainText('This folder is empty');
	await expect(screens.main).toContainText('Drop files here, or choose Upload');
});

test('shows 60 files, then more, with none twice', async ({ page, lib, disk }) => {
	const picture = solid(4, 4);
	for (let n = 1; n <= 65; n++) {
		disk.put(`pic-${String(n).padStart(2, '0')}.png`, picture);
	}
	const screens = await openLibrary(page, lib);
	await page.getByLabel('Sort').selectOption('name');
	await expect.poll(() => screens.tiles.count()).toBe(60);

	await page.getByRole('button', { name: 'Show more' }).click();

	await expect.poll(() => screens.tiles.count()).toBe(65);
	const names = await screens.names();
	expect(new Set(names).size).toBe(65);
	expect(names[0]).toBe('pic-01.png');
	expect(names[64]).toBe('pic-65.png');
	await expect(page.getByRole('button', { name: 'Show more' })).toHaveCount(0);
});

test('opens folders and files with accents and spaces in their names', async ({ page, lib, disk }) => {
	disk.put('Tiếng Việt/ảnh đẹp.png', solid(8, 8));
	const screens = await openLibrary(page, lib);

	await screens.open('Tiếng Việt');

	expect(await screens.names()).toEqual(['ảnh đẹp.png']);
	await screens.choose('ảnh đẹp.png');
	await expect(screens.details.getByRole('heading')).toHaveText('ảnh đẹp.png');
});
