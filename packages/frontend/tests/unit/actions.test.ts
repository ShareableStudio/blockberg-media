/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createActions, type Action, type Actions } from '../../src/app/actions';
import type { Task } from '../../src/app/components/ItemDialogs.vue';
import type { Context } from '../../src/app/context';
import { Api } from '../../src/core/api';
import { text } from '../../src/core/i18n';
import { Library } from '../../src/core/library';
import type { MediaFile, Permission } from '../../src/core/types';
import { file, folder } from './support/media';

const ALL: Permission[] = ['View', 'Upload', 'CreateFolder', 'Rename', 'Move', 'Copy', 'Delete', 'EditImage', 'EditDetails'];

const start = vi.fn<(task: Task) => void>();
const edit = vi.fn<(file: MediaFile) => void>();
const tell = vi.fn<Context['tell']>();
let library: Library;

function actions(can: Permission[]): Actions {
	library = new Library(new Api('https://site.test/media.php', null));
	library.settings = { types: {}, editable: ['image/png'], maxBytes: 1000, uploadFromUrl: false, slugNames: false, csrfToken: 't' };
	library.can = can;
	const context: Partial<Context> = {
		library,
		tell,
		t: (key, values) => text('en', key, values),
		attempt: async (work) => {
			await work();

			return true;
		},
	};

	return createActions(context as Context, start, edit);
}

const texts = (list: Action[]): string[] => list.map((action) => action.text);

function run(list: Action[], name: string): void {
	list.find((action) => action.text === name)?.run?.();
}

beforeEach(() => {
	vi.clearAllMocks();
});

describe('of a file', () => {
	it('offers everything, in the same order as always, to a user who may do everything', () => {
		expect(texts(actions(ALL).ofFile(file('a.png')))).toEqual(['editImage', 'copyAddress', 'download', 'rename', 'move', 'duplicate', 'delete']);
	});

	it('offers the address and the download to a user who may only view', () => {
		expect(texts(actions(['View']).ofFile(file('a.png')))).toEqual(['copyAddress', 'download']);
	});

	it.each([
		['EditImage', 'editImage'],
		['Rename', 'rename'],
		['Move', 'move'],
		['Copy', 'duplicate'],
		['Delete', 'delete'],
	] as const)('gives the permission %s its own entry', (permission, expected) => {
		const offered = texts(actions(['View', permission]).ofFile(file('a.png')));

		expect(offered.filter((name) => !['copyAddress', 'download'].includes(name))).toEqual([expected]);
	});

	it.each(['Upload', 'CreateFolder', 'EditDetails'] as const)('has no entry for the permission %s', (permission) => {
		expect(texts(actions(['View', permission]).ofFile(file('a.png')))).toEqual(['copyAddress', 'download']);
	});

	it.each([
		['of a type the server can not edit', { mime: 'image/gif' }],
		['without a width', { width: null, height: null }],
		['with a width of 0', { width: 0 }],
	])('does not offer to edit a picture %s', (_name, extra) => {
		expect(texts(actions(ALL).ofFile(file('a.png', extra)))).not.toContain('editImage');
	});

	it('opens the editor and the dialogs for that file', () => {
		const picture = file('sub/a.png');
		const list = actions(ALL).ofFile(picture);

		for (const name of ['editImage', 'rename', 'move', 'delete']) {
			run(list, name);
		}

		expect(edit.mock.calls).toEqual([[picture]]);
		expect(start.mock.calls).toEqual([
			[{ type: 'rename', file: picture }],
			[{ type: 'move', paths: ['sub/a.png'] }],
			[{ type: 'delete', paths: ['sub/a.png'], name: 'a.png', isFolder: false }],
		]);
	});

	it('duplicates that file', () => {
		const picture = file('a.png');
		const list = actions(ALL).ofFile(picture);
		const duplicate = vi.spyOn(library, 'duplicate').mockResolvedValue();

		run(list, 'duplicate');

		expect(duplicate).toHaveBeenCalledWith(picture);
	});

	it('leaves the download to the browser, and has a way to run every other entry', () => {
		const list = actions(ALL).ofFile(file('a.png'));

		expect(list.filter(({ href }) => href !== undefined).map(({ text: name, run: work }) => [name, work])).toEqual([['download', undefined]]);
		expect(list.find(({ text: name }) => name === 'download')?.href).toBe(library.api.download(file('a.png')));
		expect(list.filter(({ run: work }) => work === undefined)).toHaveLength(1);
	});
});

describe('of several files', () => {
	const two = [file('a.png'), file('sub/b.png')];

	it.each([
		['everything', ALL, ['move', 'delete']],
		['move', ['View', 'Move'], ['move']],
		['delete', ['View', 'Delete'], ['delete']],
		['only view', ['View'], []],
		['rename, copy and edit', ['View', 'Rename', 'Copy', 'EditImage'], []],
	] as [string, Permission[], string[]][])('offers a user who may %s what works for all of them', (_name, can, expected) => {
		expect(texts(actions(can).ofFiles(two))).toEqual(expected);
	});

	it('opens the dialogs for all of them', () => {
		const list = actions(ALL).ofFiles(two);

		run(list, 'move');
		run(list, 'delete');

		expect(start.mock.calls).toEqual([
			[{ type: 'move', paths: ['a.png', 'sub/b.png'] }],
			[{ type: 'delete', paths: ['a.png', 'sub/b.png'], name: 'a.png', isFolder: false }],
		]);
	});
});

describe('of a folder', () => {
	it.each([
		['Rename', 'rename'],
		['Move', 'move'],
		['Delete', 'delete'],
	] as const)('gives the permission %s its own entry', (permission, expected) => {
		expect(texts(actions(['View', permission]).ofFolder(folder('sub')))).toEqual([expected]);
	});

	it.each(['View', 'Upload', 'CreateFolder', 'Copy', 'EditImage', 'EditDetails'] as const)('has no entry for the permission %s', (permission) => {
		expect(texts(actions([permission]).ofFolder(folder('sub')))).toEqual([]);
	});

	it('gives the main folder none, whatever the user may do', () => {
		expect(actions(ALL).ofFolder(folder(''))).toEqual([]);
		expect(actions(ALL).ofFolder(folder(''), ALL)).toEqual([]);
	});

	it('goes by the permissions it is given, not by those of the open folder', () => {
		expect(texts(actions(ALL).ofFolder(folder('sub/deep'), ['View', 'Move']))).toEqual(['move']);
		expect(texts(actions(['View']).ofFolder(folder('sub/deep'), ALL))).toEqual(['rename', 'move', 'delete']);
		expect(texts(actions(ALL).ofFolder(folder('sub/deep'), []))).toEqual([]);
	});

	it('opens the dialogs for that folder, and says it is a folder', () => {
		const sub = folder('a/sub');
		const list = actions(ALL).ofFolder(sub);

		for (const name of ['rename', 'move', 'delete']) {
			run(list, name);
		}

		expect(start.mock.calls).toEqual([
			[{ type: 'renameFolder', folder: sub }],
			[{ type: 'move', paths: ['a/sub'] }],
			[{ type: 'delete', paths: ['a/sub'], name: 'sub', isFolder: true }],
		]);
	});
});
