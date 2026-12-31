/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { ApiError } from '../core/api';
import type { Question } from '../core/types';
import type { Context } from './context';

/** What the user has to confirm, or nothing when it is an error like any other. */
export function questionsOf(error: unknown): Question[] {
	return error instanceof ApiError ? error.questions : [];
}

/** A question may bring its own words for the button, but they fit only that question. */
export function goOnText(questions: Question[], t: Context['t']): string {
	return (questions.length === 1 ? questions[0]?.button : null) ?? t('goOn');
}
