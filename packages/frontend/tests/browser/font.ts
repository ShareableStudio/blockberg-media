/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */
const u16 = (...values: number[]): Buffer => Buffer.from(values.flatMap((value) => [(value >> 8) & 0xff, value & 0xff]));
const u32 = (...values: number[]): Buffer => Buffer.concat(values.map((value) => u16(value >>> 16, value & 0xffff)));

/** The first and the last letter of the font, a space and "~". The square of a missing letter is glyph 0. */
const FIRST = 0x20;
const LAST = 0x7e;
const GLYPHS = LAST - FIRST + 2;

/** How wide every letter is, in parts of the font size. No other font has this. */
export const LETTER_WIDTH = 2;

/** A small TrueType font: each letter of ASCII is empty and twice as wide as the font size. */
export function makeFont(family: string): Buffer {
	const names: [number, string][] = [[1, family], [2, 'Regular'], [4, family], [6, family.replace(/\s/g, '')]];
	const records: Buffer[] = [];
	const texts: Buffer[] = [];
	for (const [id, text] of names) {
		const bytes = Buffer.from(text, 'utf16le').swap16();
		records.push(u16(3, 1, 0x409, id, bytes.length, texts.reduce((sum, { length }) => sum + length, 0)));
		texts.push(bytes);
	}
	const square = Buffer.concat([u16(1, 0, 0, 500, 500, 3, 0), Buffer.from([1, 1, 1, 1]), u16(0, 500, 0, -500, 0, 0, 500, 0)]);

	// In the order of their names, as the format wants it.
	const tables: [string, Buffer][] = [
		['OS/2', Buffer.concat([
			u16(4, LETTER_WIDTH * 1000, 400, 5, 0, 650, 700, 0, 140, 650, 700, 0, 480, 50, 250, 0),
			Buffer.alloc(10),
			u32(1, 0, 0, 0),
			Buffer.from('NONE', 'ascii'),
			u16(0x40, FIRST, LAST, 800, -200, 0, 800, 200),
			u32(1, 0),
			u16(500, 700, 0, FIRST, 0),
		])],
		['cmap', Buffer.concat([u16(0, 1, 3, 1), u32(12), u16(4, 32, 0, 4, 4, 1, 0, LAST, 0xffff, 0, FIRST, 0xffff, 1 - FIRST, 1, 0, 0)])],
		['glyf', square],
		['head', Buffer.concat([u32(0x00010000, 0x00010000, 0, 0x5f0f3cf5), u16(0, 1000), Buffer.alloc(16), u16(0, 0, 500, 500, 0, 8, 2, 0, 0)])],
		['hhea', Buffer.concat([u32(0x00010000), u16(800, -200, 0, LETTER_WIDTH * 1000, 0, 0, 500, 1, 0, 0, 0, 0, 0, 0, 0, 1)])],
		['hmtx', Buffer.concat([u16(LETTER_WIDTH * 1000, 0), Buffer.alloc((GLYPHS - 1) * 2)])],
		['loca', u16(0, ...Array.from({ length: GLYPHS }, () => square.length / 2))],
		['maxp', Buffer.concat([u32(0x00010000), u16(GLYPHS, 4, 1, 0, 0, 2, 0, 0, 0, 0, 0, 0, 0, 0)])],
		['name', Buffer.concat([u16(0, names.length, 6 + names.length * 12), ...records, ...texts])],
		['post', Buffer.concat([u32(0x00030000, 0), u16(-100, 50), u32(1, 0, 0, 0, 0)])],
	];

	const entries: Buffer[] = [];
	const bodies: Buffer[] = [];
	let offset = 12 + tables.length * 16;
	for (const [tag, body] of tables) {
		const padded = Buffer.concat([body, Buffer.alloc((4 - (body.length % 4)) % 4)]);
		let sum = 0;
		for (let at = 0; at < padded.length; at += 4) {
			sum = (sum + padded.readUInt32BE(at)) >>> 0;
		}
		entries.push(Buffer.from(tag, 'ascii'), u32(sum, offset, body.length));
		bodies.push(padded);
		offset += padded.length;
	}

	return Buffer.concat([u32(0x00010000), u16(tables.length, 128, 3, 32), ...entries, ...bodies]);
}
