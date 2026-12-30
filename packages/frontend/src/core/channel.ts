/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { MediaFile, PickerRequest } from './types';

/** What the picker and the screens in its frame say to each other, on one site only. */
export type FromScreens = { type: 'ready' } | { type: 'chosen'; files: MediaFile[] } | { type: 'closed' };
export type FromPicker = { type: 'open'; request: PickerRequest };

const SOURCE = 'blockberg-media';

export function say(target: Window, message: FromScreens | FromPicker): void {
	// A copy without proxies: a reactive object of Vue can't be sent.
	target.postMessage({ source: SOURCE, ...JSON.parse(JSON.stringify(message)) }, window.location.origin);
}

/** Null for a message that is not ours: from another site, another window, or another script. */
export function heard<T extends FromScreens | FromPicker>(event: MessageEvent, from: Window | null): T | null {
	const data: unknown = event.data;
	if (event.origin !== window.location.origin || from === null || event.source !== from) {
		return null;
	}

	return typeof data === 'object' && data !== null && (data as { source?: unknown }).source === SOURCE ? (data as T) : null;
}
