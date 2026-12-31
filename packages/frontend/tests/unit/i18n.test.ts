/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { describe, expect, it } from 'vitest';
import en from '../../lang/en.json';
import vi from '../../lang/vi.json';
import { ApiError } from '../../src/core/api';
import { dateText, errorText, isLocale, sizeText, text, tooLargeText, type Locale } from '../../src/core/i18n';

const LOCALES: Locale[] = ['en', 'vi'];

function placeholders(value: string): string[] {
	return [...value.matchAll(/\{(\w+)\}/g)].map((found) => found[1] ?? '').sort();
}

describe('the language files', () => {
	it('have the same texts in both languages', () => {
		const { errors: englishErrors, ...english } = en;
		const { errors: vietnameseErrors, ...vietnamese } = vi;

		expect(Object.keys(vietnamese).sort()).toEqual(Object.keys(english).sort());
		expect(Object.keys(vietnameseErrors).sort()).toEqual(Object.keys(englishErrors).sort());
	});

	it('have the same placeholders in both languages', () => {
		const { errors: englishErrors, ...english } = en;
		const { errors: vietnameseErrors, ...vietnamese } = vi;
		const differing: string[] = [];
		for (const [key, value] of Object.entries(english)) {
			if (placeholders(value).join() !== placeholders(vietnamese[key as keyof typeof vietnamese]).join()) {
				differing.push(key);
			}
		}
		for (const [key, value] of Object.entries(englishErrors)) {
			if (placeholders(value).join() !== placeholders(vietnameseErrors[key as keyof typeof vietnameseErrors]).join()) {
				differing.push('errors.' + key);
			}
		}

		expect(differing).toEqual([]);
	});

	it.each(LOCALES)('have no empty text in %s', (locale) => {
		const strings = Object.values(locale === 'en' ? en : vi).flatMap((value) => (typeof value === 'string' ? [value] : Object.values(value)));

		expect(strings.length).toBeGreaterThan(80);
		expect(strings.filter((value) => value.trim() === '')).toEqual([]);
	});

	it('have an own text in Vietnamese, not the English one, for the main buttons', () => {
		for (const key of ['upload', 'delete', 'cancel', 'save', 'rename'] as const) {
			expect(vi[key]).not.toBe(en[key]);
		}
	});

	it('name the language to switch to in that language', () => {
		expect(en.switchLanguage).toBe('Tiếng Việt');
		expect(vi.switchLanguage).toBe('English');
	});

	it.each(LOCALES)('have an error text in %s for every code the API answers', (locale) => {
		const codes = ['access_denied', 'csrf', 'disabled', 'not_found', 'conflict', 'refused', 'too_large', 'file_type', 'invalid_input', 'invalid_path', 'image', 'url_refused', 'network', 'server'];
		const errors = locale === 'en' ? en.errors : vi.errors;

		for (const code of codes) {
			expect(errors).toHaveProperty(code);
		}
	});
});

describe('isLocale', () => {
	it.each([['en', true], ['vi', true], ['fr', false], ['EN', false], ['', false], [null, false], [undefined, false], [['en'], false], [1, false]])(
		'says for %j: %s',
		(value, expected) => {
			expect(isLocale(value)).toBe(expected);
		},
	);
});

describe('text', () => {
	it('gives the text of the language', () => {
		expect(text('en', 'upload')).toBe('Upload');
		expect(text('vi', 'upload')).toBe(vi.upload);
	});

	it('fills the placeholders', () => {
		expect(text('en', 'uploadingMany', { name: 'cat.png', left: 3 })).toBe('Uploading cat.png, 3 more waiting');
		expect(text('vi', 'deleteTitleMany', { count: 2 })).toBe(vi.deleteTitleMany.replace('{count}', '2'));
	});

	it('fills a placeholder that comes twice and writes a number as it is', () => {
		expect(text('en', 'chosen', { count: 0 })).toBe('0 chosen');
	});

	it('leaves a placeholder that has no value', () => {
		expect(text('en', 'openFolder')).toBe('Open folder {name}');
	});

	it('does not read what a name looks like as a placeholder or a pattern', () => {
		expect(text('en', 'deleteTitle', { name: '{count}$&' })).toBe('Delete {count}$&?');
	});

	it('does not fill a placeholder from the prototype', () => {
		expect(text('en', 'openFolder', {})).not.toContain('function');
	});
});

describe('errorText', () => {
	it('says the server has a problem for an error that is not from the API', () => {
		expect(errorText('en', new TypeError('x'))).toBe(en.errors.server);
		expect(errorText('vi', 'text')).toBe(vi.errors.server);
		expect(errorText('en', null)).toBe(en.errors.server);
	});

	it('uses the message of the server in English', () => {
		expect(errorText('en', new ApiError('conflict', 'A file named "a.png" exists already.'))).toBe('A file named "a.png" exists already.');
	});

	it('uses the text of the code when the server sent no message', () => {
		expect(errorText('en', new ApiError('network', ''))).toBe(en.errors.network);
	});

	it('uses the Vietnamese text of the code, never the English message of the server', () => {
		expect(errorText('vi', new ApiError('conflict', 'A file named "a.png" exists already.'))).toBe(vi.errors.conflict);
	});

	it.each(LOCALES)('shows the reason of a refusal unchanged in %s: the application wrote it for its users', (locale) => {
		expect(errorText(locale, new ApiError('refused', 'Trang chủ cần tệp này. <b>{name}</b>'))).toBe('Trang chủ cần tệp này. <b>{name}</b>');
	});

	it.each(LOCALES)('has a text in %s for a refusal without a reason', (locale) => {
		expect(errorText(locale, new ApiError('refused', ''))).toBe((locale === 'en' ? en : vi).errors.refused);
	});

	it.each(LOCALES)('says the server has a problem for an unknown code in %s', (locale) => {
		expect(errorText(locale, new ApiError('something_new', ''))).toBe(locale === 'en' ? en.errors.server : vi.errors.server);
	});

	it('does not take a name of the object prototype for a code', () => {
		for (const locale of LOCALES) {
			for (const code of ['constructor', 'toString', 'hasOwnProperty']) {
				expect(errorText(locale, new ApiError(code, '')), `${locale} ${code}`).toBe(locale === 'en' ? en.errors.server : vi.errors.server);
			}
		}
	});
});

describe('sizeText', () => {
	it.each([
		['en', 0, '0 byte'],
		['en', 999, '999 byte'],
		['en', 1024, '1 kB'],
		['en', 1000, '1 kB'],
		['en', 150 * 1024, '150 kB'],
		['en', 1.5 * 1024 * 1024, '1.5 MB'],
		['en', 20 * 1024 * 1024, '20 MB'],
		['en', 2 * 1024 ** 3, '2 GB'],
		['en', 5000 * 1024 ** 3, '5,000 GB'],
	] as [Locale, number, string][])('writes %s %d as %s', (locale, bytes, expected) => {
		expect(sizeText(locale, bytes)).toBe(expected);
	});

	it('writes the decimal sign of Vietnamese', () => {
		expect(sizeText('vi', 1.5 * 1024 * 1024)).toBe('1,5 MB');
	});
});

describe('tooLargeText', () => {
	it('names the limit', () => {
		expect(tooLargeText('en', 5 * 1024 * 1024)).toBe('The file is too large. The limit is 5 MB.');
		expect(tooLargeText('vi', 5 * 1024 * 1024)).toBe(vi.errors.too_large_limit.replace('{limit}', '5 MB'));
	});
});

describe('dateText', () => {
	const seconds = Date.UTC(2026, 5, 15, 12, 30) / 1000;

	it('writes the date and the time, in the order of the language', () => {
		expect(dateText('en', seconds)).toMatch(/15 Jun 2026/);
		expect(dateText('vi', seconds)).toMatch(/2026/);
		expect(dateText('vi', seconds)).not.toBe(dateText('en', seconds));
	});

	it('takes seconds, not milliseconds', () => {
		expect(dateText('en', 0)).toMatch(/1 Jan 1970/);
	});
});
