/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { describe, expect, it } from 'vitest';
import { isWithin, nameOf, parentOf, stepsTo } from '../../src/core/paths';

describe('parentOf', () => {
	it.each([
		['a/b/c.png', 'a/b'],
		['a/c.png', 'a'],
		['c.png', ''],
		['', ''],
		['Tiếng Việt/ảnh đẹp.png', 'Tiếng Việt'],
	])('is the folder of %s', (path, parent) => {
		expect(parentOf(path)).toBe(parent);
	});
});

describe('nameOf', () => {
	it.each([
		['a/b/c.png', 'c.png'],
		['c.png', 'c.png'],
		['', ''],
		['Tiếng Việt/ảnh đẹp.png', 'ảnh đẹp.png'],
		['a/b', 'b'],
	])('is the name in %s', (path, name) => {
		expect(nameOf(path)).toBe(name);
	});
});

describe('isWithin', () => {
	it.each([
		['a/b.png', '', true],
		['', '', true],
		['a/b.png', 'a', true],
		['a/b/c.png', 'a', true],
		['a', 'a', true],
		['ab/c.png', 'a', false],
		['ab', 'a', false],
		['a', 'a/b', false],
		['b/a/c.png', 'a', false],
	])('says for the path %s and the folder %s: %s', (path, folder, within) => {
		expect(isWithin(path, folder)).toBe(within);
	});
});

describe('stepsTo', () => {
	it('is empty for the top folder', () => {
		expect(stepsTo('')).toEqual([]);
	});

	it('is the folder itself when it is on the top', () => {
		expect(stepsTo('a')).toEqual(['a']);
	});

	it('lists every folder on the way down', () => {
		expect(stepsTo('a/b/c')).toEqual(['a', 'a/b', 'a/b/c']);
	});
});
