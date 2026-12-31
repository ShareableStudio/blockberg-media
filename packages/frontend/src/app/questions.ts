/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { ref, type Ref } from 'vue';
import { ApiError } from '../core/api';
import type { Question } from '../core/types';
import type { Context } from './context';

const HOLD_MS = 500;

/** What the user has to confirm now. */
export function useQuestions(): { questions: Ref<Question[]>; isHeld: Ref<boolean>; ask: (error: unknown) => boolean } {
	const questions = ref<Question[]>([]);
	/** The button to go on waits: the second click of a double-click would confirm what nobody read. */
	const isHeld = ref(false);
	let timer = 0;

	return {
		questions,
		isHeld,
		/** False when it is an error like any other. */
		ask: (error) => {
			questions.value = error instanceof ApiError ? error.questions : [];
			if (questions.value.length === 0) {
				return false;
			}
			window.clearTimeout(timer);
			isHeld.value = true;
			timer = window.setTimeout(() => (isHeld.value = false), HOLD_MS);

			return true;
		},
	};
}

/** A question may bring its own words for the button, but they fit only that question. */
export function goOnText(questions: Question[], t: Context['t']): string {
	return (questions.length === 1 ? questions[0]?.button : null) ?? t('goOn');
}
