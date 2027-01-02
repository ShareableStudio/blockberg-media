/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Api } from './api';
import { isWithin, parentOf } from './paths';
import type { ImageChange, Kind, MediaFile, MediaFolder, Permission, Settings } from './types';

export type SortKey = 'newest' | 'name' | 'largest';

const SORTS: Record<SortKey, Record<string, string>> = {
	newest: { sort: 'modified', descending: '1' },
	name: { sort: 'name' },
	largest: { sort: 'size', descending: '1' },
};

/** What is on the screen: one folder or the result of a search, and what is chosen in it. */
export class Library {
	settings: Settings | null = null;
	folder = '';
	folders: MediaFolder[] = [];
	files: MediaFile[] = [];
	can: Permission[] = [];
	/** The folder those are for: another one may be on its way. */
	private canIn: string | null = null;
	total = 0;
	page = 1;
	pages = 1;
	search = '';
	kind: Kind | '' = '';
	sort: SortKey = 'newest';
	chosen: MediaFile[] = [];
	/** The id of the file that Information was asked for, which need not be a chosen one. */
	asked = '';
	loading = false;
	failure: unknown = null;
	/** Goes up when folders were added, renamed, moved or deleted, so the tree reads them again. */
	foldersChanged = 0;

	private latest = 0;
	private saving: Promise<unknown> = Promise.resolve();

	/**
	 * @param types kinds or MIME types the user may choose from; empty for all
	 */
	constructor(
		readonly api: Api,
		readonly types: string[] = [],
	) {}

	async start(folder: string): Promise<void> {
		this.loading = true;
		this.failure = null;
		try {
			this.settings = await this.api.settings();
		} catch (error) {
			this.failure = error;
			this.loading = false;

			return;
		}

		this.folder = folder;
		await this.load();
		// The folder asked for may be gone since.
		if (this.failure !== null && folder !== '') {
			await this.open('');
		}
	}

	async open(folder: string): Promise<void> {
		this.folder = folder;
		this.search = '';
		this.chosen = [];
		this.folders = [];
		this.files = [];
		await this.load();
	}

	async load(page = 1): Promise<void> {
		const ticket = ++this.latest;
		this.loading = true;
		this.failure = null;
		try {
			const { folder } = this;
			const result = await this.api.items({
				folder,
				search: this.search,
				type: this.kind === '' ? this.types.join(',') : this.kind,
				page,
				...SORTS[this.sort],
			});
			// An answer to an older question, such as a search with fewer letters.
			if (ticket !== this.latest) {
				return;
			}

			this.can = result.can;
			this.canIn = folder;
			this.folders = result.folders;
			this.files = page === 1 ? result.files : withoutRepeats([...this.files, ...result.files]);
			this.total = result.total;
			this.page = result.page;
			this.pages = result.pages;
			this.chosen = this.chosen.map((file) => this.files.find(({ id }) => id === file.id) ?? file);
		} catch (error) {
			if (ticket === this.latest) {
				this.failure = error;
			}
		} finally {
			if (ticket === this.latest) {
				this.loading = false;
			}
		}
	}

	may(permission: Permission): boolean {
		return this.can.includes(permission);
	}

	/** What the user may do in a folder that need not be the one on the screen, or is still being opened. */
	async permissionsIn(folder: string): Promise<Permission[]> {
		return folder === this.canIn ? this.can : (await this.api.items({ folder, perPage: 1 })).can;
	}

	isEditable(file: MediaFile): boolean {
		return this.settings?.editable.includes(file.mime) ?? false;
	}

	isChosen(file: MediaFile): boolean {
		return this.chosen.some(({ id }) => id === file.id);
	}

	choose(file: MediaFile): void {
		this.chosen = [file];
	}

	toggle(file: MediaFile): void {
		this.chosen = this.isChosen(file) ? this.chosen.filter(({ id }) => id !== file.id) : [...this.chosen, file];
	}

	/** From the last chosen file to this one. */
	chooseRange(file: MediaFile): void {
		const last = this.chosen.at(-1);
		const from = this.files.findIndex(({ id }) => id === last?.id);
		const to = this.files.findIndex(({ id }) => id === file.id);
		if (from === -1) {
			this.choose(file);

			return;
		}

		const range = this.files.slice(Math.min(from, to), Math.max(from, to) + 1);
		this.chosen = withoutRepeats([...this.chosen, ...range]);
	}

	clear(): void {
		this.chosen = [];
	}

	async createFolder(name: string): Promise<void> {
		await this.api.createFolder(this.folder, name);
		this.foldersChanged++;
		await this.load();
	}

	async renameFile(file: MediaFile, name: string, confirmed = false): Promise<void> {
		const renamed = (await this.api.rename(file.id, name, confirmed)) as MediaFile;
		// Before the list is read again, so the details of the file stay open.
		this.files = this.files.map((old) => (old.id === file.id ? renamed : old));
		this.chooseChanged(file, renamed);
		await this.load();
	}

	async renameFolder(folder: Pick<MediaFolder, 'id'>, name: string, confirmed = false): Promise<void> {
		const renamed = await this.api.rename(folder.id, name, confirmed);
		await this.afterLeaving([folder.id], () => renamed.id);
	}

	async move(paths: string[], target: string, confirmed = false): Promise<void> {
		const { moved } = await this.api.move(paths, target, confirmed);
		await this.afterLeaving(paths, (path) => moved.find(({ from }) => from === path)?.to ?? path);
	}

	async delete(paths: string[], confirmed = false): Promise<void> {
		await this.api.delete(paths, confirmed);
		await this.afterLeaving(paths);
	}

	async duplicate(file: MediaFile): Promise<void> {
		await this.api.copy([file.id], parentOf(file.id));
		await this.load();
	}

	/** One after the other: of two saves on their way at once, the older could arrive last and undo the newer. */
	async saveDetails(file: MediaFile, alt: string, caption: string): Promise<void> {
		const turn = this.saving.then(() => this.api.saveDetails(file.id, alt, caption));
		this.saving = turn.catch(() => undefined);
		this.replace(await turn);
	}

	async editImage(file: MediaFile, change: ImageChange, confirmed = false): Promise<void> {
		const { folder } = this;
		const edited = await this.api.editImage(file.id, change, confirmed);
		await this.load();
		if (this.folder === folder) {
			this.chooseChanged(file, edited);
		}
	}

	/** After an upload: shown at once, and chosen, since that is why it was uploaded. */
	async show(files: MediaFile[]): Promise<void> {
		const { folder } = this;
		await this.load();
		// Meanwhile the user may have opened another folder, where these files are not.
		if (this.folder === folder) {
			this.chosen = files;
		}
	}

	/** The file that was worked on, unless several others are chosen: that choice is not to be lost. */
	private chooseChanged(before: MediaFile, file: MediaFile): void {
		if (this.asked === before.id) {
			this.asked = file.id;
		}
		if (this.chosen.length < 2) {
			this.chosen = [file];
		}
	}

	/** @param placeOf where one of the paths is now; without it they are deleted */
	private async afterLeaving(paths: string[], placeOf?: (path: string) => string): Promise<void> {
		this.chosen = this.chosen.filter(({ id }) => !paths.some((path) => isWithin(id, path)));
		if (paths.some((path) => !this.files.some(({ id }) => id === path))) {
			this.foldersChanged++;
		}
		// The tree also changes the folder that is open, or one above it.
		const left = paths.find((path) => isWithin(this.folder, path));
		if (left === undefined) {
			await this.load();
		} else {
			await this.open(placeOf === undefined ? parentOf(left) : placeOf(left) + this.folder.slice(left.length));
		}
	}

	private replace(file: MediaFile): void {
		const swap = (old: MediaFile): MediaFile => (old.id === file.id ? file : old);
		this.files = this.files.map(swap);
		this.chosen = this.chosen.map(swap);
	}
}

function withoutRepeats(files: MediaFile[]): MediaFile[] {
	return [...new Map(files.map((file) => [file.id, file])).values()];
}
