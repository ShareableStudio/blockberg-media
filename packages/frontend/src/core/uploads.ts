/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { Api } from './api';
import type { Kind, MediaFile, Settings } from './types';

export interface FailedUpload {
	name: string;
	reason: unknown;
}

export type Refusal = 'too_large' | 'file_type' | null;

/** Files are sent one after another: a phone and a small server both cope with that. */
export class Uploads {
	current = '';
	percent = 0;
	waiting = 0;
	done = 0;
	failed: FailedUpload[] = [];

	private queue: { folder: string; file: File }[] = [];
	private running: Promise<void> | null = null;

	constructor(
		private readonly api: Api,
		private readonly onFinished: (folder: string, files: MediaFile[]) => void,
	) {}

	get active(): boolean {
		return this.current !== '';
	}

	add(folder: string, files: File[]): Promise<void> {
		if (!this.active) {
			this.done = 0;
			this.failed = [];
		}
		this.queue.push(...files.map((file) => ({ folder, file })));
		this.waiting = this.queue.length;
		this.running ??= this.run().finally(() => {
			this.running = null;
		});

		return this.running;
	}

	fail(name: string, reason: unknown): void {
		this.failed.push({ name, reason });
	}

	dismiss(): void {
		this.done = 0;
		this.failed = [];
	}

	private async run(): Promise<void> {
		const uploaded: MediaFile[] = [];
		let folder = '';
		for (let next = this.queue.shift(); next !== undefined; next = this.queue.shift()) {
			folder = next.folder;
			this.current = next.file.name;
			this.waiting = this.queue.length;
			this.percent = 0;
			try {
				uploaded.push(
					await this.api.upload(next.folder, next.file, (percent) => {
						this.percent = percent;
					}),
				);
				this.done++;
			} catch (error) {
				this.fail(next.file.name, error);
			}
		}

		this.current = '';
		if (uploaded.length > 0) {
			this.onFinished(folder, uploaded);
		}
	}
}

/** The server checks again; this only spares the user a long upload that ends in a refusal. */
export function refusalOf(file: File, settings: Settings, wanted: string[]): Refusal {
	const extension = file.name.slice(file.name.lastIndexOf('.') + 1).toLowerCase();
	const kind = (Object.keys(settings.types) as Kind[]).find((name) => settings.types[name]?.includes(extension));
	if (kind === undefined || (wanted.length > 0 && !wanted.includes(kind) && !wanted.includes(file.type))) {
		return 'file_type';
	}

	return file.size > settings.maxBytes ? 'too_large' : null;
}
