/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { describe, expect, it } from 'vitest';
import { largestBox, moveBox, resizeBox, toPixels, type Area, type Corner } from '../../src/core/crop';
import type { Crop } from '../../src/core/types';

const AREA: Area = { width: 400, height: 300 };
const BOX: Crop = { x: 50, y: 50, width: 100, height: 100 };
const CORNERS: Corner[] = ['nw', 'ne', 'sw', 'se'];

function inside(box: Crop, area: Area): boolean {
	// A tolerance for the rounding errors of floating point numbers.
	const margin = 1e-9;

	return (
		box.x >= -margin &&
		box.y >= -margin &&
		box.width > 0 &&
		box.height > 0 &&
		box.x + box.width <= area.width + margin &&
		box.y + box.height <= area.height + margin
	);
}

describe('largestBox', () => {
	it('is the whole picture when the shape is free', () => {
		expect(largestBox(AREA, 0)).toEqual({ x: 0, y: 0, width: 400, height: 300 });
	});

	it('is the largest square, centred, in a wide picture', () => {
		expect(largestBox(AREA, 1)).toEqual({ x: 50, y: 0, width: 300, height: 300 });
	});

	it('is the largest square, centred, in a tall picture', () => {
		expect(largestBox({ width: 100, height: 400 }, 1)).toEqual({ x: 0, y: 150, width: 100, height: 100 });
	});

	it('fills the width when the shape is wider than the picture', () => {
		expect(largestBox({ width: 160, height: 160 }, 16 / 9)).toEqual({ x: 0, y: 35, width: 160, height: 90 });
	});

	it('fills the height when the shape is narrower than the picture', () => {
		const box = largestBox(AREA, 3 / 4);

		expect(box.height).toBeCloseTo(300);
		expect(box.width).toBeCloseTo(225);
		expect(box.x).toBeCloseTo(87.5);
		expect(box.y).toBeCloseTo(0);
	});

	it('is already the picture when the shape fits exactly', () => {
		expect(largestBox(AREA, 4 / 3)).toEqual({ x: 0, y: 0, width: 400, height: 300 });
	});

	it.each([0.5, 1, 4 / 3, 16 / 9, 3, 0.1])('is inside the picture for the shape %s', (shape) => {
		const box = largestBox(AREA, shape);

		expect(inside(box, AREA)).toBe(true);
		expect(box.width / box.height).toBeCloseTo(shape);
	});
});

describe('moveBox', () => {
	it('moves by the distance', () => {
		expect(moveBox(BOX, 20, -10, AREA)).toEqual({ x: 70, y: 40, width: 100, height: 100 });
	});

	it.each([
		['left', -500, 0, { x: 0, y: 50 }],
		['up', 0, -500, { x: 50, y: 0 }],
		['right', 500, 0, { x: 300, y: 50 }],
		['down', 0, 500, { x: 50, y: 200 }],
		['the top left corner', -500, -500, { x: 0, y: 0 }],
		['the bottom right corner', 500, 500, { x: 300, y: 200 }],
	])('stops at the edge going %s', (_name, dx, dy, expected) => {
		expect(moveBox(BOX, dx, dy, AREA)).toEqual({ ...expected, width: 100, height: 100 });
	});

	it('never changes the size', () => {
		const moved = moveBox({ x: 10, y: 10, width: 33.3, height: 44.4 }, 1000, 1000, AREA);

		expect([moved.width, moved.height]).toEqual([33.3, 44.4]);
	});

	it('keeps a box as large as the picture in place', () => {
		expect(moveBox({ x: 0, y: 0, width: 400, height: 300 }, 50, 50, AREA)).toEqual({ x: 0, y: 0, width: 400, height: 300 });
	});
});

describe('resizeBox without a shape', () => {
	it.each([
		['nw', -10, -20, { x: 40, y: 30, width: 110, height: 120 }],
		['ne', 10, -20, { x: 50, y: 30, width: 110, height: 120 }],
		['sw', -10, 20, { x: 40, y: 50, width: 110, height: 120 }],
		['se', 10, 20, { x: 50, y: 50, width: 110, height: 120 }],
	] as [Corner, number, number, Crop][])('drags the corner %s outwards and the opposite corner stays', (corner, dx, dy, expected) => {
		expect(resizeBox(BOX, corner, dx, dy, AREA, 0)).toEqual(expected);
	});

	it.each([
		['nw', 10, 20, { x: 60, y: 70, width: 90, height: 80 }],
		['ne', -10, 20, { x: 50, y: 70, width: 90, height: 80 }],
		['sw', 10, -20, { x: 60, y: 50, width: 90, height: 80 }],
		['se', -10, -20, { x: 50, y: 50, width: 90, height: 80 }],
	] as [Corner, number, number, Crop][])('drags the corner %s inwards', (corner, dx, dy, expected) => {
		expect(resizeBox(BOX, corner, dx, dy, AREA, 0)).toEqual(expected);
	});

	it.each(CORNERS)('keeps the corner opposite to %s where it is', (corner) => {
		const resized = resizeBox(BOX, corner, 7, -13, AREA, 0);
		const fixedX = corner.endsWith('w') ? BOX.x + BOX.width : BOX.x;
		const fixedY = corner.startsWith('n') ? BOX.y + BOX.height : BOX.y;

		expect(corner.endsWith('w') ? resized.x + resized.width : resized.x).toBeCloseTo(fixedX);
		expect(corner.startsWith('n') ? resized.y + resized.height : resized.y).toBeCloseTo(fixedY);
	});

	it.each([
		['nw', { x: 0, y: 0, width: 150, height: 150 }],
		['ne', { x: 50, y: 0, width: 350, height: 150 }],
		['sw', { x: 0, y: 50, width: 150, height: 250 }],
		['se', { x: 50, y: 50, width: 350, height: 250 }],
	] as [Corner, Crop][])('cannot be dragged past the edge of the picture at %s', (corner, expected) => {
		const dx = corner.endsWith('w') ? -9999 : 9999;
		const dy = corner.startsWith('n') ? -9999 : 9999;

		expect(resizeBox(BOX, corner, dx, dy, AREA, 0)).toEqual(expected);
	});

	it.each([
		['nw', { x: 134, y: 134, width: 16, height: 16 }],
		['ne', { x: 50, y: 134, width: 16, height: 16 }],
		['sw', { x: 134, y: 50, width: 16, height: 16 }],
		['se', { x: 50, y: 50, width: 16, height: 16 }],
	] as [Corner, Crop][])('cannot become smaller than 16 pixels at %s', (corner, expected) => {
		const dx = corner.endsWith('w') ? 9999 : -9999;
		const dy = corner.startsWith('n') ? 9999 : -9999;

		expect(resizeBox(BOX, corner, dx, dy, AREA, 0)).toEqual(expected);
	});

	it('keeps a box that is smaller than the limit at the edge inside the picture', () => {
		const resized = resizeBox({ x: 392, y: 0, width: 8, height: 40 }, 'se', -5, 0, AREA, 0);

		expect(inside(resized, AREA)).toBe(true);
		expect(resized.width).toBe(8);
	});

	it('does not move on a zero drag', () => {
		for (const corner of CORNERS) {
			expect(resizeBox(BOX, corner, 0, 0, AREA, 0)).toEqual(BOX);
		}
	});
});

describe('resizeBox with a shape', () => {
	it.each(CORNERS)('keeps the shape of a square when %s is dragged', (corner) => {
		const resized = resizeBox(BOX, corner, corner.endsWith('w') ? -30 : 30, 0, AREA, 1);

		expect(resized.width).toBe(130);
		expect(resized.height).toBe(130);
	});

	it('keeps the opposite corner where it is', () => {
		const resized = resizeBox(BOX, 'nw', -30, 0, AREA, 1);

		expect(resized).toEqual({ x: 20, y: 20, width: 130, height: 130 });
	});

	it('is stopped by the nearest edge and still has the shape', () => {
		const resized = resizeBox(BOX, 'se', 9999, 9999, AREA, 1);

		expect(resized).toEqual({ x: 50, y: 50, width: 250, height: 250 });
	});

	it('follows a purely vertical drag', () => {
		expect(resizeBox(BOX, 'se', 0, 30, AREA, 1)).toEqual({ x: 50, y: 50, width: 130, height: 130 });
		expect(resizeBox(BOX, 'nw', 0, -30, AREA, 1)).toEqual({ x: 20, y: 20, width: 130, height: 130 });
	});

	it('follows the larger of the two movements, in pixels of the shape', () => {
		expect(resizeBox(BOX, 'se', 10, 40, AREA, 1).width).toBe(140);
		expect(resizeBox(BOX, 'se', 40, 10, AREA, 1).width).toBe(140);
		expect(resizeBox(BOX, 'se', -40, 10, AREA, 1).width).toBe(60);
	});

	it('keeps 16:9 while shrinking', () => {
		const box = { x: 0, y: 0, width: 160, height: 90 };

		const resized = resizeBox(box, 'se', -80, 0, AREA, 16 / 9);

		expect(resized.width).toBe(80);
		expect(resized.height).toBeCloseTo(45);
	});
});

describe('a box never leaves the picture', () => {
	// A fixed series, so a failure is the same on every run.
	let seed = 12345;
	const random = (): number => {
		seed = (seed * 1103515245 + 12345) % 2147483648;

		return seed / 2147483648;
	};
	const areas: Area[] = [AREA, { width: 40, height: 1000 }, { width: 1000, height: 40 }, { width: 20, height: 20 }, { width: 3000, height: 2000 }];

	it.each([0, 1, 4 / 3, 16 / 9, 3 / 4])('after many drags with the shape %s', (shape) => {
		for (const area of areas) {
			let box = largestBox(area, shape);
			for (let step = 0; step < 300; step++) {
				const dx = (random() - 0.5) * 2 * area.width;
				const dy = (random() - 0.5) * 2 * area.height;
				const corner = CORNERS[Math.floor(random() * 4)] ?? 'se';
				box = random() < 0.3 ? moveBox(box, dx, dy, area) : resizeBox(box, corner, dx, dy, area, shape);

				expect(inside(box, area), JSON.stringify({ area, box, shape, step })).toBe(true);
				if (shape !== 0) {
					expect(box.width / box.height).toBeCloseTo(shape, 6);
				}
			}
		}
	});
});

describe('toPixels', () => {
	it('rounds to whole pixels', () => {
		expect(toPixels({ x: 10.4, y: 20.6, width: 99.5, height: 50.4 }, AREA)).toEqual({ x: 10, y: 21, width: 100, height: 50 });
	});

	it('is null when the box is the whole picture, as there is nothing to cut', () => {
		expect(toPixels({ x: 0, y: 0, width: 400, height: 300 }, AREA)).toBeNull();
		expect(toPixels({ x: 0.2, y: 0.2, width: 399.7, height: 299.9 }, AREA)).toBeNull();
	});

	it('is not null when only one side is cut', () => {
		expect(toPixels({ x: 0, y: 0, width: 399, height: 300 }, AREA)).toEqual({ x: 0, y: 0, width: 399, height: 300 });
		expect(toPixels({ x: 0, y: 1, width: 400, height: 299 }, AREA)).toEqual({ x: 0, y: 1, width: 400, height: 299 });
	});

	it('cuts a box that is beyond the picture back to it', () => {
		expect(toPixels({ x: 350, y: 250, width: 500, height: 500 }, AREA)).toEqual({ x: 350, y: 250, width: 50, height: 50 });
	});

	it('moves a box that starts before the picture to its edge', () => {
		expect(toPixels({ x: -30, y: -5, width: 100, height: 100 }, AREA)).toEqual({ x: 0, y: 0, width: 100, height: 100 });
	});

	it('leaves one pixel at least, also for a box outside to the right and below', () => {
		expect(toPixels({ x: 900, y: 900, width: 10, height: 10 }, AREA)).toEqual({ x: 399, y: 299, width: 1, height: 1 });
	});

	it('leaves one pixel at least for a box of no size', () => {
		expect(toPixels({ x: 10, y: 10, width: 0, height: 0.2 }, AREA)).toEqual({ x: 10, y: 10, width: 1, height: 1 });
	});

	it('never gives a box outside the picture', () => {
		for (const value of [-1000, -1, -0.4, 0, 0.4, 1, 399.5, 400, 1e6]) {
			const box = toPixels({ x: value, y: value, width: value, height: value }, AREA);

			if (box !== null) {
				expect(Number.isInteger(box.x) && Number.isInteger(box.y) && Number.isInteger(box.width) && Number.isInteger(box.height)).toBe(true);
				expect(inside(box, AREA)).toBe(true);
			}
		}
	});
});
