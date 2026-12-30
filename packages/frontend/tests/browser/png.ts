/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { deflateSync, inflateSync } from 'node:zlib';

export type Pixel = [number, number, number];

export interface Picture {
	width: number;
	height: number;
	/** Row after row, three numbers (red, green, blue) for each pixel. */
	pixels: Uint8Array;
}

const TABLE = Array.from({ length: 256 }, (_, n) => {
	let value = n;
	for (let bit = 0; bit < 8; bit++) {
		value = value & 1 ? 0xedb88320 ^ (value >>> 1) : value >>> 1;
	}

	return value >>> 0;
});

function checksum(bytes: Buffer): number {
	let value = 0xffffffff;
	for (const byte of bytes) {
		value = (TABLE[(value ^ byte) & 0xff] as number) ^ (value >>> 8);
	}

	return (value ^ 0xffffffff) >>> 0;
}

function chunk(type: string, data: Buffer): Buffer {
	const body = Buffer.concat([Buffer.from(type, 'ascii'), data]);
	const length = Buffer.alloc(4);
	const crc = Buffer.alloc(4);
	length.writeUInt32BE(data.length);
	crc.writeUInt32BE(checksum(body));

	return Buffer.concat([length, body, crc]);
}

/** A PNG of the colour that the function gives for each pixel. */
export function makePng(width: number, height: number, colour: (x: number, y: number) => Pixel): Buffer {
	const rows = Buffer.alloc((width * 3 + 1) * height);
	for (let y = 0; y < height; y++) {
		const start = y * (width * 3 + 1);
		for (let x = 0; x < width; x++) {
			rows.set(colour(x, y), start + 1 + x * 3);
		}
	}
	const header = Buffer.alloc(13);
	header.writeUInt32BE(width, 0);
	header.writeUInt32BE(height, 4);
	header.set([8, 2, 0, 0, 0], 8);

	return Buffer.concat([
		Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
		chunk('IHDR', header),
		chunk('IDAT', deflateSync(rows)),
		chunk('IEND', Buffer.alloc(0)),
	]);
}

/** Reads a PNG of 8 bits, in grey, colour or with a palette, with or without transparency. */
export function readPng(bytes: Buffer): Picture {
	let offset = 8;
	let width = 0;
	let height = 0;
	let type = 0;
	let palette = Buffer.alloc(0);
	const data: Buffer[] = [];
	while (offset < bytes.length) {
		const length = bytes.readUInt32BE(offset);
		const name = bytes.toString('ascii', offset + 4, offset + 8);
		const body = bytes.subarray(offset + 8, offset + 8 + length);
		if (name === 'IHDR') {
			width = body.readUInt32BE(0);
			height = body.readUInt32BE(4);
			type = body[9] as number;
			if (body[8] !== 8) {
				throw new Error('Only pictures of 8 bits are read.');
			}
		} else if (name === 'PLTE') {
			palette = Buffer.from(body);
		} else if (name === 'IDAT') {
			data.push(Buffer.from(body));
		}
		offset += length + 12;
	}

	const channels = { 0: 1, 2: 3, 3: 1, 4: 2, 6: 4 }[type];
	if (channels === undefined) {
		throw new Error('Unknown PNG colour type ' + type);
	}
	const raw = inflateSync(Buffer.concat(data));
	const stride = width * channels;
	const lines = Buffer.alloc(stride * height);
	for (let y = 0; y < height; y++) {
		const filter = raw[y * (stride + 1)] as number;
		for (let i = 0; i < stride; i++) {
			const value = raw[y * (stride + 1) + 1 + i] as number;
			const left = i >= channels ? (lines[y * stride + i - channels] as number) : 0;
			const up = y > 0 ? (lines[(y - 1) * stride + i] as number) : 0;
			const upLeft = y > 0 && i >= channels ? (lines[(y - 1) * stride + i - channels] as number) : 0;
			let predicted = 0;
			if (filter === 1) {
				predicted = left;
			} else if (filter === 2) {
				predicted = up;
			} else if (filter === 3) {
				predicted = (left + up) >> 1;
			} else if (filter === 4) {
				const estimate = left + up - upLeft;
				const [toLeft, toUp, toUpLeft] = [Math.abs(estimate - left), Math.abs(estimate - up), Math.abs(estimate - upLeft)];
				predicted = toLeft <= toUp && toLeft <= toUpLeft ? left : toUp <= toUpLeft ? up : upLeft;
			}
			lines[y * stride + i] = (value + predicted) & 0xff;
		}
	}

	const pixels = new Uint8Array(width * height * 3);
	for (let n = 0; n < width * height; n++) {
		const from = n * channels;
		if (type === 3) {
			const index = (lines[from] as number) * 3;
			pixels.set([palette[index] as number, palette[index + 1] as number, palette[index + 2] as number], n * 3);
		} else if (channels < 3) {
			pixels.fill(lines[from] as number, n * 3, n * 3 + 3);
		} else {
			pixels.set([lines[from] as number, lines[from + 1] as number, lines[from + 2] as number], n * 3);
		}
	}

	return { width, height, pixels };
}

export function pixelAt(picture: Picture, x: number, y: number): Pixel {
	const from = (y * picture.width + x) * 3;

	return [picture.pixels[from] as number, picture.pixels[from + 1] as number, picture.pixels[from + 2] as number];
}

/** Colours that are far from each other: a compression of a JPEG or a resize can not turn one into another. */
export const RED: Pixel = [230, 30, 30];
export const GREEN: Pixel = [30, 200, 30];
export const BLUE: Pixel = [30, 30, 230];
export const YELLOW: Pixel = [240, 220, 20];

/**
 * A picture of four quarters, red at the top left, green at the top right, blue at the bottom left and yellow at the
 * bottom right, with a black dot one pixel from the top left corner so that every turn and mirror shows.
 */
export function quarters(width: number, height: number): Buffer {
	return makePng(width, height, (x, y) => {
		if (x === 1 && y === 1) {
			return [0, 0, 0];
		}
		const right = x >= width / 2;
		const bottom = y >= height / 2;

		return bottom ? (right ? YELLOW : BLUE) : right ? GREEN : RED;
	});
}

export function solid(width: number, height: number, colour: Pixel = BLUE): Buffer {
	return makePng(width, height, () => colour);
}

/** Whether two colours are the same to the eye: a copy of a picture is lossless, a scaled one is not exactly. */
export function near(actual: Pixel, expected: Pixel, tolerance = 40): boolean {
	return actual.every((value, index) => Math.abs(value - (expected[index] as number)) <= tolerance);
}

/** What the editor promises: turned clockwise first, then mirrored left to right, then upside down. */
export function transformed(picture: Picture, rotate: number, mirror: boolean, flip: boolean): Picture {
	let current = picture;
	for (let turns = (rotate / 90) % 4; turns > 0; turns--) {
		const next = { width: current.height, height: current.width, pixels: new Uint8Array(current.pixels.length) };
		for (let y = 0; y < current.height; y++) {
			for (let x = 0; x < current.width; x++) {
				const from = (y * current.width + x) * 3;
				next.pixels.set(current.pixels.subarray(from, from + 3), (x * next.width + (current.height - 1 - y)) * 3);
			}
		}
		current = next;
	}

	const result = { width: current.width, height: current.height, pixels: new Uint8Array(current.pixels.length) };
	for (let y = 0; y < current.height; y++) {
		for (let x = 0; x < current.width; x++) {
			const from = (y * current.width + x) * 3;
			const to = ((flip ? current.height - 1 - y : y) * current.width + (mirror ? current.width - 1 - x : x)) * 3;
			result.pixels.set(current.pixels.subarray(from, from + 3), to);
		}
	}

	return result;
}

/** Where the black dot of quarters() is, or null. */
export function findDot(picture: Picture): { x: number; y: number } | null {
	for (let y = 0; y < picture.height; y++) {
		for (let x = 0; x < picture.width; x++) {
			if (pixelAt(picture, x, y).every((value) => value < 60)) {
				return { x, y };
			}
		}
	}

	return null;
}
