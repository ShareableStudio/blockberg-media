/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

/** The clipboard API exists on https only; a project on http://192.168… needs the old way. */
export async function copyText(value: string): Promise<boolean> {
	if (window.isSecureContext) {
		try {
			await navigator.clipboard.writeText(value);

			return true;
		} catch {
			// Refused, for example by a policy of the page around: try the old way.
		}
	}

	const field = document.createElement('textarea');
	const focused = document.activeElement;
	field.value = value;
	field.className = 'offscreen';
	document.body.append(field);
	field.select();
	const copied = document.execCommand('copy');
	field.remove();
	if (focused instanceof HTMLElement) {
		focused.focus();
	}

	return copied;
}
