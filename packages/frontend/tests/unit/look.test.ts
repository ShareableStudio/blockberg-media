/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { lookOf } from '../../src/app/look';

const read = (path: string): string => readFileSync(new URL(path, import.meta.url), 'utf8');
const css = read('../../src/app/app.css');
const picker = read('../../src/picker/index.ts');
const docs = read('../../../../docs/theming.md');

/** The variables of a theme that a text names in this way. */
function names(text: string, pattern: RegExp): string[] {
	return [...new Set([...text.matchAll(pattern)].map((found) => found[1] ?? ''))].sort();
}

const documented = names(docs, /^\| `--blockberg-media-([a-z-]+)` \|/gm);
const READS = /var\(\s*--blockberg-media-([a-z-]+)/g;

describe('lookOf', () => {
	it('finds nothing of the application on a plain page', () => {
		expect(lookOf({})).toEqual({ title: null, logo: null, hasFixedLocale: false });
	});

	it('tells an empty title from none', () => {
		expect(lookOf({ title: '' }).title).toBe('');
		expect(lookOf({ title: '0' }).title).toBe('0');
	});

	it('takes the title, the logo and the fixed language of the page', () => {
		const element = document.createElement('div');
		element.innerHTML = '<div data-title="Tom &amp; &lt;b&gt;" data-logo="/logo.svg?a=1&amp;b=2" data-fixed-locale></div>';

		expect(lookOf((element.firstChild as HTMLElement).dataset)).toEqual({ title: 'Tom & <b>', logo: '/logo.svg?a=1&b=2', hasFixedLocale: true });
	});
});

describe('the variables of a theme', () => {
	it('are the ones the documentation lists, no more and no fewer', () => {
		expect(documented).toHaveLength(16);
		expect(names(css, READS)).toEqual(documented);
	});

	it('are read by the picker as the documentation says', () => {
		const chapter = docs.slice(docs.indexOf('\n## The picker'));

		expect(names(picker, READS)).toEqual(['backdrop', 'font', 'paper', 'radius', 'text']);
		expect(names(chapter, /`(?:--blockberg-media-)?([a-z-]+)`/g).filter((name) => documented.includes(name))).toEqual(names(picker, READS));
	});

	it('are never set by our own stylesheet, which would win over a theme that comes first', () => {
		expect(css).not.toMatch(/--blockberg[a-z-]*\s*:/);
	});

	it('have one prefix, in the code and in the documentation', () => {
		for (const text of [css, picker, docs]) {
			expect(text.match(/--blockberg-(?!media-)[a-z-]+/g) ?? []).toEqual([]);
		}
	});

	it.each([
		['text', '#111'], ['paper', '#fff'], ['quiet', '#636363'], ['line', '#ddd'], ['field', '#8a8a8a'], ['soft', '#f3f3f3'],
		['error', '#b00020'], ['focus', '#2f6bff'], ['radius', '8px'], ['color-scheme', 'light'],
	])('%s has the default %s in the stylesheet and in the documentation', (name, value) => {
		const row = docs.split('\n').find((line) => line.startsWith(`| \`--blockberg-media-${name}\``));

		expect(css).toContain(`var(--blockberg-media-${name}, ${value})`);
		expect(row).toContain(`\`${value}\``);
	});
});
