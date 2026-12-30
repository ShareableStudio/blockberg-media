/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

/** jsdom has no modal dialog. This one opens, closes, and sends the "close" event the way a browser does. */
export function stubDialog(): void {
	HTMLDialogElement.prototype.showModal = function (this: HTMLDialogElement): void {
		this.setAttribute('open', '');
	};
	HTMLDialogElement.prototype.close = function (this: HTMLDialogElement): void {
		if (this.hasAttribute('open')) {
			this.removeAttribute('open');
			this.dispatchEvent(new Event('close'));
		}
	};
}
