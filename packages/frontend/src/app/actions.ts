/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { TextKey } from '../core/i18n';
import type { MediaFile, MediaFolder, Permission } from '../core/types';
import { copyText } from './clipboard';
import type { IconName } from './components/AppIcon.vue';
import type { Task } from './components/ItemDialogs.vue';
import type { Context } from './context';

/** Something the user may do with an item: a button of the details, or an entry of a menu. */
export interface Action {
	text: TextKey;
	icon: IconName;
	run?: () => void;
	/** A download, which the browser does itself. */
	href?: string;
}

export interface Actions {
	ofFile: (file: MediaFile) => Action[];
	/** What works for several files at once. */
	ofFiles: (files: MediaFile[]) => Action[];
	/** `can`: what the user may do where the folder is, when that is not the folder on the screen. */
	ofFolder: (folder: Pick<MediaFolder, 'id' | 'name'>, can?: Permission[]) => Action[];
}

/** The one place that says what can be done with an item, for the details, the bar below and every menu. */
export function createActions(
	{ library, t, tell, attempt }: Context,
	start: (task: Task) => void,
	edit: (file: MediaFile) => void,
): Actions {
	async function copyAddress(file: MediaFile): Promise<void> {
		const address = new URL(file.url, window.location.href).href;
		const copied = await copyText(address);
		tell(copied ? t('copied') : address);
	}

	const only = (list: [boolean, Action][]): Action[] => list.filter(([isPossible]) => isPossible).map(([, action]) => action);
	const move = (paths: string[]): Action => ({ text: 'move', icon: 'move', run: () => start({ type: 'move', paths }) });
	const remove = (paths: string[], name: string, isFolder: boolean): Action => ({
		text: 'delete',
		icon: 'delete',
		run: () => start({ type: 'delete', paths, name, isFolder }),
	});

	return {
		ofFile: (file) =>
			only([
				[
					library.isEditable(file) && library.may('EditImage') && (file.width ?? 0) > 0,
					{ text: 'editImage', icon: 'crop', run: () => edit(file) },
				],
				[true, { text: 'copyAddress', icon: 'copy', run: () => void copyAddress(file) }],
				[true, { text: 'download', icon: 'download', href: library.api.download(file) }],
				[library.may('Rename'), { text: 'rename', icon: 'rename', run: () => start({ type: 'rename', file }) }],
				[library.may('Move'), move([file.id])],
				[library.may('Copy'), { text: 'duplicate', icon: 'duplicate', run: () => void attempt(() => library.duplicate(file)) }],
				[library.may('Delete'), remove([file.id], file.name, false)],
			]),
		ofFiles: (files) => {
			const paths = files.map(({ id }) => id);

			return only([
				[library.may('Move'), move(paths)],
				[library.may('Delete'), remove(paths, files[0]?.name ?? '', false)],
			]);
		},
		ofFolder: (folder, can = library.can) =>
			// The main folder has no name, and can't be changed.
			only([
				[folder.id !== '' && can.includes('Rename'), { text: 'rename', icon: 'rename', run: () => start({ type: 'renameFolder', folder }) }],
				[folder.id !== '' && can.includes('Move'), move([folder.id])],
				[folder.id !== '' && can.includes('Delete'), remove([folder.id], folder.name, true)],
			]),
	};
}
