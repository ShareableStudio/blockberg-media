/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { MediaFile, MediaFolder } from '../../../src/core/types';

export function file(id: string, extra: Partial<MediaFile> = {}): MediaFile {
	const name = id.slice(id.lastIndexOf('/') + 1);

	return {
		id,
		url: '/uploads/' + id,
		alt: '',
		width: 10,
		height: 10,
		mime: 'image/png',
		name,
		size: 100,
		caption: '',
		type: 'image',
		modified: 1,
		...extra,
	};
}

export function folder(id: string): MediaFolder {
	return { id, name: id.slice(id.lastIndexOf('/') + 1), modified: 1 };
}

/** A promise that is settled by the test, to answer a request later than a newer one. */
export function deferred<T>(): { promise: Promise<T>; resolve: (value: T) => void; reject: (reason: unknown) => void } {
	let resolve!: (value: T) => void;
	let reject!: (reason: unknown) => void;
	const promise = new Promise<T>((done, fail) => {
		resolve = done;
		reject = fail;
	});

	return { promise, resolve, reject };
}
