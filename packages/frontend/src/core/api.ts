/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import type { CsrfHeader, FolderPage, ImageChange, MediaFile, MediaFolder, Question, Settings } from './types';

type Values = Record<string, string | number | boolean | string[] | null | object>;

export class ApiError extends Error {
	constructor(
		readonly code: string,
		message: string,
		/** With the code `needs_confirmation`: the same request with `confirmed` goes on. */
		readonly questions: Question[] = [],
	) {
		super(message);
	}
}

/** Every request to the library. It adds the CSRF token, and fetches a new one when the session was renewed. */
export class Api {
	private token = '';

	constructor(
		private readonly library: string,
		private readonly csrf: CsrfHeader | null = null,
	) {}

	address(route: string, values: Record<string, string | number> = {}): string {
		const url = new URL(this.library);
		url.searchParams.set('r', route);
		for (const [name, value] of Object.entries(values)) {
			url.searchParams.set(name, String(value));
		}

		return url.href;
	}

	async settings(): Promise<Settings> {
		const settings = await this.get<Settings>('config');
		this.token = settings.csrfToken;

		return settings;
	}

	items(values: Record<string, string | number>): Promise<FolderPage> {
		return this.get('items', values);
	}

	async folders(folder: string): Promise<MediaFolder[]> {
		return (await this.get<{ folders: MediaFolder[] }>('folders', { folder })).folders;
	}

	/** Time and size are part of the address, so an edited picture is not shown from the cache. */
	thumbnail(file: MediaFile, size: 160 | 320 | 640): string {
		return this.address('thumbnail', { path: file.id, size, v: `${file.modified}-${file.size}` });
	}

	download(file: MediaFile): string {
		return this.address('download', { path: file.id });
	}

	createFolder(folder: string, name: string): Promise<MediaFolder> {
		return this.post('folder/create', { folder, name });
	}

	rename(path: string, name: string, confirmed = false): Promise<MediaFile | MediaFolder> {
		return this.post('rename', { path, name, ...yes(confirmed) });
	}

	move(paths: string[], target: string, confirmed = false): Promise<{ moved: { from: string; to: string }[] }> {
		return this.post('move', { paths, target, ...yes(confirmed) });
	}

	copy(paths: string[], target: string): Promise<unknown> {
		return this.post('copy', { paths, target });
	}

	delete(paths: string[], confirmed = false): Promise<{ deleted: string[] }> {
		return this.post('delete', { paths, ...yes(confirmed) });
	}

	saveDetails(path: string, alt: string, caption: string): Promise<MediaFile> {
		return this.post('details', { path, alt, caption });
	}

	editImage(path: string, change: ImageChange, confirmed = false): Promise<MediaFile> {
		const values = Object.entries({ path, ...change, ...yes(confirmed) }).filter(([, value]) => value !== null);

		return this.post('image/edit', Object.fromEntries(values));
	}

	uploadUrl(folder: string, url: string): Promise<MediaFile> {
		return this.post('upload-url', { folder, url });
	}

	upload(folder: string, file: File, onProgress: (percent: number) => void): Promise<MediaFile> {
		return this.withFreshToken(() => this.send(folder, file, onProgress));
	}

	private get<T>(route: string, values: Record<string, string | number> = {}): Promise<T> {
		return this.request<T>(this.address(route, values), {});
	}

	private post<T>(route: string, values: Values): Promise<T> {
		return this.withFreshToken(() =>
			this.request<T>(this.address(route), {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', ...this.tokens() },
				body: JSON.stringify(values),
			}),
		);
	}

	private tokens(): Record<string, string> {
		return { 'X-CSRF-Token': this.token, ...(this.csrf ? { [this.csrf.header]: this.csrf.token } : {}) };
	}

	private async withFreshToken<T>(send: () => Promise<T>): Promise<T> {
		try {
			return await send();
		} catch (error) {
			if (!(error instanceof ApiError) || error.code !== 'csrf') {
				throw error;
			}
			await this.settings();

			return send();
		}
	}

	private async request<T>(address: string, options: RequestInit): Promise<T> {
		let response: Response;
		let text: string;
		try {
			response = await fetch(address, {
				...options,
				credentials: 'same-origin',
				headers: { Accept: 'application/json', ...options.headers },
			});
			text = await response.text();
		} catch {
			throw new ApiError('network', '');
		}

		return answer<T>(response.status, text);
	}

	/** fetch() does not tell how much of a file was sent. */
	private send(folder: string, file: File, onProgress: (percent: number) => void): Promise<MediaFile> {
		return new Promise((resolve, reject) => {
			const body = new FormData();
			body.append('folder', folder);
			body.append('file', file);

			const request = new XMLHttpRequest();
			request.open('POST', this.address('upload'));
			request.setRequestHeader('Accept', 'application/json');
			for (const [name, value] of Object.entries(this.tokens())) {
				request.setRequestHeader(name, value);
			}
			request.upload.onprogress = (event) => {
				if (event.lengthComputable) {
					onProgress(Math.round((event.loaded / event.total) * 100));
				}
			};
			request.onerror = () => reject(new ApiError('network', ''));
			request.onload = () => {
				try {
					resolve(answer<MediaFile>(request.status, request.responseText));
				} catch (error) {
					reject(error);
				}
			};
			request.send(body);
		});
	}
}

/** The user agreed to what the library asked. */
function yes(confirmed: boolean): { confirmed?: true } {
	return confirmed ? { confirmed: true } : {};
}

/** For an answer that is not the library's own. 419 is what Laravel says to an old CSRF token. */
function codeOf(status: number): string {
	return { 401: 'access_denied', 403: 'access_denied', 413: 'too_large', 419: 'csrf' }[status] ?? 'server';
}

function answer<T>(status: number, text: string): T {
	let data: unknown;
	try {
		data = JSON.parse(text);
	} catch {
		// A web server or a framework answers in its own way: 413 for a large file, a sign-in page, an error page.
		throw new ApiError(codeOf(status), '');
	}
	if (status >= 200 && status < 300) {
		return data as T;
	}

	const { error, code, questions } = (data ?? {}) as { error?: unknown; code?: unknown; questions?: unknown };
	throw new ApiError(
		typeof code === 'string' ? code : codeOf(status),
		typeof error === 'string' ? error : '',
		code === 'needs_confirmation' && Array.isArray(questions) ? (questions as Question[]) : [],
	);
}
