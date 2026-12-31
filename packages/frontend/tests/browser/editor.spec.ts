/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Locator, Page } from '@playwright/test';
import { expect, openLibrary, test, type Disk, type Screens } from './support';
import { findDot, near, pixelAt, quarters, readPng, solid, transformed, type Picture } from './png';

// WebKit adds a style sheet to the page to take a screenshot, which the policy of the screens refuses: only that is allowed.
test.beforeEach(({ messages, browserName }) => {
	if (browserName === 'webkit') {
		messages.allow(/Refused to apply a stylesheet/, /CSP violation: style-src-elem inline/);
	}
});

const WIDTH = 120;
const HEIGHT = 80;

interface Rect {
	x: number;
	y: number;
	width: number;
	height: number;
}

async function rect(locator: Locator): Promise<Rect> {
	const box = await locator.boundingBox();
	if (box === null) {
		throw new Error('Nothing to measure.');
	}

	return box;
}

async function openEditor(page: Page, lib: string, disk: Disk, name = 'pic.png', picture = quarters(WIDTH, HEIGHT), changed?: number): Promise<Screens> {
	disk.put(name, picture);
	if (changed !== undefined) {
		disk.touch(name, changed);
	}
	const screens = await openLibrary(page, lib);
	await screens.choose(name);
	await screens.details.getByRole('button', { name: 'Edit picture' }).click();
	await expect(screens.dialog).toHaveClass(/editor/);
	// The room is measured after the dialog is shown: wait for a frame of a sensible size.
	await expect.poll(async () => (await rect(page.locator('.editor-frame'))).width).toBeGreaterThan(200);

	return screens;
}

const corner = (page: Page, name: string): Locator => page.locator(`.crop i[data-corner="${name}"]`);

async function dragFrom(page: Page, handle: Locator, dx: number, dy: number): Promise<void> {
	const spot = await rect(handle);
	const startX = spot.x + spot.width / 2;
	const startY = spot.y + spot.height / 2;
	// A pointer outside the window sends nothing in every browser: go as far as the window lets it.
	const view = page.viewportSize() as { width: number; height: number };
	dx = Math.max(1 - startX, Math.min(view.width - 2 - startX, dx));
	dy = Math.max(1 - startY, Math.min(view.height - 2 - startY, dy));
	await page.mouse.move(startX, startY);
	await page.mouse.down();
	await page.mouse.move(startX + dx / 2, startY + dy / 2, { steps: 4 });
	await page.mouse.move(startX + dx, startY + dy, { steps: 4 });
	await page.mouse.up();
}

/** The crop box and the frame as they are on the screen, and the box in pixels of the turned picture. */
async function view(page: Page, size: { width: number; height: number }): Promise<{ frame: Rect; box: Rect; scale: number; pixels: Rect }> {
	const frame = await rect(page.locator('.editor-frame'));
	const box = await rect(page.locator('.crop'));
	const scale = frame.width / size.width;

	return {
		frame,
		box,
		scale,
		pixels: { x: (box.x - frame.x) / scale, y: (box.y - frame.y) / scale, width: box.width / scale, height: box.height / scale },
	};
}

/** What the screen shows of the picture, without the box over it. */
async function shown(page: Page): Promise<Picture> {
	await page.locator('.crop').evaluate((element) => ((element as HTMLElement).style.visibility = 'hidden'));
	// No style sheet may be added to the page for the picture: its policy forbids it.
	const picture = readPng(await page.locator('.editor-frame').screenshot({ animations: 'allow', caret: 'initial' }));
	await page.locator('.crop').evaluate((element) => ((element as HTMLElement).style.visibility = ''));

	return picture;
}

/** The points of a picture that are far from the lines between its colours and from the dot. */
function samples(width: number, height: number): [number, number][] {
	const points: [number, number][] = [];
	for (const u of [0.15, 0.3, 0.7, 0.85]) {
		for (const v of [0.15, 0.3, 0.7, 0.85]) {
			points.push([Math.floor(u * width), Math.floor(v * height)]);
		}
	}

	return points;
}

/** The screen must show the picture as it will be saved: the same colours in the same places. */
async function expectScreenShows(page: Page, expected: Picture): Promise<void> {
	const picture = await shown(page);
	let compared = 0;
	for (const [x, y] of samples(expected.width, expected.height)) {
		const seen = pixelAt(picture, Math.min(picture.width - 1, Math.floor((x / expected.width) * picture.width)), Math.min(picture.height - 1, Math.floor((y / expected.height) * picture.height)));
		expect(near(seen, pixelAt(expected, x, y)), `screen at ${x},${y}: ${seen} instead of ${pixelAt(expected, x, y)}`).toBe(true);
		compared++;
	}
	expect(compared).toBeGreaterThan(8);
	const dot = findDot(expected);
	if (dot !== null) {
		const seen = pixelAt(picture, Math.floor(((dot.x + 0.5) / expected.width) * picture.width), Math.floor(((dot.y + 0.5) / expected.height) * picture.height));
		expect(seen.every((value) => value < 120), `the dot is on the screen at ${dot.x},${dot.y}`).toBe(true);
	}
}

/** The saved file must be the part of the turned picture that the box showed. */
function expectFileHolds(file: Buffer, expected: Picture, pixels: Rect): Picture {
	const saved = readPng(file);
	expect(Math.abs(saved.width - pixels.width), `width ${saved.width} for a box of ${pixels.width}`).toBeLessThanOrEqual(1.01);
	expect(Math.abs(saved.height - pixels.height), `height ${saved.height} for a box of ${pixels.height}`).toBeLessThanOrEqual(1.01);
	const x0 = Math.round(pixels.x);
	const y0 = Math.round(pixels.y);
	let compared = 0;
	for (const [x, y] of samples(saved.width, saved.height)) {
		const [tx, ty] = [x0 + x, y0 + y];
		// Near the lines between the colours a box that is off by a pixel may see the other colour.
		if (Math.abs(tx - expected.width / 2) < 4 || Math.abs(ty - expected.height / 2) < 4) {
			continue;
		}
		expect(near(pixelAt(saved, x, y), pixelAt(expected, tx, ty)), `file at ${x},${y} is ${pixelAt(saved, x, y)}, the picture has ${pixelAt(expected, tx, ty)} at ${tx},${ty}`).toBe(true);
		compared++;
	}
	expect(compared).toBeGreaterThanOrEqual(2);
	const dot = findDot(expected);
	if (dot !== null && dot.x - x0 >= 2 && dot.y - y0 >= 2 && dot.x - x0 < saved.width - 2 && dot.y - y0 < saved.height - 2) {
		const around = [-1, 0, 1].flatMap((dy) => [-1, 0, 1].map((dx) => pixelAt(saved, dot.x - x0 + dx, dot.y - y0 + dy)));
		expect(around.some((colour) => colour.every((value) => value < 90)), `the dot of the picture is in the file at ${dot.x - x0},${dot.y - y0}`).toBe(true);
	}

	return saved;
}

test('starts with the whole picture in the box, and nothing to save', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);

	const { box, frame } = await view(page, { width: WIDTH, height: HEIGHT });

	expect(Math.abs(box.width - frame.width)).toBeLessThan(1);
	expect(Math.abs(box.height - frame.height)).toBeLessThan(1);
	await expect(page.locator('output')).toHaveText(`${WIDTH} × ${HEIGHT}`);
	await expect(screens.button('Save')).toBeDisabled();
	await expect(screens.button('Save as a copy')).toBeDisabled();
	await expectScreenShows(page, readPng(quarters(WIDTH, HEIGHT)));
});

test('shows the frame in the shape of the picture, filling the room', async ({ page, lib, disk }) => {
	await openEditor(page, lib, disk);

	const { frame } = await view(page, { width: WIDTH, height: HEIGHT });

	expect(frame.width / frame.height).toBeCloseTo(WIDTH / HEIGHT, 1);
	const room = await rect(page.locator('.editor-room'));
	expect(frame.width <= room.width + 1 && frame.height <= room.height + 1).toBe(true);
	expect(Math.abs(frame.width - room.width) < 2 || Math.abs(frame.height - room.height) < 2).toBe(true);
});

test('cancels without changing the file', async ({ page, lib, disk }) => {
	const picture = quarters(WIDTH, HEIGHT);
	const screens = await openEditor(page, lib, disk, 'pic.png', picture);
	await page.getByRole('button', { name: 'Turn right' }).click();

	await screens.button('Cancel').click();

	await expect(screens.dialog).toHaveCount(0);
	expect(disk.read('pic.png').equals(picture)).toBe(true);
});

test('closes with Escape without changing the file', async ({ page, lib, disk }) => {
	const picture = quarters(WIDTH, HEIGHT);
	const screens = await openEditor(page, lib, disk, 'pic.png', picture);
	await page.getByRole('button', { name: 'Mirror' }).click();

	await page.keyboard.press('Escape');

	await expect(screens.dialog).toHaveCount(0);
	expect(disk.read('pic.png').equals(picture)).toBe(true);
});

test('crops with a dragged corner: the box follows the pointer and the file is that part of the picture', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);
	const before = await view(page, { width: WIDTH, height: HEIGHT });

	await dragFrom(page, corner(page, 'nw'), 120, 90);
	await dragFrom(page, corner(page, 'se'), -90, -60);

	const after = await view(page, { width: WIDTH, height: HEIGHT });
	expect(Math.abs(after.box.x - (before.box.x + 120))).toBeLessThan(2);
	expect(Math.abs(after.box.y - (before.box.y + 90))).toBeLessThan(2);
	expect(Math.abs(after.box.x + after.box.width - (before.box.x + before.box.width - 90))).toBeLessThan(2);
	expect(Math.abs(after.box.y + after.box.height - (before.box.y + before.box.height - 60))).toBeLessThan(2);
	const text = await page.locator('output').textContent();
	expect(text).toBe(`${Math.round(after.pixels.width)} × ${Math.round(after.pixels.height)}`);

	await screens.button('Save', ).click();

	await expect(screens.dialog).toHaveCount(0);
	expectFileHolds(disk.read('pic.png'), readPng(quarters(WIDTH, HEIGHT)), after.pixels);
	const saved = readPng(disk.read('pic.png'));
	expect(`${saved.width} × ${saved.height}`).toBe(text);
});

test('resizes a box that has a shape with a purely vertical drag', async ({ page, lib, disk }) => {
	await openEditor(page, lib, disk);
	await page.getByRole('button', { name: '1:1' }).click();
	const before = await view(page, { width: WIDTH, height: HEIGHT });

	await dragFrom(page, corner(page, 'se'), 0, -80);

	const after = await view(page, { width: WIDTH, height: HEIGHT });
	expect(after.box.height).toBeLessThan(before.box.height - 40);
	expect(Math.abs(after.box.width - after.box.height)).toBeLessThan(1);
});

test('resizes a free box with a purely vertical drag, and only its height', async ({ page, lib, disk }) => {
	await openEditor(page, lib, disk);
	const before = await view(page, { width: WIDTH, height: HEIGHT });

	await dragFrom(page, corner(page, 'se'), 0, -80);

	const after = await view(page, { width: WIDTH, height: HEIGHT });
	expect(after.box.height).toBeLessThan(before.box.height - 40);
	expect(Math.abs(after.box.width - before.box.width)).toBeLessThan(1);
});

test('moves the box by its middle and never out of the picture', async ({ page, lib, disk }) => {
	await openEditor(page, lib, disk);
	await dragFrom(page, corner(page, 'se'), -300, -200);
	const small = await view(page, { width: WIDTH, height: HEIGHT });

	const moves: [number, number][] = [[-2000, -2000], [2000, 2000], [2000, -2000], [-2000, 2000]];
	for (const [dx, dy] of moves) {
		await dragFrom(page, page.locator('.crop'), dx, dy);

		const now = await view(page, { width: WIDTH, height: HEIGHT });
		expect(now.box.x).toBeGreaterThanOrEqual(now.frame.x - 1);
		expect(now.box.y).toBeGreaterThanOrEqual(now.frame.y - 1);
		expect(now.box.x + now.box.width).toBeLessThanOrEqual(now.frame.x + now.frame.width + 1);
		expect(now.box.y + now.box.height).toBeLessThanOrEqual(now.frame.y + now.frame.height + 1);
		expect(Math.abs(now.box.width - small.box.width)).toBeLessThan(1);
		expect(Math.abs(now.box.height - small.box.height)).toBeLessThan(1);
	}
});

test('cannot drag a corner out of the picture, nor make the box smaller than 16 pixels', async ({ page, lib, disk }) => {
	await openEditor(page, lib, disk);

	await dragFrom(page, corner(page, 'nw'), -3000, -3000);
	await dragFrom(page, corner(page, 'se'), 3000, 3000);
	const whole = await view(page, { width: WIDTH, height: HEIGHT });
	expect(Math.abs(whole.box.width - whole.frame.width)).toBeLessThan(1);
	expect(Math.abs(whole.box.height - whole.frame.height)).toBeLessThan(1);

	await dragFrom(page, corner(page, 'se'), -5000, -5000);
	const smallest = await view(page, { width: WIDTH, height: HEIGHT });
	expect(smallest.pixels.width).toBeCloseTo(16, 0);
	expect(smallest.pixels.height).toBeCloseTo(16, 0);
	await expect(page.locator('output')).toHaveText('16 × 16');
});

test('keeps the shape that was chosen while a corner is dragged, and saves a box of that shape', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);

	await page.getByRole('button', { name: '1:1' }).click();
	await expect(page.getByRole('button', { name: '1:1' })).toHaveAttribute('aria-pressed', 'true');
	const square = await view(page, { width: WIDTH, height: HEIGHT });
	expect(Math.abs(square.box.width - square.box.height)).toBeLessThan(1);
	expect(Math.abs(square.pixels.width - HEIGHT)).toBeLessThan(1);
	await dragFrom(page, corner(page, 'se'), -150, -150);

	const dragged = await view(page, { width: WIDTH, height: HEIGHT });
	expect(Math.abs(dragged.box.width - dragged.box.height)).toBeLessThan(1);
	expect(dragged.box.width).toBeLessThan(square.box.width - 50);
	await screens.button('Save as a copy').click();

	await expect(screens.dialog).toHaveCount(0);
	const copy = disk.list().find((name) => name !== 'pic.png') as string;
	const saved = readPng(disk.read(copy));
	expect(saved.width).toBe(saved.height);
	expectFileHolds(disk.read(copy), readPng(quarters(WIDTH, HEIGHT)), dragged.pixels);
});

test.describe('shapes', () => {
	for (const [label, ratio] of [['4:3', 4 / 3], ['16:9', 16 / 9], ['1:1', 1]] as const) {
		test(`makes the box ${label} and saves it so`, async ({ page, lib, disk }) => {
			const screens = await openEditor(page, lib, disk);

			await page.getByRole('button', { name: label }).click();
			const { pixels } = await view(page, { width: WIDTH, height: HEIGHT });
			await screens.button('Save as a copy').click();

			await expect(screens.dialog).toHaveCount(0);
			const copy = disk.list().find((name) => name !== 'pic.png') as string;
			const saved = readPng(disk.read(copy));
			expect(saved.width / saved.height).toBeCloseTo(ratio, 1);
			expect(Math.abs(saved.width - pixels.width)).toBeLessThanOrEqual(1);
			expect(Math.abs(saved.height - pixels.height)).toBeLessThanOrEqual(1);
		});
	}

	test('gives the whole picture back with Free', async ({ page, lib, disk }) => {
		await openEditor(page, lib, disk);
		await page.getByRole('button', { name: '1:1' }).click();

		await page.getByRole('button', { name: 'Free' }).click();

		await expect(page.locator('output')).toHaveText(`${WIDTH} × ${HEIGHT}`);
	});
});

test('turns the picture, and the size and the file turn with it', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);

	await page.getByRole('button', { name: 'Turn right' }).click();

	await expect(page.locator('output')).toHaveText(`${HEIGHT} × ${WIDTH}`);
	const frame = await rect(page.locator('.editor-frame'));
	expect(frame.height).toBeGreaterThan(frame.width);
	await expectScreenShows(page, transformed(readPng(quarters(WIDTH, HEIGHT)), 90, false, false));
	await screens.button('Save', ).click();
	await expect(screens.dialog).toHaveCount(0);
	const saved = readPng(disk.read('pic.png'));
	expect([saved.width, saved.height]).toEqual([HEIGHT, WIDTH]);
	expectFileHolds(disk.read('pic.png'), transformed(readPng(quarters(WIDTH, HEIGHT)), 90, false, false), { x: 0, y: 0, width: HEIGHT, height: WIDTH });
	const dot = findDot(saved);
	expect(dot).toEqual({ x: HEIGHT - 2, y: 1 });
});

test('turns left as the opposite of right', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);

	await page.getByRole('button', { name: 'Turn left' }).click();
	await screens.button('Save', ).click();

	await expect(screens.dialog).toHaveCount(0);
	const saved = readPng(disk.read('pic.png'));
	expect([saved.width, saved.height]).toEqual([HEIGHT, WIDTH]);
	expect(findDot(saved)).toEqual({ x: 1, y: WIDTH - 2 });
});

test('turns twice to upside down, and four times to nothing to save', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);

	await page.getByRole('button', { name: 'Turn right' }).click({ clickCount: 2, delay: 40 });
	await expect(page.locator('output')).toHaveText(`${WIDTH} × ${HEIGHT}`);
	await expectScreenShows(page, transformed(readPng(quarters(WIDTH, HEIGHT)), 180, false, false));
	await page.getByRole('button', { name: 'Turn right' }).click({ clickCount: 2, delay: 40 });

	await expectScreenShows(page, readPng(quarters(WIDTH, HEIGHT)));
	await expect(screens.button('Save')).toBeDisabled();
});

test('mirrors left to right and upside down, and the file is mirrored as the screen shows', async ({ page, lib, disk }) => {
	const original = readPng(quarters(WIDTH, HEIGHT));
	const screens = await openEditor(page, lib, disk);

	await page.getByRole('button', { name: 'Mirror' }).click();
	await expect(page.getByRole('button', { name: 'Mirror' })).toHaveAttribute('aria-pressed', 'true');
	await expectScreenShows(page, transformed(original, 0, true, false));
	await screens.button('Save as a copy').click();
	await expect(screens.dialog).toHaveCount(0);

	const mirrored = disk.list().find((name) => name !== 'pic.png') as string;
	expectFileHolds(disk.read(mirrored), transformed(original, 0, true, false), { x: 0, y: 0, width: WIDTH, height: HEIGHT });
	expect(findDot(readPng(disk.read(mirrored)))).toEqual({ x: WIDTH - 2, y: 1 });
});

test('flips upside down and the file is flipped as the screen shows', async ({ page, lib, disk }) => {
	const original = readPng(quarters(WIDTH, HEIGHT));
	const screens = await openEditor(page, lib, disk);

	await page.getByRole('button', { name: 'Flip upside down' }).click();
	await expectScreenShows(page, transformed(original, 0, false, true));
	await screens.button('Save', ).click();

	await expect(screens.dialog).toHaveCount(0);
	expect(findDot(readPng(disk.read('pic.png')))).toEqual({ x: 1, y: HEIGHT - 2 });
	expectFileHolds(disk.read('pic.png'), transformed(original, 0, false, true), { x: 0, y: 0, width: WIDTH, height: HEIGHT });
});

test.describe('turn, mirror and crop together: what is seen is what is saved', () => {
	const cases = [
		{ name: 'right, mirror, crop from the top left', turns: ['Turn right'], mirror: true, flip: false, drags: [['nw', 90, 60]] },
		{ name: 'right, crop from the bottom right', turns: ['Turn right'], mirror: false, flip: false, drags: [['se', -80, -120]] },
		{ name: 'left, mirror, crop from two corners', turns: ['Turn left'], mirror: true, flip: false, drags: [['nw', 70, 100], ['se', -100, -60]] },
		{ name: 'upside down, mirror, flip, crop', turns: ['Turn right', 'Turn right'], mirror: true, flip: true, drags: [['ne', -90, 70]] },
		{ name: 'right, flip, crop from the bottom left', turns: ['Turn right'], mirror: false, flip: true, drags: [['sw', 80, -90]] },
		{ name: 'left, mirror, flip, crop', turns: ['Turn left'], mirror: true, flip: true, drags: [['se', -110, -40]] },
		{ name: 'mirror and crop, no turn', turns: [], mirror: true, flip: false, drags: [['nw', 100, 50]] },
		{ name: 'three turns right, mirror, crop', turns: ['Turn right', 'Turn right', 'Turn right'], mirror: true, flip: false, drags: [['ne', -70, 90]] },
	] as const;

	for (const [index, scenario] of cases.entries()) {
		test(`${scenario.name}`, async ({ page, lib, disk }) => {
			const original = readPng(quarters(WIDTH, HEIGHT));
			const screens = await openEditor(page, lib, disk);
			let degrees = 0;
			for (const turn of scenario.turns) {
				await page.getByRole('button', { name: turn }).click();
				degrees = (degrees + (turn === 'Turn right' ? 90 : 270)) % 360;
			}
			if (scenario.mirror) {
				await page.getByRole('button', { name: 'Mirror' }).click();
			}
			if (scenario.flip) {
				await page.getByRole('button', { name: 'Flip upside down' }).click();
			}
			const expected = transformed(original, degrees, scenario.mirror, scenario.flip);
			await expectScreenShows(page, expected);

			for (const [which, dx, dy] of scenario.drags) {
				await dragFrom(page, corner(page, which), dx, dy);
			}
			const { pixels } = await view(page, { width: expected.width, height: expected.height });
			expect(pixels.width).toBeLessThan(expected.width - 5);
			const keepCopy = index % 2 === 0;
			await screens.button(keepCopy ? 'Save as a copy' : 'Save').click();
			await expect(screens.dialog).toHaveCount(0);

			const file = keepCopy ? (disk.list().find((name) => name !== 'pic.png') as string) : 'pic.png';
			if (keepCopy) {
				expect(disk.read('pic.png').equals(quarters(WIDTH, HEIGHT))).toBe(true);
			}
			expectFileHolds(disk.read(file), expected, pixels);
		});
	}
});

test('saves over the file, keeps its name and shows the new picture in the library', async ({ page, lib, disk }) => {
	// Created a moment ago, and saved in the same second: the picture still has to change.
	const screens = await openEditor(page, lib, disk);
	const before = await screens.tile('pic.png').locator('img').getAttribute('src');

	await page.getByRole('button', { name: 'Turn right' }).click();
	await screens.button('Save').click();

	await expect(screens.dialog).toHaveCount(0);
	expect(disk.list()).toEqual(['pic.png']);
	await expect(screens.tile('pic.png')).toHaveAttribute('aria-selected', 'true');
	await expect(screens.tile('pic.png')).toContainText(`${HEIGHT} × ${WIDTH}`);
	await expect(screens.details).toContainText(`${HEIGHT} × ${WIDTH}`);
	await expect.poll(() => screens.tile('pic.png').locator('img').getAttribute('src')).not.toBe(before);
});

test('saves a copy: the original stays, the copy is chosen and has the new size', async ({ page, lib, disk }) => {
	const original = quarters(WIDTH, HEIGHT);
	const screens = await openEditor(page, lib, disk, 'pic.png', original);

	await page.getByRole('button', { name: 'Turn left' }).click();
	await screens.button('Save as a copy').click();

	await expect(screens.dialog).toHaveCount(0);
	await expect(screens.tiles).toHaveCount(2);
	expect(disk.read('pic.png').equals(original)).toBe(true);
	const copy = disk.list().find((name) => name !== 'pic.png') as string;
	expect(copy).toMatch(/^pic.*\.png$/);
	await expect(screens.tile(copy)).toHaveAttribute('aria-selected', 'true');
	await expect(screens.tile('pic.png')).toHaveAttribute('aria-selected', 'false');
	const saved = readPng(disk.read(copy));
	expect([saved.width, saved.height]).toEqual([HEIGHT, WIDTH]);
});

test('makes a large picture smaller by its longest side and keeps its shape', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk, 'big.png', quarters(1600, 900));

	await page.getByLabel('Longest side').selectOption('800');
	await expect(page.locator('output')).toHaveText('800 × 450');
	await screens.button('Save as a copy').click();

	await expect(screens.dialog).toHaveCount(0);
	const copy = disk.list().find((name) => name !== 'big.png') as string;
	const saved = readPng(disk.read(copy));
	expect([saved.width, saved.height]).toEqual([800, 450]);
	expect(near(pixelAt(saved, 200, 100), [230, 30, 30])).toBe(true);
	expect(near(pixelAt(saved, 600, 350), [240, 220, 20])).toBe(true);
	expect(disk.size('big.png')).toBeGreaterThan(0);
});

test('does not make a picture larger when it is smaller than the side that was chosen', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk);

	await page.getByLabel('Longest side').selectOption('1920');

	await expect(page.locator('output')).toHaveText(`${WIDTH} × ${HEIGHT}`);
	await expect(screens.button('Save')).toBeDisabled();
});

test('shows the size of a crop that is also made smaller', async ({ page, lib, disk }) => {
	const screens = await openEditor(page, lib, disk, 'big.png', quarters(1600, 900));
	await dragFrom(page, corner(page, 'se'), -200, -100);
	await page.getByLabel('Longest side').selectOption('800');

	const text = (await page.locator('output').textContent()) as string;
	const [width, height] = text.split(' × ').map(Number) as [number, number];
	expect(Math.max(width, height)).toBe(800);
	await screens.button('Save as a copy').click();

	await expect(screens.dialog).toHaveCount(0);
	const copy = disk.list().find((name) => name !== 'big.png') as string;
	const saved = readPng(disk.read(copy));
	expect([saved.width, saved.height]).toEqual([width, height]);
});

test('says why when the picture can not be saved, and keeps the editor open', async ({ page, lib, disk, messages }) => {
	messages.allow(/4\d\d/);
	const screens = await openEditor(page, lib, disk);
	await page.route('**/media.php?*r=image%2Fedit*', (route) => route.fulfill({ status: 422, contentType: 'application/json', body: '{"error":"The picture can\'t be edited.","code":"image"}' }));
	await page.getByRole('button', { name: 'Turn right' }).click();

	await screens.button('Save').click();

	await expect(screens.dialog.getByRole('alert')).toHaveText("The picture can't be edited.");
	await expect(screens.dialog).toHaveClass(/editor/);
	await expect(screens.button('Save')).toBeEnabled();
});

test('offers no edit for a file that is not a picture the server can edit', async ({ page, lib, disk }) => {
	disk.put('doc.pdf', '%PDF-1.4\n%%EOF\n');
	const screens = await openLibrary(page, lib);

	await screens.choose('doc.pdf');

	await expect(screens.details.getByRole('button', { name: 'Edit picture' })).toHaveCount(0);
});

test('offers no edit without the permission', async ({ page, lib, disk }) => {
	disk.put('pic.png', solid(8, 8));
	const screens = await openLibrary(page, lib, { only: 'View,Rename,Delete' });

	await screens.choose('pic.png');

	await expect(screens.details.getByRole('button', { name: 'Edit picture' })).toHaveCount(0);
});

test('opens the editor with a double click', async ({ page, lib, disk }) => {
	disk.put('pic.png', quarters(WIDTH, HEIGHT));
	const screens = await openLibrary(page, lib);

	await screens.tile('pic.png').dblclick();

	await expect(screens.dialog).toHaveClass(/editor/);
});
