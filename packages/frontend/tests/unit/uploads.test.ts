/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { describe, expect, it, vi } from 'vitest';
import type { Api } from '../../src/core/api';
import { refusalOf, Uploads } from '../../src/core/uploads';
import type { MediaFile, Settings } from '../../src/core/types';
import { deferred, file } from './support/media';

type Upload = (folder: string, file: File, onProgress: (percent: number) => void) => Promise<MediaFile>;

function setup(upload: Upload) {
	const finished = vi.fn<(folder: string, files: MediaFile[]) => void>();
	const api = { upload: vi.fn(upload) } as unknown as Api & { upload: ReturnType<typeof vi.fn<Upload>> };

	return { uploads: new Uploads(api, finished), api, finished };
}

const named = (name: string): File => new File(['x'], name);

describe('Uploads', () => {
	it('sends the files one after the other in the order they were added', async () => {
		const order: string[] = [];
		const { uploads, finished } = setup(async (folder, sent) => {
			order.push(`start ${sent.name}`);
			await Promise.resolve();
			order.push(`end ${sent.name}`);

			return file(`${folder}/${sent.name}`);
		});

		await uploads.add('a', [named('1.png'), named('2.png'), named('3.png')]);

		expect(order).toEqual(['start 1.png', 'end 1.png', 'start 2.png', 'end 2.png', 'start 3.png', 'end 3.png']);
		expect(uploads.done).toBe(3);
		expect(uploads.failed).toEqual([]);
		expect(uploads.active).toBe(false);
		expect(uploads.current).toBe('');
		expect(finished).toHaveBeenCalledTimes(1);
		expect(finished).toHaveBeenCalledWith('a', [file('a/1.png'), file('a/2.png'), file('a/3.png')]);
	});

	it('shows the file that is sent, how many wait, and the progress', async () => {
		const first = deferred<MediaFile>();
		let report: (percent: number) => void = () => undefined;
		const { uploads } = setup((_folder, sent, onProgress) => {
			report = onProgress;

			return sent.name === '1.png' ? first.promise : Promise.resolve(file(sent.name));
		});

		const running = uploads.add('', [named('1.png'), named('2.png'), named('3.png')]);

		expect(uploads.active).toBe(true);
		expect(uploads.current).toBe('1.png');
		expect(uploads.waiting).toBe(2);
		expect(uploads.percent).toBe(0);
		report(40);
		expect(uploads.percent).toBe(40);
		first.resolve(file('1.png'));
		await running;
		expect(uploads.waiting).toBe(0);
	});

	it('goes on after a file failed and says which, and why', async () => {
		const refused = new Error('no');
		const { uploads, finished } = setup(async (_folder, sent) => {
			if (sent.name === '2.png') {
				throw refused;
			}

			return file(sent.name);
		});

		await uploads.add('', [named('1.png'), named('2.png'), named('3.png')]);

		expect(uploads.done).toBe(2);
		expect(uploads.failed).toEqual([{ name: '2.png', reason: refused }]);
		expect(finished).toHaveBeenCalledWith('', [file('1.png'), file('3.png')]);
	});

	it('does not say it is finished when every file failed', async () => {
		const { uploads, finished } = setup(() => Promise.reject(new Error('no')));

		await uploads.add('', [named('1.png'), named('2.png')]);

		expect(uploads.done).toBe(0);
		expect(uploads.failed.map(({ name }) => name)).toEqual(['1.png', '2.png']);
		expect(finished).not.toHaveBeenCalled();
		expect(uploads.active).toBe(false);
	});

	it('does nothing for no files', async () => {
		const { uploads, api, finished } = setup(() => Promise.resolve(file('x.png')));

		await uploads.add('', []);

		expect(api.upload).not.toHaveBeenCalled();
		expect(finished).not.toHaveBeenCalled();
	});

	it('takes files added while it works into the same run and does not count again from zero', async () => {
		const first = deferred<MediaFile>();
		const { uploads, api, finished } = setup((_folder, sent) => (sent.name === '1.png' ? first.promise : Promise.resolve(file(sent.name))));

		const one = uploads.add('', [named('1.png')]);
		const two = uploads.add('', [named('2.png')]);
		expect(uploads.waiting).toBe(1);
		first.resolve(file('1.png'));
		await Promise.all([one, two]);

		expect(api.upload).toHaveBeenCalledTimes(2);
		expect(uploads.done).toBe(2);
		expect(finished).toHaveBeenCalledTimes(1);
		expect(finished.mock.calls[0]?.[1].map(({ id }) => id)).toEqual(['1.png', '2.png']);
	});

	it('keeps the failures of the run when more files are added to it', async () => {
		const first = deferred<MediaFile>();
		const { uploads } = setup((_folder, sent) => (sent.name === '1.png' ? first.promise : Promise.resolve(file(sent.name))));

		const one = uploads.add('', [named('1.png')]);
		uploads.fail('0.png', new Error('refused before'));
		const two = uploads.add('', [named('2.png')]);
		first.reject(new Error('lost'));
		await Promise.all([one, two]);

		expect(uploads.failed.map(({ name }) => name)).toEqual(['0.png', '1.png']);
		expect(uploads.done).toBe(1);
	});

	it('starts to count again from zero in a new run', async () => {
		const { uploads, finished } = setup(async (_folder, sent) => {
			if (sent.name === 'bad.png') {
				throw new Error('no');
			}

			return file(sent.name);
		});
		await uploads.add('', [named('1.png'), named('bad.png')]);

		await uploads.add('b', [named('2.png')]);

		expect(uploads.done).toBe(1);
		expect(uploads.failed).toEqual([]);
		expect(finished).toHaveBeenLastCalledWith('b', [file('2.png')]);
	});

	it('tells each folder once, with its own files, when it is finished', async () => {
		const { uploads, finished } = setup(async (folder, sent) => file(`${folder}/${sent.name}`));

		await Promise.all([uploads.add('a', [named('1.png')]), uploads.add('b', [named('2.png')]), uploads.add('a', [named('3.png')])]);

		expect(finished.mock.calls).toEqual([
			['a', [file('a/1.png'), file('a/3.png')]],
			['b', [file('b/2.png')]],
		]);
	});

	it('tells nothing of a folder whose files all failed', async () => {
		const { uploads, finished } = setup(async (folder, sent) => {
			if (folder === 'b') {
				throw new Error('no');
			}

			return file(`${folder}/${sent.name}`);
		});

		await Promise.all([uploads.add('a', [named('1.png')]), uploads.add('b', [named('2.png'), named('3.png')])]);

		expect(finished.mock.calls).toEqual([['a', [file('a/1.png')]]]);
		expect(uploads.failed.map(({ name }) => name)).toEqual(['2.png', '3.png']);
	});

	it('sends each file to the folder it was added for', async () => {
		const { uploads, api } = setup(async (folder, sent) => file(`${folder}/${sent.name}`));

		await Promise.all([uploads.add('a', [named('1.png')]), uploads.add('b', [named('2.png')])]);

		expect(api.upload.mock.calls.map(([folder]) => folder)).toEqual(['a', 'b']);
	});

	it('forgets a refusal that was added by hand and the count when dismissed', async () => {
		const { uploads } = setup(async (_folder, sent) => file(sent.name));
		await uploads.add('', [named('1.png')]);
		uploads.fail('x.exe', 'file_type');
		expect(uploads.failed).toEqual([{ name: 'x.exe', reason: 'file_type' }]);

		uploads.dismiss();

		expect(uploads.done).toBe(0);
		expect(uploads.failed).toEqual([]);
	});
});

const SETTINGS: Settings = {
	types: { image: ['jpg', 'png', 'gif'], video: ['mp4'], document: ['pdf'] },
	editable: [],
	maxBytes: 1000,
	uploadFromUrl: false,
	slugNames: false,
	csrfToken: '',
};

function sized(name: string, size: number, type = ''): File {
	const sizedFile = new File(['x'], name, { type });
	Object.defineProperty(sizedFile, 'size', { value: size });

	return sizedFile;
}

describe('refusalOf', () => {
	it('allows a known type that is small enough', () => {
		expect(refusalOf(sized('cat.png', 10), SETTINGS, [])).toBeNull();
	});

	it('allows an extension in any case', () => {
		expect(refusalOf(sized('CAT.PNG', 10), SETTINGS, [])).toBeNull();
	});

	it.each(['run.exe', 'page.php', 'cat.png.php', 'README', 'archive', '.hidden', 'noext.', 'cat.svg'])('refuses the type of %s', (name) => {
		expect(refusalOf(sized(name, 10), SETTINGS, [])).toBe('file_type');
	});

	it('allows the name of a file that is only an extension, as the server decides on the rest', () => {
		expect(refusalOf(sized('.png', 10), SETTINGS, [])).toBeNull();
	});

	it('allows a file of the size of the limit and refuses one byte more', () => {
		expect(refusalOf(sized('cat.png', 1000), SETTINGS, [])).toBeNull();
		expect(refusalOf(sized('cat.png', 1001), SETTINGS, [])).toBe('too_large');
	});

	it('names the type first when a file is wrong in both', () => {
		expect(refusalOf(sized('run.exe', 5000), SETTINGS, [])).toBe('file_type');
	});

	it('allows only the kinds that were asked for', () => {
		expect(refusalOf(sized('cat.png', 10), SETTINGS, ['image'])).toBeNull();
		expect(refusalOf(sized('movie.mp4', 10), SETTINGS, ['image'])).toBe('file_type');
		expect(refusalOf(sized('movie.mp4', 10), SETTINGS, ['image', 'video'])).toBeNull();
	});

	it('allows a file whose MIME type was asked for', () => {
		expect(refusalOf(sized('cat.png', 10, 'image/png'), SETTINGS, ['image/png'])).toBeNull();
		expect(refusalOf(sized('cat.jpg', 10, 'image/jpeg'), SETTINGS, ['image/png'])).toBe('file_type');
	});

	it('still refuses a kind that the server does not allow at all', () => {
		expect(refusalOf(sized('song.mp3', 10), SETTINGS, ['audio'])).toBe('file_type');
	});

	it('still refuses a large file of a kind that was asked for', () => {
		expect(refusalOf(sized('cat.png', 5000), SETTINGS, ['image'])).toBe('too_large');
	});
});
