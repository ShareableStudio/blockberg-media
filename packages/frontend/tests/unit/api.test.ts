/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Api, ApiError } from '../../src/core/api';
import type { ImageChange, Settings } from '../../src/core/types';
import { file } from './support/media';

const LIBRARY = 'http://localhost:3000/media.php?lib=photos&site=main';

function json(body: unknown, status = 200): Response {
	return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

function settings(token: string): Settings {
	return { types: {}, editable: [], maxBytes: 1000, uploadFromUrl: false, slugNames: false, csrfToken: token };
}

const csrfError = (): Response => json({ error: 'The page is too old.', code: 'csrf' }, 403);

let fetcher: ReturnType<typeof vi.fn<(address: string, init?: RequestInit) => Promise<Response>>>;

function sentHeaders(call: number): Record<string, string> {
	return (fetcher.mock.calls[call]?.[1]?.headers ?? {}) as Record<string, string>;
}

function sentAddress(call: number): URL {
	return new URL(String(fetcher.mock.calls[call]?.[0]));
}

beforeEach(() => {
	fetcher = vi.fn();
	vi.stubGlobal('fetch', fetcher);
});

afterEach(() => {
	vi.unstubAllGlobals();
});

describe('address', () => {
	it('keeps the other values of the address of the library', () => {
		const url = new URL(new Api(LIBRARY).address('items', { folder: 'a b', page: 2 }));

		expect(url.origin + url.pathname).toBe('http://localhost:3000/media.php');
		expect(Object.fromEntries(url.searchParams)).toEqual({ lib: 'photos', site: 'main', r: 'items', folder: 'a b', page: '2' });
	});

	it('replaces a route that the address already has', () => {
		const url = new URL(new Api('http://localhost:3000/media.php?r=app&lib=x').address('config'));

		expect(url.searchParams.getAll('r')).toEqual(['config']);
		expect(url.searchParams.get('lib')).toBe('x');
	});

	it('writes values that need it so that they read back the same', () => {
		const url = new URL(new Api(LIBRARY).address('items', { search: 'a&b=c#d', folder: 'Tiếng Việt/ảnh' }));

		expect(url.searchParams.get('search')).toBe('a&b=c#d');
		expect(url.searchParams.get('folder')).toBe('Tiếng Việt/ảnh');
	});

	it('builds the address of a thumbnail with the size, and the time of change and the size of the file', () => {
		const url = new URL(new Api(LIBRARY).thumbnail(file('a/b.png', { modified: 77, size: 4321 }), 320));

		expect(Object.fromEntries(url.searchParams)).toMatchObject({ r: 'thumbnail', path: 'a/b.png', size: '320', v: '77-4321', lib: 'photos' });
	});

	it('changes the thumbnail address when the file changes in the same second', () => {
		const api = new Api(LIBRARY);

		expect(api.thumbnail(file('a.png', { modified: 5, size: 10 }), 160)).not.toBe(api.thumbnail(file('a.png', { modified: 5, size: 11 }), 160));
	});

	it('builds the address of a download', () => {
		const url = new URL(new Api(LIBRARY).download(file('a/b.png')));

		expect(Object.fromEntries(url.searchParams)).toMatchObject({ r: 'download', path: 'a/b.png' });
	});
});

describe('reading', () => {
	it('keeps the other values of the address in a request', async () => {
		fetcher.mockResolvedValue(json({ folders: [] }));

		await new Api(LIBRARY).folders('a');

		expect(Object.fromEntries(sentAddress(0).searchParams)).toEqual({ lib: 'photos', site: 'main', r: 'folders', folder: 'a' });
	});

	it('asks for JSON with the cookie of the site and sends no token on a GET', async () => {
		fetcher.mockResolvedValue(json({ folders: [{ id: 'a', name: 'a', modified: 1 }] }));

		const folders = await new Api(LIBRARY, { header: 'X-Other', token: 'zzz' }).folders('');

		expect(folders).toEqual([{ id: 'a', name: 'a', modified: 1 }]);
		expect(fetcher.mock.calls[0]?.[1]?.credentials).toBe('same-origin');
		expect(sentHeaders(0)).toEqual({ Accept: 'application/json' });
		expect(fetcher.mock.calls[0]?.[1]?.method).toBeUndefined();
	});

	it('remembers the token of the settings', async () => {
		fetcher.mockResolvedValueOnce(json(settings('tok-1'))).mockResolvedValueOnce(json({ deleted: ['a.png'] }));
		const api = new Api(LIBRARY);

		expect((await api.settings()).csrfToken).toBe('tok-1');
		await api.delete(['a.png']);

		expect(sentHeaders(1)['X-CSRF-Token']).toBe('tok-1');
	});
});

describe('writing', () => {
	it('posts JSON with the token', async () => {
		fetcher.mockResolvedValueOnce(json(settings('tok'))).mockResolvedValueOnce(json({ moved: [] }));
		const api = new Api(LIBRARY);
		await api.settings();

		await api.move(['a.png', 'b.png'], 'sub');

		const [address, init] = fetcher.mock.calls[1] ?? [];
		expect(new URL(String(address)).searchParams.get('r')).toBe('move');
		expect(init?.method).toBe('POST');
		expect(init?.headers).toMatchObject({ 'Content-Type': 'application/json', 'X-CSRF-Token': 'tok', Accept: 'application/json' });
		expect(JSON.parse(String(init?.body))).toEqual({ paths: ['a.png', 'b.png'], target: 'sub', confirmed: false });
	});

	it('sends the extra header of the application with the token', async () => {
		fetcher.mockResolvedValueOnce(json(settings('tok'))).mockResolvedValueOnce(json({ deleted: [] }));
		const api = new Api(LIBRARY, { header: 'X-XSRF-Token', token: 'host-token' });
		await api.settings();

		await api.delete(['a.png']);

		expect(sentHeaders(1)).toMatchObject({ 'X-CSRF-Token': 'tok', 'X-XSRF-Token': 'host-token' });
	});

	it.each([
		['createFolder', (api: Api) => api.createFolder('a', 'new'), 'folder/create', { folder: 'a', name: 'new' }],
		['rename', (api: Api) => api.rename('a.png', 'b.png'), 'rename', { path: 'a.png', name: 'b.png', confirmed: false }],
		['copy', (api: Api) => api.copy(['a.png'], 'sub'), 'copy', { paths: ['a.png'], target: 'sub' }],
		['saveDetails', (api: Api) => api.saveDetails('a.png', 'alt', 'cap'), 'details', { path: 'a.png', alt: 'alt', caption: 'cap' }],
		['uploadUrl', (api: Api) => api.uploadUrl('a', 'https://example.com/x.png'), 'upload-url', { folder: 'a', url: 'https://example.com/x.png' }],
	] as [string, (api: Api) => Promise<unknown>, string, unknown][])('sends %s to its route', async (_name, call, route, body) => {
		fetcher.mockResolvedValue(json({}));

		await call(new Api(LIBRARY));

		expect(sentAddress(0).searchParams.get('r')).toBe(route);
		expect(JSON.parse(String(fetcher.mock.calls[0]?.[1]?.body))).toEqual(body);
	});

	it('leaves out what a picture change does not have', async () => {
		fetcher.mockResolvedValue(json(file('a.png')));
		const change: ImageChange = { rotate: 90, flipHorizontal: true, flipVertical: false, crop: null, maxWidth: null, maxHeight: 800, asCopy: false };

		await new Api(LIBRARY).editImage('a.png', change);

		expect(JSON.parse(String(fetcher.mock.calls[0]?.[1]?.body))).toEqual({
			path: 'a.png',
			rotate: 90,
			flipHorizontal: true,
			flipVertical: false,
			maxHeight: 800,
			asCopy: false,
			confirmed: false,
		});
	});

	it('sends the crop box of a picture change', async () => {
		fetcher.mockResolvedValue(json(file('a.png')));
		const change: ImageChange = { rotate: 0, flipHorizontal: false, flipVertical: false, crop: { x: 1, y: 2, width: 3, height: 4 }, maxWidth: null, maxHeight: null, asCopy: true };

		await new Api(LIBRARY).editImage('a.png', change);

		expect(JSON.parse(String(fetcher.mock.calls[0]?.[1]?.body))).toMatchObject({ crop: { x: 1, y: 2, width: 3, height: 4 }, asCopy: true });
	});
});

describe('confirmed', () => {
	const change: ImageChange = { rotate: 90, flipHorizontal: false, flipVertical: false, crop: null, maxWidth: null, maxHeight: null, asCopy: false };

	it.each([
		['rename', (api: Api, confirmed?: boolean) => api.rename('a.png', 'b.png', confirmed)],
		['move', (api: Api, confirmed?: boolean) => api.move(['a.png'], 'sub', confirmed)],
		['delete', (api: Api, confirmed?: boolean) => api.delete(['a.png'], confirmed)],
		['image/edit', (api: Api, confirmed?: boolean) => api.editImage('a.png', change, confirmed)],
	] as [string, (api: Api, confirmed?: boolean) => Promise<unknown>][])('is in the body of %s, never in the address, and true only after the user agreed', async (route, call) => {
		fetcher.mockImplementation(() => Promise.resolve(json({})));
		const api = new Api(LIBRARY);

		await call(api);
		await call(api, false);
		await call(api, true);

		const sent = fetcher.mock.calls.map(([, init]) => (JSON.parse(String(init?.body)) as { confirmed?: unknown }).confirmed);
		expect(sent).toEqual([false, false, true]);
		expect(sentAddress(2).searchParams.get('r')).toBe(route);
		expect(sentAddress(2).searchParams.has('confirmed')).toBe(false);
	});

	it('is sent again when the token had to be renewed', async () => {
		fetcher.mockResolvedValueOnce(csrfError()).mockResolvedValueOnce(json(settings('new'))).mockResolvedValueOnce(json({ deleted: ['a.png'] }));

		await new Api(LIBRARY).delete(['a.png'], true);

		expect(JSON.parse(String(fetcher.mock.calls[2]?.[1]?.body))).toEqual({ paths: ['a.png'], confirmed: true });
	});
});

describe('questions', () => {
	const questions = [
		{ text: 'These pages use it:', lines: [{ text: 'Home', url: '/pages/1' }], button: 'Delete it anyway' },
		{ text: 'Hidden files: 2.', lines: [], button: null, code: 'hidden_files', count: 2 },
	];

	async function errorOf(body: unknown): Promise<ApiError> {
		fetcher.mockResolvedValue(json(body, 409));
		try {
			await new Api(LIBRARY).delete(['a.png']);
		} catch (error) {
			return error as ApiError;
		}
		throw new Error('It was not refused.');
	}

	it('are in the error, in their order, when something has to be confirmed', async () => {
		const error = await errorOf({ error: 'This has to be confirmed first.', code: 'needs_confirmation', questions });

		expect(error).toBeInstanceOf(ApiError);
		expect(error.code).toBe('needs_confirmation');
		expect(error.questions).toEqual(questions);
	});

	it('are none for a refusal, which nobody can confirm', async () => {
		const error = await errorOf({ error: 'The home page needs it.', code: 'refused', questions });

		expect([error.code, error.message, error.questions]).toEqual(['refused', 'The home page needs it.', []]);
	});

	it.each([[undefined], [null], ['text'], [{ text: 'x' }]])('are none when the answer has %j for them', async (value) => {
		expect((await errorOf({ error: 'x', code: 'needs_confirmation', questions: value })).questions).toEqual([]);
	});

	it('are none in an error made without them', () => {
		expect(new ApiError('conflict', 'x').questions).toEqual([]);
	});
});

describe('a token that is too old', () => {
	it('is renewed once and the request is sent again with the new token', async () => {
		fetcher
			.mockResolvedValueOnce(json(settings('old')))
			.mockResolvedValueOnce(csrfError())
			.mockResolvedValueOnce(json(settings('new')))
			.mockResolvedValueOnce(json({ deleted: ['a.png'] }));
		const api = new Api(LIBRARY);
		await api.settings();

		const result = await api.delete(['a.png']);

		expect(result).toEqual({ deleted: ['a.png'] });
		expect(fetcher).toHaveBeenCalledTimes(4);
		expect(sentAddress(2).searchParams.get('r')).toBe('config');
		expect(sentHeaders(1)['X-CSRF-Token']).toBe('old');
		expect(sentHeaders(3)['X-CSRF-Token']).toBe('new');
		expect(JSON.parse(String(fetcher.mock.calls[3]?.[1]?.body))).toEqual({ paths: ['a.png'], confirmed: false });
	});

	it('is not renewed again when the new one is refused too', async () => {
		fetcher
			.mockResolvedValueOnce(csrfError())
			.mockResolvedValueOnce(json(settings('new')))
			.mockResolvedValueOnce(csrfError())
			.mockResolvedValue(json(settings('again')));

		await expect(new Api(LIBRARY).delete(['a.png'])).rejects.toMatchObject({ code: 'csrf' });

		expect(fetcher).toHaveBeenCalledTimes(3);
	});

	it('renews the token once when a framework answers 419 with a page, and sends the request again', async () => {
		fetcher
			.mockResolvedValueOnce(new Response('<html>Page expired</html>', { status: 419 }))
			.mockResolvedValueOnce(json(settings('new')))
			.mockResolvedValueOnce(json({ deleted: ['a.png'] }));

		await expect(new Api(LIBRARY).delete(['a.png'])).resolves.toEqual({ deleted: ['a.png'] });

		expect(fetcher).toHaveBeenCalledTimes(3);
		expect(sentHeaders(2)['X-CSRF-Token']).toBe('new');
	});

	it('renews it only once when the answer 419 comes again', async () => {
		fetcher
			.mockResolvedValueOnce(new Response('x', { status: 419 }))
			.mockResolvedValueOnce(json(settings('new')))
			.mockResolvedValueOnce(new Response('x', { status: 419 }));

		await expect(new Api(LIBRARY).delete(['a.png'])).rejects.toMatchObject({ code: 'csrf' });

		expect(fetcher).toHaveBeenCalledTimes(3);
	});

	it.each(['access_denied', 'conflict', 'not_found', 'invalid_input'])('is not renewed for the error %s', async (code) => {
		fetcher.mockResolvedValue(json({ error: 'No.', code }, 409));

		await expect(new Api(LIBRARY).delete(['a.png'])).rejects.toMatchObject({ code, message: 'No.' });

		expect(fetcher).toHaveBeenCalledTimes(1);
	});

	it('gives the error of the renewal when the settings can not be read', async () => {
		fetcher.mockResolvedValueOnce(csrfError()).mockResolvedValueOnce(json({ error: 'Nobody.', code: 'access_denied' }, 403));

		await expect(new Api(LIBRARY).delete(['a.png'])).rejects.toMatchObject({ code: 'access_denied' });

		expect(fetcher).toHaveBeenCalledTimes(2);
	});
});

describe('answers that are not the API', () => {
	it.each([
		['a page of an error', 500, '<html>Error</html>', 'server'],
		['a page of a gateway', 502, '<html>Bad gateway</html>', 'server'],
		['a page of a file that is too large', 413, '<html>Too large</html>', 'too_large'],
		['a sign-in page with 401', 401, '<html>Sign in</html>', 'access_denied'],
		['a sign-in page with 403', 403, '<html>Forbidden</html>', 'access_denied'],
		['a page of an old token, 419 as Laravel says it', 419, '<html>Page expired</html>', 'csrf'],
		['an empty answer', 500, '', 'server'],
		['html with the status 200', 200, '<html>Welcome</html>', 'server'],
		['an empty answer with the status 200', 200, '', 'server'],
	])('is a %s', async (_name, status, body, code) => {
		fetcher.mockResolvedValue(new Response(body, { status }));

		await expect(new Api(LIBRARY).folders('')).rejects.toMatchObject({ name: 'Error', code, message: '' });
	});

	it.each([
		[419, 'csrf'],
		[401, 'access_denied'],
		[403, 'access_denied'],
		[413, 'too_large'],
		[500, 'server'],
		[404, 'server'],
	])('takes the status %d for %s when the JSON has no code of ours', async (status, code) => {
		fetcher.mockResolvedValue(json({ message: 'Framework text' }, status));

		await expect(new Api(LIBRARY).folders('')).rejects.toMatchObject({ code, message: '' });
	});

	it('is an error of the server when a failure has no code', async () => {
		fetcher.mockResolvedValue(json({ error: 'Something.' }, 500));

		await expect(new Api(LIBRARY).folders('')).rejects.toMatchObject({ code: 'server', message: 'Something.' });
	});

	it('is an error of the server when a failure is JSON of another shape', async () => {
		for (const body of [null, 5, 'text', [], { code: 7, error: 8 }]) {
			fetcher.mockResolvedValueOnce(json(body, 500));

			await expect(new Api(LIBRARY).folders('')).rejects.toMatchObject({ code: 'server', message: '' });
		}
	});

	it('is an ApiError', async () => {
		fetcher.mockResolvedValue(new Response('<p>', { status: 500 }));

		await expect(new Api(LIBRARY).folders('')).rejects.toBeInstanceOf(ApiError);
	});
});

describe('no connection', () => {
	it('is the error network when the request fails', async () => {
		fetcher.mockRejectedValue(new TypeError('Failed to fetch'));

		await expect(new Api(LIBRARY).folders('')).rejects.toMatchObject({ code: 'network', message: '' });
	});

	it('is the error network when the answer breaks off', async () => {
		fetcher.mockResolvedValue({ status: 200, text: () => Promise.reject(new TypeError('terminated')) } as unknown as Response);

		await expect(new Api(LIBRARY).folders('')).rejects.toMatchObject({ code: 'network' });
	});

	it('is not retried', async () => {
		fetcher.mockRejectedValue(new TypeError('Failed to fetch'));

		await expect(new Api(LIBRARY).delete(['a.png'])).rejects.toMatchObject({ code: 'network' });

		expect(fetcher).toHaveBeenCalledTimes(1);
	});
});

class FakeRequest {
	static made: FakeRequest[] = [];
	static answers: ((request: FakeRequest) => void)[] = [];

	method = '';
	address = '';
	headers: Record<string, string> = {};
	body: FormData | null = null;
	status = 0;
	responseText = '';
	upload: { onprogress: ((event: { lengthComputable: boolean; loaded: number; total: number }) => void) | null } = { onprogress: null };
	onload: (() => void) | null = null;
	onerror: (() => void) | null = null;

	constructor() {
		FakeRequest.made.push(this);
	}

	open(method: string, address: string): void {
		this.method = method;
		this.address = address;
	}

	setRequestHeader(name: string, value: string): void {
		this.headers[name] = value;
	}

	send(body: FormData): void {
		this.body = body;
		const answer = FakeRequest.answers.shift();
		queueMicrotask(() => answer?.(this));
	}

	reply(status: number, body: unknown): void {
		this.status = status;
		this.responseText = typeof body === 'string' ? body : JSON.stringify(body);
		this.onload?.();
	}
}

describe('upload', () => {
	const picture = new File(['pixels'], 'cat.png', { type: 'image/png' });

	beforeEach(() => {
		FakeRequest.made = [];
		FakeRequest.answers = [];
		vi.stubGlobal('XMLHttpRequest', FakeRequest);
	});

	it('posts the folder and the file as a form, with the token, to the address with the other values', async () => {
		FakeRequest.answers.push((request) => request.reply(200, file('a/cat.png')));
		fetcher.mockResolvedValueOnce(json(settings('tok')));
		const api = new Api(LIBRARY, { header: 'X-Host', token: 'host' });
		await api.settings();

		const result = await api.upload('a', picture, () => undefined);

		const request = FakeRequest.made[0];
		expect(result.id).toBe('a/cat.png');
		expect(request?.method).toBe('POST');
		expect(Object.fromEntries(new URL(request?.address ?? '').searchParams)).toEqual({ lib: 'photos', site: 'main', r: 'upload' });
		expect(request?.headers).toEqual({ Accept: 'application/json', 'X-CSRF-Token': 'tok', 'X-Host': 'host' });
		expect(request?.body?.get('folder')).toBe('a');
		expect((request?.body?.get('file') as File).name).toBe('cat.png');
	});

	it('reports the progress in whole percent and only when the size is known', async () => {
		const seen: number[] = [];
		FakeRequest.answers.push((request) => {
			request.upload.onprogress?.({ lengthComputable: true, loaded: 1, total: 3 });
			request.upload.onprogress?.({ lengthComputable: false, loaded: 2, total: 0 });
			request.upload.onprogress?.({ lengthComputable: true, loaded: 3, total: 3 });
			request.reply(200, file('cat.png'));
		});

		await new Api(LIBRARY).upload('', picture, (percent) => seen.push(percent));

		expect(seen).toEqual([33, 100]);
	});

	it('is an error of the network when the connection breaks', async () => {
		FakeRequest.answers.push((request) => request.onerror?.());

		await expect(new Api(LIBRARY).upload('', picture, () => undefined)).rejects.toMatchObject({ code: 'network' });
	});

	it('names the error of the server', async () => {
		FakeRequest.answers.push((request) => request.reply(415, { error: 'No.', code: 'file_type' }));

		await expect(new Api(LIBRARY).upload('', picture, () => undefined)).rejects.toMatchObject({ code: 'file_type', message: 'No.' });
	});

	it.each([
		[413, '<html>too large</html>', 'too_large'],
		[403, '<html>no</html>', 'access_denied'],
		[500, '<html>oops</html>', 'server'],
	])('reads the answer %d that is html', async (status, body, code) => {
		FakeRequest.answers.push((request) => request.reply(status, body));

		await expect(new Api(LIBRARY).upload('', picture, () => undefined)).rejects.toMatchObject({ code });
	});

	it('renews the token once and sends the file again', async () => {
		FakeRequest.answers.push((request) => request.reply(403, { error: 'Old.', code: 'csrf' }), (request) => request.reply(200, file('cat.png')));
		fetcher.mockResolvedValueOnce(json(settings('new')));

		const result = await new Api(LIBRARY).upload('', picture, () => undefined);

		expect(result.id).toBe('cat.png');
		expect(FakeRequest.made).toHaveLength(2);
		expect(FakeRequest.made[1]?.headers['X-CSRF-Token']).toBe('new');
		expect((FakeRequest.made[1]?.body?.get('file') as File).name).toBe('cat.png');
	});

	it('does not renew the token twice', async () => {
		FakeRequest.answers.push((request) => request.reply(403, { error: 'Old.', code: 'csrf' }), (request) => request.reply(403, { error: 'Old.', code: 'csrf' }));
		fetcher.mockResolvedValue(json(settings('new')));

		await expect(new Api(LIBRARY).upload('', picture, () => undefined)).rejects.toMatchObject({ code: 'csrf' });

		expect(FakeRequest.made).toHaveLength(2);
		expect(fetcher).toHaveBeenCalledTimes(1);
	});
});
