/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import en from '../../lang/en.json';
import vi from '../../lang/vi.json';
import { ApiError } from './api';

export type Locale = 'en' | 'vi';
export type TextKey = Exclude<keyof typeof en, 'errors'>;

const TEXTS: Record<Locale, typeof en> = { en, vi };

export function isLocale(value: unknown): value is Locale {
	return value === 'en' || value === 'vi';
}

export function text(locale: Locale, key: TextKey, values: Record<string, string | number> = {}): string {
	return fill(TEXTS[locale][key], values);
}

/**
 * The server explains itself in English only, so its own words are shown to English readers alone. The reason of a
 * refusal comes from the application, in the language of its users.
 */
export function errorText(locale: Locale, error: unknown): string {
	const { errors } = TEXTS[locale];
	if (!(error instanceof ApiError)) {
		return errors.server;
	}
	if ((locale === 'en' || error.code === 'refused') && error.message !== '') {
		return error.message;
	}

	return Object.hasOwn(errors, error.code) ? errors[error.code as keyof typeof errors] : errors.server;
}

export function tooLargeText(locale: Locale, bytes: number): string {
	return fill(TEXTS[locale].errors.too_large_limit, { limit: sizeText(locale, bytes) });
}

export function sizeText(locale: Locale, bytes: number): string {
	const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];
	let value = bytes;
	let unit = 0;
	while (value >= 1000 && unit < units.length - 1) {
		value /= 1024;
		unit++;
	}

	return new Intl.NumberFormat(locale, {
		style: 'unit',
		unit: units[unit],
		maximumFractionDigits: value < 10 && unit > 1 ? 1 : 0,
	}).format(value);
}

export function dateText(locale: Locale, seconds: number): string {
	return new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : 'vi-VN', { dateStyle: 'medium', timeStyle: 'short' }).format(
		seconds * 1000,
	);
}

function fill(pattern: string, values: Record<string, string | number>): string {
	return pattern.replace(/\{(\w+)\}/g, (whole, name: string) => String(values[name] ?? whole));
}
