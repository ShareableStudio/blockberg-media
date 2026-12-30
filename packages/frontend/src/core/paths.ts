/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

export function parentOf(path: string): string {
	return path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : '';
}

export function nameOf(path: string): string {
	return path.slice(path.lastIndexOf('/') + 1);
}

export function isWithin(path: string, folder: string): boolean {
	return folder === '' || path === folder || path.startsWith(folder + '/');
}

/** `a/b/c` gives `a`, `a/b`, `a/b/c`. */
export function stepsTo(path: string): string[] {
	const parts = path === '' ? [] : path.split('/');

	return parts.map((_, index) => parts.slice(0, index + 1).join('/'));
}
