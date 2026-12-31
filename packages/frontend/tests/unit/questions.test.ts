/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { goOnText, useQuestions } from '../../src/app/questions';
import { ApiError } from '../../src/core/api';
import { text, type TextKey } from '../../src/core/i18n';
import type { Question } from '../../src/core/types';

const question = (button: string | null, words = 'Sure?'): Question => ({ text: words, lines: [], button });
const hidden: Question = { text: 'x', lines: [], button: null, code: 'hidden_files', count: 2 };
const toConfirm = (...questions: Question[]): ApiError => new ApiError('needs_confirmation', '', questions);

describe('goOnText', () => {
	const t = (key: TextKey): string => text('vi', key);

	it.each([
		['its own words with one question', [question('Vẫn xoá')], 'Vẫn xoá'],
		['the words of the library when one question has none', [question(null)], 'Vẫn tiếp tục'],
		['the words of the library for its own question', [hidden], 'Vẫn tiếp tục'],
		['the words of the library with several questions', [question('Vẫn xoá'), question('Cứ xoá')], 'Vẫn tiếp tục'],
		['the words of the library when only one of several has its own', [question('Vẫn xoá'), hidden], 'Vẫn tiếp tục'],
	] as [string, Question[], string][])('is %s', (_name, questions, expected) => {
		expect(goOnText(questions, t)).toBe(expected);
	});
});

describe('useQuestions', () => {
	beforeEach(() => {
		vi.useFakeTimers();
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it('starts without a question', () => {
		const { questions, isHeld } = useQuestions();

		expect([questions.value, isHeld.value]).toEqual([[], false]);
	});

	it('shows the questions and holds the button for half a second', () => {
		const { questions, isHeld, ask } = useQuestions();

		expect(ask(toConfirm(question('Yes'), hidden))).toBe(true);

		expect(questions.value).toEqual([question('Yes'), hidden]);
		expect(isHeld.value).toBe(true);
		vi.advanceTimersByTime(499);
		expect(isHeld.value).toBe(true);
		vi.advanceTimersByTime(1);
		expect(isHeld.value).toBe(false);
	});

	it('holds the button for the whole time again when another question follows', () => {
		const { isHeld, ask } = useQuestions();
		ask(toConfirm(question(null)));
		vi.advanceTimersByTime(400);

		ask(toConfirm(question(null, 'And this?')));

		vi.advanceTimersByTime(400);
		expect(isHeld.value).toBe(true);
		vi.advanceTimersByTime(100);
		expect(isHeld.value).toBe(false);
	});

	it.each([
		['an error of the API', new ApiError('conflict', 'x')],
		['a refusal', new ApiError('refused', 'x')],
		['another error', new TypeError('x')],
		['nothing', undefined],
	])('takes the old question away after %s, and holds nothing', (_name, error) => {
		const { questions, isHeld, ask } = useQuestions();
		ask(toConfirm(question(null)));
		vi.advanceTimersByTime(500);

		expect(ask(error)).toBe(false);

		expect([questions.value, isHeld.value]).toEqual([[], false]);
	});
});
