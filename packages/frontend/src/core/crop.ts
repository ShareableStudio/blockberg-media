/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Crop } from './types';

export type Corner = 'nw' | 'ne' | 'sw' | 'se';

export interface Area {
	width: number;
	height: number;
}

const SMALLEST = 16;

/** The largest box of a shape (width / height; 0 for any), in the middle of the picture. */
export function largestBox(area: Area, shape: number): Crop {
	if (shape === 0) {
		return { x: 0, y: 0, ...area };
	}
	const width = Math.min(area.width, area.height * shape);
	const height = width / shape;

	return { x: (area.width - width) / 2, y: (area.height - height) / 2, width, height };
}

export function moveBox(box: Crop, dx: number, dy: number, area: Area): Crop {
	return {
		...box,
		x: between(box.x + dx, 0, area.width - box.width),
		y: between(box.y + dy, 0, area.height - box.height),
	};
}

/** Drags one corner; the opposite one stays where it is. */
export function resizeBox(box: Crop, corner: Corner, dx: number, dy: number, area: Area, shape: number): Crop {
	const left = corner.endsWith('w');
	const top = corner.startsWith('n');
	const right = box.x + box.width;
	const bottom = box.y + box.height;
	const roomX = left ? right : area.width - box.x;
	const roomY = top ? bottom : area.height - box.y;

	let width = between(box.width + (left ? -dx : dx), Math.min(SMALLEST, roomX), roomX);
	let height = between(box.height + (top ? -dy : dy), Math.min(SMALLEST, roomY), roomY);
	if (shape !== 0) {
		// The shape follows the larger movement of the two.
		const wanted = Math.abs(dy) * shape > Math.abs(dx) ? height * shape : width;
		width = Math.min(wanted, roomX, roomY * shape);
		height = width / shape;
	}

	return { x: left ? right - width : box.x, y: top ? bottom - height : box.y, width, height };
}

/** Whole pixels inside the picture; null when nothing is cut off. */
export function toPixels(box: Crop, area: Area): Crop | null {
	const x = between(Math.round(box.x), 0, area.width - 1);
	const y = between(Math.round(box.y), 0, area.height - 1);
	const width = between(Math.round(box.width), 1, area.width - x);
	const height = between(Math.round(box.height), 1, area.height - y);

	return width === area.width && height === area.height ? null : { x, y, width, height };
}

function between(value: number, least: number, most: number): number {
	return Math.max(least, Math.min(value, most));
}
