/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, type Api } from '../../src/core/api';
import { Library } from '../../src/core/library';
import type { FolderPage, ImageChange, MediaFile, Settings } from '../../src/core/types';
import { deferred, file, folder } from './support/media';

const SETTINGS: Settings = { types: {}, editable: ['image/png'], maxBytes: 1000, uploadFromUrl: false, slugNames: false, csrfToken: 't' };

function page(files: MediaFile[], extra: Partial<FolderPage> = {}): FolderPage {
	return { folder: '', can: ['View', 'Upload'], folders: [], files, total: files.length, page: 1, pages: 1, ...extra };
}

class FakeApi {
	settings = vi.fn<Api['settings']>(() => Promise.resolve(SETTINGS));
	items = vi.fn<Api['items']>(() => Promise.resolve(page([])));
	createFolder = vi.fn<Api['createFolder']>((_folder, name) => Promise.resolve(folder(name)));
	rename = vi.fn<Api['rename']>((_path, name) => Promise.resolve(file(name)));
	move = vi.fn<Api['move']>(() => Promise.resolve({ moved: [] }));
	copy = vi.fn<Api['copy']>(() => Promise.resolve({}));
	delete = vi.fn<Api['delete']>((paths) => Promise.resolve({ deleted: paths }));
	saveDetails = vi.fn<Api['saveDetails']>((path, alt, caption) => Promise.resolve(file(path, { alt, caption })));
	editImage = vi.fn<Api['editImage']>((path) => Promise.resolve(file(path, { modified: 2 })));
}

let api: FakeApi;

function library(types: string[] = []): Library {
	return new Library(api as unknown as Api, types);
}

function lastItems(): Record<string, string | number> {
	return api.items.mock.lastCall?.[0] ?? {};
}

const ids = (files: MediaFile[]): string[] => files.map(({ id }) => id);

beforeEach(() => {
	api = new FakeApi();
});

describe('start', () => {
	it('reads the settings, then the folder', async () => {
		api.items.mockResolvedValue(page([file('a.png')], { can: ['View'], folders: [folder('sub')], total: 7, pages: 2 }));
		const shown = library();

		await shown.start('');

		expect(shown.settings).toEqual(SETTINGS);
		expect(ids(shown.files)).toEqual(['a.png']);
		expect(shown.folders).toEqual([folder('sub')]);
		expect(shown.can).toEqual(['View']);
		expect([shown.total, shown.page, shown.pages]).toEqual([7, 1, 2]);
		expect(shown.loading).toBe(false);
		expect(shown.failure).toBeNull();
	});

	it('opens the folder it is asked for', async () => {
		const shown = library();

		await shown.start('a/b');

		expect(shown.folder).toBe('a/b');
		expect(lastItems().folder).toBe('a/b');
	});

	it('stops with the failure when the settings can not be read, and asks for no files', async () => {
		const refused = new ApiError('access_denied', '');
		api.settings.mockRejectedValue(refused);
		const shown = library();

		await shown.start('');

		expect(shown.failure).toBe(refused);
		expect(shown.loading).toBe(false);
		expect(api.items).not.toHaveBeenCalled();
		expect(shown.settings).toBeNull();
	});

	it('opens the top folder when the folder that was asked for is gone', async () => {
		api.items.mockRejectedValueOnce(new ApiError('not_found', '')).mockResolvedValueOnce(page([file('a.png')]));
		const shown = library();

		await shown.start('gone');

		expect(shown.folder).toBe('');
		expect(lastItems().folder).toBe('');
		expect(shown.failure).toBeNull();
		expect(ids(shown.files)).toEqual(['a.png']);
	});

	it('keeps the failure when the top folder fails as well', async () => {
		const failure = new ApiError('server', '');
		api.items.mockRejectedValue(failure);
		const shown = library();

		await shown.start('');

		expect(shown.failure).toBe(failure);
		expect(api.items).toHaveBeenCalledTimes(1);
	});
});

describe('asking for files', () => {
	it('asks with the search, the sort and the page', async () => {
		const shown = library();
		await shown.start('a');
		shown.search = 'cat';
		shown.sort = 'largest';

		await shown.load(3);

		expect(lastItems()).toEqual({ folder: 'a', search: 'cat', type: '', page: 3, sort: 'size', descending: '1' });
	});

	it.each([
		['newest', { sort: 'modified', descending: '1' }],
		['name', { sort: 'name' }],
		['largest', { sort: 'size', descending: '1' }],
	] as const)('sorts by %s', async (sort, expected) => {
		const shown = library();
		await shown.start('');
		shown.sort = sort;

		await shown.load();

		expect(lastItems()).toMatchObject(expected);
		expect('descending' in lastItems()).toBe('descending' in expected);
	});

	it('asks for the types the picker allows, as one list', async () => {
		const shown = library(['image', 'video']);

		await shown.start('');

		expect(lastItems().type).toBe('image,video');
	});

	it('asks for the kind of the filter instead of the types that are allowed', async () => {
		const shown = library(['image', 'video']);
		await shown.start('');
		shown.kind = 'video';

		await shown.load();

		expect(lastItems().type).toBe('video');
	});

	it('shows only the newest answer when an older one comes late', async () => {
		const shown = library();
		await shown.start('');
		const old = deferred<FolderPage>();
		const recent = deferred<FolderPage>();
		api.items.mockReturnValueOnce(old.promise).mockReturnValueOnce(recent.promise);

		shown.search = 'ca';
		const first = shown.load();
		shown.search = 'cat';
		const second = shown.load();
		recent.resolve(page([file('cat.png')]));
		await second;
		old.resolve(page([file('car.png'), file('cap.png')]));
		await first;

		expect(ids(shown.files)).toEqual(['cat.png']);
		expect(shown.loading).toBe(false);
	});

	it('is still loading while only an old answer has come', async () => {
		const shown = library();
		await shown.start('');
		const old = deferred<FolderPage>();
		const recent = deferred<FolderPage>();
		api.items.mockReturnValueOnce(old.promise).mockReturnValueOnce(recent.promise);

		const first = shown.load();
		const second = shown.load();
		old.resolve(page([file('old.png')]));
		await first;

		expect(shown.loading).toBe(true);
		expect(shown.files).toEqual([]);
		recent.resolve(page([file('new.png')]));
		await second;
		expect(shown.loading).toBe(false);
	});

	it('ignores the failure of an older request', async () => {
		const shown = library();
		await shown.start('');
		const old = deferred<FolderPage>();
		api.items.mockReturnValueOnce(old.promise).mockResolvedValueOnce(page([file('new.png')]));

		const first = shown.load();
		await shown.load();
		old.reject(new ApiError('network', ''));
		await first;

		expect(shown.failure).toBeNull();
		expect(ids(shown.files)).toEqual(['new.png']);
	});

	it('shows the failure of the newest request and stops loading', async () => {
		const shown = library();
		await shown.start('');
		const failure = new ApiError('network', '');
		api.items.mockRejectedValueOnce(failure);

		await shown.load();

		expect(shown.failure).toBe(failure);
		expect(shown.loading).toBe(false);
	});

	it('clears an old failure when the next request works', async () => {
		const shown = library();
		await shown.start('');
		api.items.mockRejectedValueOnce(new ApiError('network', ''));
		await shown.load();

		await shown.load();

		expect(shown.failure).toBeNull();
	});

	it('empties the list, the search and the choice when a folder is opened', async () => {
		const shown = library();
		api.items.mockResolvedValueOnce(page([file('a.png')]));
		await shown.start('');
		shown.search = 'x';
		shown.choose(file('a.png'));
		const next = deferred<FolderPage>();
		api.items.mockReturnValueOnce(next.promise);

		const opening = shown.open('sub');

		expect(shown.files).toEqual([]);
		expect(shown.chosen).toEqual([]);
		expect(shown.search).toBe('');
		expect(shown.folder).toBe('sub');
		next.resolve(page([file('sub/b.png')]));
		await opening;
		expect(lastItems()).toMatchObject({ folder: 'sub', search: '' });
		expect(ids(shown.files)).toEqual(['sub/b.png']);
	});
});

describe('paging', () => {
	it('adds the next page to the list', async () => {
		const shown = library();
		api.items.mockResolvedValueOnce(page([file('1'), file('2')], { pages: 2, total: 4 }));
		await shown.start('');
		api.items.mockResolvedValueOnce(page([file('3'), file('4')], { page: 2, pages: 2, total: 4 }));

		await shown.load(2);

		expect(ids(shown.files)).toEqual(['1', '2', '3', '4']);
		expect(shown.page).toBe(2);
		expect(lastItems().page).toBe(2);
	});

	it('shows no file twice when the pages overlap, and keeps the newer one', async () => {
		const shown = library();
		api.items.mockResolvedValueOnce(page([file('1'), file('2')], { pages: 2 }));
		await shown.start('');
		api.items.mockResolvedValueOnce(page([file('2', { alt: 'newer' }), file('3')], { page: 2, pages: 2 }));

		await shown.load(2);

		expect(ids(shown.files)).toEqual(['1', '2', '3']);
		expect(shown.files[1]?.alt).toBe('newer');
	});

	it('starts again from the first page when it is asked for', async () => {
		const shown = library();
		api.items.mockResolvedValueOnce(page([file('1')], { pages: 2 }));
		await shown.start('');
		api.items.mockResolvedValueOnce(page([file('2')], { page: 2, pages: 2 }));
		await shown.load(2);
		api.items.mockResolvedValueOnce(page([file('1'), file('9')], { page: 1, pages: 2 }));

		await shown.load();

		expect(ids(shown.files)).toEqual(['1', '9']);
	});

	it('is not mixed up by a page that comes after a newer first page', async () => {
		const shown = library();
		await shown.start('');
		const second = deferred<FolderPage>();
		api.items.mockReturnValueOnce(second.promise).mockResolvedValueOnce(page([file('fresh')]));

		const late = shown.load(2);
		await shown.load();
		second.resolve(page([file('page2')], { page: 2 }));
		await late;

		expect(ids(shown.files)).toEqual(['fresh']);
		expect(shown.page).toBe(1);
	});
});

describe('choosing', () => {
	const three = [file('1'), file('2'), file('3'), file('4'), file('5')];

	async function shown(): Promise<Library> {
		api.items.mockResolvedValue(page(three));
		const result = library();
		await result.start('');

		return result;
	}

	it('chooses one file and no other', async () => {
		const files = await shown();
		files.choose(three[0] as MediaFile);

		files.choose(three[2] as MediaFile);

		expect(ids(files.chosen)).toEqual(['3']);
		expect(files.isChosen(three[2] as MediaFile)).toBe(true);
		expect(files.isChosen(three[0] as MediaFile)).toBe(false);
	});

	it('adds a file and takes it away again', async () => {
		const files = await shown();

		files.toggle(three[0] as MediaFile);
		files.toggle(three[3] as MediaFile);
		expect(ids(files.chosen)).toEqual(['1', '4']);
		files.toggle(three[0] as MediaFile);

		expect(ids(files.chosen)).toEqual(['4']);
	});

	it('chooses the range from the last chosen file forward', async () => {
		const files = await shown();
		files.choose(three[1] as MediaFile);

		files.chooseRange(three[3] as MediaFile);

		expect(ids(files.chosen)).toEqual(['2', '3', '4']);
	});

	it('chooses the range backward', async () => {
		const files = await shown();
		files.choose(three[3] as MediaFile);

		files.chooseRange(three[1] as MediaFile);

		expect(ids(files.chosen)).toEqual(['4', '2', '3']);
	});

	it('keeps the files chosen before, and none twice', async () => {
		const files = await shown();
		files.choose(three[0] as MediaFile);
		files.toggle(three[2] as MediaFile);

		files.chooseRange(three[4] as MediaFile);

		expect(ids(files.chosen).sort()).toEqual(['1', '3', '4', '5']);
		expect(new Set(ids(files.chosen)).size).toBe(files.chosen.length);
	});

	it('chooses only that file when nothing is chosen yet', async () => {
		const files = await shown();

		files.chooseRange(three[3] as MediaFile);

		expect(ids(files.chosen)).toEqual(['4']);
	});

	it('chooses only that file when the last chosen file is no longer in the list', async () => {
		const files = await shown();
		files.choose(file('gone'));

		files.chooseRange(three[3] as MediaFile);

		expect(ids(files.chosen)).toEqual(['4']);
	});

	it('clears the choice', async () => {
		const files = await shown();
		files.choose(three[0] as MediaFile);

		files.clear();

		expect(files.chosen).toEqual([]);
	});

	it('takes the new version of a chosen file when the list is read again, and keeps a file that is not on the page', async () => {
		const files = await shown();
		files.toggle(three[0] as MediaFile);
		files.toggle(file('on-page-2'));
		api.items.mockResolvedValueOnce(page([file('1', { alt: 'edited' }), file('2')]));

		await files.load();

		expect(files.chosen.map(({ id, alt }) => [id, alt])).toEqual([['1', 'edited'], ['on-page-2', '']]);
	});
});

describe('changes', () => {
	async function shown(files: MediaFile[] = [file('a.png'), file('b.png'), file('sub/c.png')]): Promise<Library> {
		api.items.mockResolvedValue(page(files, { folders: [folder('sub')] }));
		const result = library();
		await result.start('');

		return result;
	}

	it('creates a folder in the open folder, tells the tree and reads the list', async () => {
		const files = await shown();
		await files.open('a');
		const calls = api.items.mock.calls.length;

		await files.createFolder('new');

		expect(api.createFolder).toHaveBeenCalledWith('a', 'new');
		expect(files.foldersChanged).toBe(1);
		expect(api.items.mock.calls.length).toBe(calls + 1);
	});

	it('does not tell the tree when the folder could not be created', async () => {
		const files = await shown();
		api.createFolder.mockRejectedValueOnce(new ApiError('conflict', 'exists'));

		await expect(files.createFolder('sub')).rejects.toMatchObject({ code: 'conflict' });

		expect(files.foldersChanged).toBe(0);
	});

	it('renames a file, chooses it under the new name and reads the list', async () => {
		const files = await shown();
		const calls = api.items.mock.calls.length;
		api.rename.mockResolvedValueOnce(file('new.png'));

		await files.renameFile(file('a.png'), 'new.png');

		expect(api.rename).toHaveBeenCalledWith('a.png', 'new.png', false);
		expect(ids(files.chosen)).toEqual(['new.png']);
		expect(files.foldersChanged).toBe(0);
		expect(api.items.mock.calls.length).toBe(calls + 1);
	});

	it('renames a folder and tells the tree', async () => {
		const files = await shown();

		await files.renameFolder(folder('sub'), 'other');

		expect(api.rename).toHaveBeenCalledWith('sub', 'other', false);
		expect(files.foldersChanged).toBe(1);
	});

	it('does not tell the tree about a file that moved', async () => {
		const files = await shown();

		await files.move(['a.png'], 'sub');

		expect(api.move).toHaveBeenCalledWith(['a.png'], 'sub', false);
		expect(files.foldersChanged).toBe(0);
	});

	it('tells the tree about a folder that moved', async () => {
		const files = await shown();

		await files.move(['sub'], 'other');

		expect(files.foldersChanged).toBe(1);
	});

	it('tells the tree about a move of a file and a folder together', async () => {
		const files = await shown();

		await files.move(['a.png', 'sub'], 'other');

		expect(files.foldersChanged).toBe(1);
	});

	it('forgets a moved file in the choice, and keeps the others', async () => {
		const files = await shown();
		files.toggle(file('a.png'));
		files.toggle(file('b.png'));

		await files.move(['a.png'], 'sub');

		expect(ids(files.chosen)).toEqual(['b.png']);
	});

	it('forgets a file in a folder that was moved, but not one of a folder with a similar name', async () => {
		const files = await shown();
		files.toggle(file('sub/c.png'));
		files.toggle(file('subway/d.png'));
		files.toggle(file('sub'));

		await files.move(['sub'], 'other');

		expect(ids(files.chosen)).toEqual(['subway/d.png']);
	});

	it('forgets deleted files in the choice and reads the list', async () => {
		const files = await shown();
		files.toggle(file('a.png'));
		files.toggle(file('b.png'));
		const calls = api.items.mock.calls.length;

		await files.delete(['a.png', 'b.png']);

		expect(api.delete).toHaveBeenCalledWith(['a.png', 'b.png'], false);
		expect(files.chosen).toEqual([]);
		expect(files.foldersChanged).toBe(0);
		expect(api.items.mock.calls.length).toBe(calls + 1);
	});

	it('tells the tree about a deleted folder and forgets what was inside', async () => {
		const files = await shown();
		files.toggle(file('sub/c.png'));
		files.toggle(file('a.png'));

		await files.delete(['sub']);

		expect(files.foldersChanged).toBe(1);
		expect(ids(files.chosen)).toEqual(['a.png']);
	});

	it('keeps the choice when a delete is refused', async () => {
		const files = await shown();
		files.choose(file('a.png'));
		api.delete.mockRejectedValueOnce(new ApiError('access_denied', ''));

		await expect(files.delete(['a.png'])).rejects.toMatchObject({ code: 'access_denied' });

		expect(ids(files.chosen)).toEqual(['a.png']);
	});

	it('duplicates a file into its own folder', async () => {
		const files = await shown();
		const calls = api.items.mock.calls.length;

		await files.duplicate(file('sub/c.png'));

		expect(api.copy).toHaveBeenCalledWith(['sub/c.png'], 'sub');
		expect(api.items.mock.calls.length).toBe(calls + 1);
	});

	it('duplicates a file on the top into the top folder', async () => {
		const files = await shown();

		await files.duplicate(file('a.png'));

		expect(api.copy).toHaveBeenCalledWith(['a.png'], '');
	});

	it('replaces the saved file in the list and the choice without reading the list', async () => {
		const files = await shown();
		files.choose(file('a.png'));
		const calls = api.items.mock.calls.length;

		await files.saveDetails(file('a.png'), 'A cat', 'Mia');

		expect(files.files.find(({ id }) => id === 'a.png')).toMatchObject({ alt: 'A cat', caption: 'Mia' });
		expect(files.chosen[0]).toMatchObject({ alt: 'A cat', caption: 'Mia' });
		expect(files.files.find(({ id }) => id === 'b.png')?.alt).toBe('');
		expect(api.items.mock.calls.length).toBe(calls);
	});

	it('sends a second save only after the first was answered', async () => {
		const files = await shown();
		const first = deferred<MediaFile>();
		api.saveDetails.mockReturnValueOnce(first.promise);

		const saves = [files.saveDetails(file('a.png'), 'A cat', ''), files.saveDetails(file('a.png'), 'A cat', 'Mia')];
		await vi.waitFor(() => expect(api.saveDetails).toHaveBeenCalled());
		await new Promise((resolve) => setTimeout(resolve, 10));
		expect(api.saveDetails.mock.calls).toEqual([['a.png', 'A cat', '']]);

		first.resolve(file('a.png', { alt: 'A cat' }));
		await Promise.all(saves);
		expect(api.saveDetails.mock.calls).toEqual([['a.png', 'A cat', ''], ['a.png', 'A cat', 'Mia']]);
		expect(files.files.find(({ id }) => id === 'a.png')).toMatchObject({ alt: 'A cat', caption: 'Mia' });
	});

	it('sends the second save although the first failed, and tells of the failure', async () => {
		const files = await shown();
		const refused = new ApiError('access_denied', '');
		api.saveDetails.mockRejectedValueOnce(refused);

		const [first, second] = await Promise.allSettled([
			files.saveDetails(file('a.png'), 'A cat', ''),
			files.saveDetails(file('a.png'), 'A cat', 'Mia'),
		]);

		expect(first).toEqual({ status: 'rejected', reason: refused });
		expect(second?.status).toBe('fulfilled');
		expect(files.files.find(({ id }) => id === 'a.png')).toMatchObject({ alt: 'A cat', caption: 'Mia' });
	});

	it('chooses the edited picture and reads the list', async () => {
		const files = await shown();
		const change: ImageChange = { rotate: 90, flipHorizontal: false, flipVertical: false, crop: null, maxWidth: null, maxHeight: null, asCopy: true };
		api.editImage.mockResolvedValueOnce(file('a-copy.png'));

		await files.editImage(file('a.png'), change);

		expect(api.editImage).toHaveBeenCalledWith('a.png', change, false);
		expect(ids(files.chosen)).toEqual(['a-copy.png']);
	});

	const TURN: ImageChange = { rotate: 90, flipHorizontal: false, flipVertical: false, crop: null, maxWidth: null, maxHeight: null, asCopy: true };

	describe.each([
		['nothing', []],
		['the file itself', ['a.png']],
		['another file', ['b.png']],
	])('with %s chosen', (_name, chosen) => {
		it('chooses the renamed file', async () => {
			const files = await shown();
			files.chosen = chosen.map((id) => file(id));
			api.rename.mockResolvedValueOnce(file('new.png'));

			await files.renameFile(file('a.png'), 'new.png');

			expect(ids(files.chosen)).toEqual(['new.png']);
		});

		it('chooses the edited picture', async () => {
			const files = await shown();
			files.chosen = chosen.map((id) => file(id));
			api.editImage.mockResolvedValueOnce(file('a-copy.png'));

			await files.editImage(file('a.png'), TURN);

			expect(ids(files.chosen)).toEqual(['a-copy.png']);
		});
	});

	it('keeps a choice of two when another file is renamed', async () => {
		const files = await shown();
		files.chosen = [file('b.png'), file('sub/c.png')];
		api.rename.mockResolvedValueOnce(file('new.png'));

		await files.renameFile(file('a.png'), 'new.png');

		expect(ids(files.chosen)).toEqual(['b.png', 'sub/c.png']);
	});

	it('keeps a choice of three when another picture is edited', async () => {
		const files = await shown();
		files.chosen = [file('b.png'), file('sub/c.png'), file('d.png')];
		api.editImage.mockResolvedValueOnce(file('a-copy.png'));

		await files.editImage(file('a.png'), TURN);

		expect(ids(files.chosen)).toEqual(['b.png', 'sub/c.png', 'd.png']);
	});

	it('goes on asking for a file that is renamed or edited, and for no other', async () => {
		const files = await shown();
		files.chosen = [file('b.png'), file('sub/c.png')];
		files.asked = 'a.png';
		api.rename.mockResolvedValueOnce(file('new.png'));
		await files.renameFile(file('a.png'), 'new.png');
		expect(files.asked).toBe('new.png');

		api.editImage.mockResolvedValueOnce(file('new-2.png'));
		await files.editImage(file('new.png'), TURN);
		expect(files.asked).toBe('new-2.png');

		api.rename.mockResolvedValueOnce(file('bb.png'));
		await files.renameFile(file('b.png'), 'bb.png');
		expect(files.asked).toBe('new-2.png');
	});

	it('shows the new name before the list was read again', async () => {
		const files = await shown();
		api.rename.mockResolvedValueOnce(file('new.png'));
		const list = deferred<FolderPage>();
		api.items.mockReturnValueOnce(list.promise);

		const renaming = files.renameFile(file('a.png'), 'new.png');

		await vi.waitFor(() => expect(ids(files.files)).toEqual(['new.png', 'b.png', 'sub/c.png']));
		list.resolve(page([file('new.png')]));
		await renaming;
	});

	it('forgets the files in a renamed folder, but not one of a folder with a similar name', async () => {
		const files = await shown();
		files.chosen = [file('sub/c.png'), file('subway/d.png'), file('sub/deep/e.png'), file('a.png')];
		api.rename.mockResolvedValueOnce(folder('other'));

		await files.renameFolder(folder('sub'), 'other');

		expect(ids(files.chosen)).toEqual(['subway/d.png', 'a.png']);
	});

	it('keeps the choice when the rename of a folder is refused', async () => {
		const files = await shown();
		files.chosen = [file('sub/c.png')];
		api.rename.mockRejectedValueOnce(new ApiError('access_denied', ''));

		await expect(files.renameFolder(folder('sub'), 'other')).rejects.toMatchObject({ code: 'access_denied' });

		expect(ids(files.chosen)).toEqual(['sub/c.png']);
		expect(files.foldersChanged).toBe(0);
	});

	it('tells the API what the user confirmed', async () => {
		const files = await shown();
		const change: ImageChange = { rotate: 90, flipHorizontal: false, flipVertical: false, crop: null, maxWidth: null, maxHeight: null, asCopy: false };

		await files.renameFile(file('a.png'), 'new.png', true);
		await files.renameFolder(folder('sub'), 'other', true);
		await files.move(['a.png'], 'sub', true);
		await files.editImage(file('a.png'), change, true);
		await files.delete(['a.png'], true);

		expect(api.rename.mock.calls).toEqual([['a.png', 'new.png', true], ['sub', 'other', true]]);
		expect(api.move).toHaveBeenCalledWith(['a.png'], 'sub', true);
		expect(api.editImage).toHaveBeenCalledWith('a.png', change, true);
		expect(api.delete).toHaveBeenCalledWith(['a.png'], true);
	});

	it('keeps what is chosen and does not read the list again when something has to be confirmed first', async () => {
		const files = await shown();
		files.chosen = [file('a.png')];
		const calls = api.items.mock.calls.length;
		const question = new ApiError('needs_confirmation', '', [{ text: 'Sure?', lines: [], button: null }]);
		api.delete.mockRejectedValueOnce(question);

		await expect(files.delete(['a.png'])).rejects.toBe(question);

		expect(ids(files.chosen)).toEqual(['a.png']);
		expect(api.items.mock.calls.length).toBe(calls);
	});

	it('shows uploaded files and chooses them', async () => {
		const files = await shown();
		api.items.mockResolvedValueOnce(page([file('new.png'), file('a.png')]));

		await files.show([file('new.png')]);

		expect(ids(files.chosen)).toEqual(['new.png']);
		expect(ids(files.files)).toEqual(['new.png', 'a.png']);
	});

	it.each([
		['uploaded files', (files: Library) => files.show([file('new.png')])],
		['an edited picture', (files: Library) => files.editImage(file('a.png'), TURN)],
	])('does not choose %s when another folder was opened while the list was read', async (_name, act) => {
		const files = await shown();
		files.chosen = [];
		const late = deferred<FolderPage>();
		api.items.mockReturnValueOnce(late.promise).mockResolvedValueOnce(page([file('b/c.png')], { folder: 'b' }));

		const acting = act(files);
		await vi.waitFor(() => expect(lastItems()).toMatchObject({ folder: '' }));
		await files.open('b');
		late.resolve(page([file('new.png'), file('a.png')]));
		await acting;

		expect(files.folder).toBe('b');
		expect(files.chosen).toEqual([]);
		expect(ids(files.files)).toEqual(['b/c.png']);
	});
});

describe('changing the open folder, or one above it', () => {
	async function opened(at: string): Promise<Library> {
		const result = library();
		await result.start('');
		await result.open(at);
		result.search = 'cat';

		return result;
	}

	it.each([
		['the open folder', 'a/b', 'a/b', 'a/new', 'a/new'],
		['the folder above', 'a/b', 'a', 'new', 'new/b'],
		['a folder far above', 'a/b/c', 'a', 'new', 'new/b/c'],
	])('opens the new path when %s is renamed', async (_name, at, renamed, to, expected) => {
		const files = await opened(at);
		api.rename.mockResolvedValueOnce(folder(to));

		await files.renameFolder(folder(renamed), 'new');

		expect(files.folder).toBe(expected);
		expect(lastItems()).toMatchObject({ folder: expected, search: '' });
		expect(files.foldersChanged).toBe(1);
	});

	it('takes the name the server gave, which need not be the one that was typed', async () => {
		const files = await opened('a/b');
		api.rename.mockResolvedValueOnce(folder('a/new-name'));

		await files.renameFolder(folder('a/b'), 'New Name');

		expect(files.folder).toBe('a/new-name');
	});

	it.each([
		['the open folder', 'a/b', 'a/b', 'x/b', 'x/b'],
		['the folder above', 'a/b', 'a', 'x/a', 'x/a/b'],
	])('opens the new path when %s is moved', async (_name, at, moved, to, expected) => {
		const files = await opened(at);
		api.move.mockResolvedValueOnce({ moved: [{ from: moved, to }] });

		await files.move([moved], 'x');

		expect(files.folder).toBe(expected);
		expect(lastItems()).toMatchObject({ folder: expected });
	});

	it.each([
		['the open folder', 'a/b', 'a/b', 'a'],
		['the folder above', 'a/b', 'a', ''],
		['an open folder of the top', 'a', 'a', ''],
	])('opens the parent of what was deleted: %s', async (_name, at, deleted, expected) => {
		const files = await opened(at);

		await files.delete([deleted]);

		expect(files.folder).toBe(expected);
		expect(lastItems()).toMatchObject({ folder: expected });
	});

	it('stays where it is, with the search, when the folder has only a similar name', async () => {
		const files = await opened('ab');

		await files.delete(['a']);

		expect(files.folder).toBe('ab');
		expect(files.search).toBe('cat');
	});

	it('stays in the folder when the change is refused', async () => {
		const files = await opened('a/b');
		api.delete.mockRejectedValueOnce(new ApiError('access_denied', ''));

		await expect(files.delete(['a'])).rejects.toMatchObject({ code: 'access_denied' });

		expect(files.folder).toBe('a/b');
	});
});

describe('permissionsIn', () => {
	it('knows them for the open folder without a request', async () => {
		api.items.mockResolvedValueOnce(page([], { can: ['View', 'Rename'] }));
		const shown = library();
		await shown.start('a');
		const calls = api.items.mock.calls.length;

		expect(await shown.permissionsIn('a')).toEqual(['View', 'Rename']);

		expect(api.items.mock.calls.length).toBe(calls);
	});

	it('asks for those of another folder, and leaves the screen as it is', async () => {
		api.items.mockResolvedValueOnce(page([file('a/1.png')], { can: ['View', 'Rename'] }));
		const shown = library();
		await shown.start('a');
		api.items.mockResolvedValueOnce(page([file('b/2.png')], { can: ['View'] }));

		expect(await shown.permissionsIn('b')).toEqual(['View']);

		expect(lastItems()).toEqual({ folder: 'b', perPage: 1 });
		expect([shown.folder, shown.can, ids(shown.files), shown.loading]).toEqual(['a', ['View', 'Rename'], ['a/1.png'], false]);
	});

	it('does not take those of the folder before for one that is still being opened', async () => {
		api.items.mockResolvedValueOnce(page([], { can: ['View', 'Delete'] }));
		const shown = library();
		await shown.start('a');
		api.items.mockReturnValueOnce(new Promise(() => undefined));
		void shown.open('b');
		api.items.mockResolvedValueOnce(page([], { can: ['View'] }));

		expect(await shown.permissionsIn('b')).toEqual(['View']);
	});

	it('passes the failure on, and shows none for the open folder', async () => {
		const shown = library();
		await shown.start('a');
		api.items.mockRejectedValueOnce(new ApiError('server', ''));

		await expect(shown.permissionsIn('b')).rejects.toMatchObject({ code: 'server' });

		expect(shown.failure).toBeNull();
	});
});

describe('questions', () => {
	it('knows what the user may do in the folder', async () => {
		api.items.mockResolvedValue(page([], { can: ['View', 'Delete'] }));
		const shown = library();
		await shown.start('');

		expect(shown.may('Delete')).toBe(true);
		expect(shown.may('Upload')).toBe(false);
	});

	it('knows which pictures the server can edit', async () => {
		const shown = library();
		await shown.start('');

		expect(shown.isEditable(file('a.png'))).toBe(true);
		expect(shown.isEditable(file('a.gif', { mime: 'image/gif' }))).toBe(false);
	});

	it('says no picture is editable before the settings are read', () => {
		expect(library().isEditable(file('a.png'))).toBe(false);
	});
});
