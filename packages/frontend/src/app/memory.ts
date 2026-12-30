/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

const PREFIX = 'blockberg-media:';

/** Small preferences in the browser. It may refuse to keep them, which is no reason to stop. */
export function remembered(name: string): string | null {
	try {
		return window.localStorage.getItem(PREFIX + name);
	} catch {
		return null;
	}
}

export function remember(name: string, value: string): void {
	try {
		window.localStorage.setItem(PREFIX + name, value);
	} catch {
		// Private windows and full storage: the preference lasts until the page is closed.
	}
}
