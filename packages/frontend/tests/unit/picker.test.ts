/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { open } from '../../src/picker';
import { file } from './support/media';
import { stubDialog } from './support/dialog';

const ORIGIN = window.location.origin;
const LIBRARY = ORIGIN + '/media.php?lib=photos';

function dialog(): HTMLDialogElement | null {
	return document.querySelector('dialog');
}

function frame(): HTMLIFrameElement {
	const found = document.querySelector('iframe');
	if (found === null) {
		throw new Error('The picker did not open a frame.');
	}

	return found;
}

/** What the screens in the frame say. */
function fromFrame(data: unknown, init: { origin?: string; source?: Window | null } = {}): void {
	window.dispatchEvent(
		new MessageEvent('message', {
			data,
			origin: init.origin ?? ORIGIN,
			source: 'source' in init ? init.source : frame().contentWindow,
		}),
	);
}

const mark = (message: object): object => ({ source: 'blockberg-media', ...message });

/** Whether the promise has an answer yet. */
async function settled(promise: Promise<unknown>): Promise<boolean> {
	let done = false;
	void promise.then(() => (done = true), () => (done = true));
	await new Promise((resolve) => setTimeout(resolve, 0));

	return done;
}

beforeEach(() => {
	stubDialog();
});

afterEach(() => {
	document.body.innerHTML = '';
	vi.restoreAllMocks();
});

describe('the address', () => {
	it('needs the option url, as the script does not know where it came from', async () => {
		await expect(open()).rejects.toThrow('Where is the media library? Add data-url="/media.php" to the script of the picker, or give open() the option "url".');

		expect(dialog()).toBeNull();
	});

	it.each([
		['another site', 'https://evil.example/media.php'],
		['another port', 'http://localhost:9999/media.php'],
		['another scheme', 'https://localhost:3000/media.php'],
		['no scheme, two slashes', '//evil.example/media.php'],
		['a javascript address', 'javascript:alert(1)'],
		['a data address', 'data:text/html,<p>x</p>'],
		['a file address', 'file:///etc/passwd'],
	])('refuses %s', async (_name, url) => {
		await expect(open({ url })).rejects.toThrow('same site');

		expect(dialog()).toBeNull();
		expect(document.querySelector('iframe')).toBeNull();
	});

	it('shows the screens of the library in a frame, with its other values kept', () => {
		void open({ url: LIBRARY });

		const address = new URL(frame().src);
		expect(address.origin + address.pathname).toBe(ORIGIN + '/media.php');
		expect(Object.fromEntries(address.searchParams)).toEqual({ lib: 'photos', r: 'app', picker: '1' });
	});

	it('reads a relative address against the page', () => {
		void open({ url: '/library/media.php' });

		expect(new URL(frame().src).pathname).toBe('/library/media.php');
	});

	it('replaces a route the address already has', () => {
		void open({ url: LIBRARY + '&r=delete' });

		expect(new URL(frame().src).searchParams.getAll('r')).toEqual(['app']);
	});

	it.each(['en', 'vi'] as const)('passes the language %s', (locale) => {
		void open({ url: LIBRARY, locale });

		expect(new URL(frame().src).searchParams.get('locale')).toBe(locale);
	});

	it('passes no language that is not one of ours', () => {
		void open({ url: LIBRARY, locale: 'fr" onload="x' as 'en' });

		expect(new URL(frame().src).searchParams.has('locale')).toBe(false);
	});
});

describe('the dialog', () => {
	it('is a modal dialog with a titled frame and a close button, set over the styles of the page', () => {
		document.head.innerHTML = '<style>dialog { position: static !important; display: none !important }</style>';
		void open({ url: LIBRARY });

		const box = dialog();
		expect(box?.hasAttribute('open')).toBe(true);
		expect(box?.querySelector('iframe')?.title).toBe('Library');
		expect(box?.querySelector('button')?.textContent).toBe('Close');
		expect(box?.querySelector('button')?.type).toBe('button');
		expect(box?.style.getPropertyPriority('position')).toBe('important');
		expect(box?.style.position).toBe('fixed');
		expect(frame().style.getPropertyPriority('width')).toBe('important');
		document.head.innerHTML = '';
	});

	it('writes the button in Vietnamese when asked', () => {
		void open({ url: LIBRARY, locale: 'vi' });

		expect(document.querySelector('button')?.textContent).toBe('Đóng');
		expect(frame().title).not.toBe('Library');
	});

	it('writes the button in English whatever the language of the browser is, unless it is Vietnamese', () => {
		vi.spyOn(navigator, 'language', 'get').mockReturnValue('vi-VN');
		void open({ url: LIBRARY });

		expect(document.querySelector('button')?.textContent).toBe('Đóng');
	});
});

describe('the messages', () => {
	it('sends the request when the screens are ready, and takes the own close button away', () => {
		void open({ url: LIBRARY, multiple: true, types: ['image'], folder: 'a', csrf: { header: 'X-Host', token: 'abc' } });
		const post = vi.spyOn(frame().contentWindow as Window, 'postMessage');

		fromFrame(mark({ type: 'ready' }));

		expect(post).toHaveBeenCalledTimes(1);
		expect(post.mock.calls[0]?.[0]).toEqual({
			source: 'blockberg-media',
			type: 'open',
			request: { multiple: true, types: ['image'], folder: 'a', csrf: { header: 'X-Host', token: 'abc' }, hasFrame: false },
		});
		expect(post.mock.calls[0]?.[1]).toBe(ORIGIN);
		expect(document.querySelector('dialog button')).toBeNull();
	});

	it('sends the defaults when there are no options', () => {
		void open({ url: LIBRARY });
		const post = vi.spyOn(frame().contentWindow as Window, 'postMessage');

		fromFrame(mark({ type: 'ready' }));

		expect(post.mock.calls[0]?.[0]).toMatchObject({ request: { multiple: false, types: [], folder: '', csrf: null, hasFrame: false } });
	});

	it.each([
		['another origin', { origin: 'https://evil.example' }],
		['another window', { source: window }],
		['no window', { source: null }],
	])('ignores a message from %s', async (_name, init) => {
		const result = open({ url: LIBRARY });
		const post = vi.spyOn(frame().contentWindow as Window, 'postMessage');

		fromFrame(mark({ type: 'ready' }), init);
		fromFrame(mark({ type: 'chosen', files: [file('a.png')] }), init);
		fromFrame(mark({ type: 'closed' }), init);

		expect(post).not.toHaveBeenCalled();
		expect(dialog()).not.toBeNull();
		expect(await settled(result)).toBe(false);
	});

	it.each([
		['without a mark', { type: 'chosen', files: [file('a.png')] }],
		['with another mark', { source: 'x', type: 'chosen', files: [file('a.png')] }],
		['as text', 'chosen'],
		['as null', null],
		['of an unknown type', mark({ type: 'explode' })],
	])('ignores a message %s', async (_name, data) => {
		const result = open({ url: LIBRARY });

		fromFrame(data);

		expect(dialog()).not.toBeNull();
		expect(await settled(result)).toBe(false);
	});
});

describe('the result', () => {
	it('is one file when one is wanted', async () => {
		const result = open({ url: LIBRARY });

		fromFrame(mark({ type: 'chosen', files: [file('a.png')] }));

		expect(await result).toEqual(file('a.png'));
	});

	it('is a list when several are wanted', async () => {
		const result = open({ url: LIBRARY, multiple: true });

		fromFrame(mark({ type: 'chosen', files: [file('a.png'), file('b.png')] }));

		expect(await result).toEqual([file('a.png'), file('b.png')]);
	});

	it('is an empty list, not null, when several are wanted and none was chosen', async () => {
		const result = open({ url: LIBRARY, multiple: true });

		fromFrame(mark({ type: 'chosen', files: [] }));

		expect(await result).toEqual([]);
	});

	it('is null when one is wanted and the list is empty', async () => {
		const result = open({ url: LIBRARY });

		fromFrame(mark({ type: 'chosen', files: [] }));

		expect(await result).toBeNull();
	});

	it('is the first file when one is wanted and the screens sent more', async () => {
		const result = open({ url: LIBRARY });

		fromFrame(mark({ type: 'chosen', files: [file('a.png'), file('b.png')] }));

		expect(await result).toEqual(file('a.png'));
	});

	it('is null when the user closes the library in the screens', async () => {
		const result = open({ url: LIBRARY, multiple: true });

		fromFrame(mark({ type: 'closed' }));

		expect(await result).toBeNull();
	});

	it('is null when the dialog is closed with Escape', async () => {
		const result = open({ url: LIBRARY });

		dialog()?.close();

		expect(await result).toBeNull();
	});

	it('is null when the button of the page is pressed', async () => {
		const result = open({ url: LIBRARY });

		document.querySelector('button')?.click();

		expect(await result).toBeNull();
		expect(dialog()).toBeNull();
	});

	it('is null when the dark background is clicked', async () => {
		const result = open({ url: LIBRARY });

		dialog()?.click();

		expect(await result).toBeNull();
	});

	it('does not close when the frame is clicked', async () => {
		const result = open({ url: LIBRARY });

		frame().click();

		expect(dialog()).not.toBeNull();
		expect(await settled(result)).toBe(false);
	});
});

describe('afterwards', () => {
	it.each([
		['a choice', mark({ type: 'chosen', files: [file('a.png')] })],
		['a close', mark({ type: 'closed' })],
	])('removes the dialog and the listener after %s', async (_name, message) => {
		const removed = vi.spyOn(window, 'removeEventListener');
		const result = open({ url: LIBRARY });

		fromFrame(message);
		await result;

		expect(dialog()).toBeNull();
		expect(document.querySelector('iframe')).toBeNull();
		expect(removed).toHaveBeenCalledWith('message', expect.any(Function));
	});

	it('does not hear the screens any more', async () => {
		const result = open({ url: LIBRARY });
		const old = frame();
		const post = vi.spyOn(old.contentWindow as Window, 'postMessage');
		fromFrame(mark({ type: 'closed' }));
		await result;

		window.dispatchEvent(new MessageEvent('message', { data: mark({ type: 'ready' }), origin: ORIGIN, source: old.contentWindow }));

		expect(post).not.toHaveBeenCalled();
	});

	it('can be opened again, and the second result is its own', async () => {
		const first = open({ url: LIBRARY });
		fromFrame(mark({ type: 'chosen', files: [file('a.png')] }));
		await first;

		const second = open({ url: LIBRARY });
		fromFrame(mark({ type: 'closed' }));

		expect(await second).toBeNull();
		expect(document.querySelectorAll('dialog')).toHaveLength(0);
	});

	it('leaves other dialogs of the page alone', async () => {
		document.body.innerHTML = '<dialog id="mine"></dialog>';
		const result = open({ url: LIBRARY });
		const own = document.querySelectorAll('dialog')[1] as HTMLDialogElement;

		own.close();
		await result;

		expect(document.getElementById('mine')).not.toBeNull();
	});
});

describe('in an element of the page', () => {
	/** A pop-up of the page, with the element for the library in it. */
	function popup(id = 'popup'): HTMLElement {
		document.body.insertAdjacentHTML('beforeend', `<section id="${id}"><h2>Mine</h2><div class="body"></div></section>`);

		return document.querySelector(`#${id} .body`) as HTMLElement;
	}

	const frameIn = (place: HTMLElement): HTMLIFrameElement => place.querySelector('iframe') as HTMLIFrameElement;

	it('fills the element with a titled frame, without a dialog and without a button', () => {
		const place = popup();
		void open({ url: LIBRARY, into: place });

		expect([...place.children]).toEqual([frame()]);
		expect(frame().title).toBe('Library');
		for (const side of ['width', 'height']) {
			expect(frame().style.getPropertyValue(side)).toBe('100%');
			expect(frame().style.getPropertyPriority(side)).toBe('important');
		}
		expect(dialog()).toBeNull();
		expect(document.querySelector('button')).toBeNull();
	});

	it('tells the screens that the page has a frame of its own', () => {
		void open({ url: LIBRARY, into: popup(), folder: 'a' });
		const post = vi.spyOn(frame().contentWindow as Window, 'postMessage');

		fromFrame(mark({ type: 'ready' }));

		expect(post.mock.calls[0]?.[0]).toMatchObject({ type: 'open', request: { folder: 'a', hasFrame: true } });
	});

	it.each([
		['one file', false, { type: 'chosen', files: [file('a.png')] }, file('a.png')],
		['several files', true, { type: 'chosen', files: [file('a.png'), file('b.png')] }, [file('a.png'), file('b.png')]],
		['null when the screens are closed', false, { type: 'closed' }, null],
	])('gives %s, and takes only the frame away', async (_name, multiple, message, expected) => {
		const place = popup();
		const result = open({ url: LIBRARY, into: place, multiple });

		fromFrame(mark(message));

		expect(await result).toEqual(expected);
		expect(place.isConnected).toBe(true);
		expect(place.childNodes).toHaveLength(0);
	});

	it.each<[string, (place: HTMLElement) => void]>([
		['the element is removed', (place) => place.remove()],
		['an ancestor of it is removed', (place) => place.parentElement?.remove()],
		['the element is emptied', (place) => place.replaceChildren()],
	])('gives null when %s, and leaves no listener and no observer', async (_name, close) => {
		const added = vi.spyOn(window, 'addEventListener');
		const removed = vi.spyOn(window, 'removeEventListener');
		const observe = vi.spyOn(MutationObserver.prototype, 'observe');
		const disconnect = vi.spyOn(MutationObserver.prototype, 'disconnect');
		const place = popup();
		const result = open({ url: LIBRARY, into: place });
		const listeners = added.mock.calls.filter(([type]) => type === 'message').map(([, listener]) => listener);
		expect(listeners).toHaveLength(1);
		expect(observe).toHaveBeenCalledTimes(1);

		close(place);

		expect(await settled(result)).toBe(true);
		expect(await result).toBeNull();
		expect(removed).toHaveBeenCalledWith('message', listeners[0]);
		expect(disconnect.mock.contexts).toContain(observe.mock.contexts[0]);
	});

	it('gives null when the pop-up is in a shadow tree and is removed there', async () => {
		const host = document.createElement('div');
		document.body.append(host);
		const place = document.createElement('div');
		host.attachShadow({ mode: 'open' }).append(place);
		const result = open({ url: LIBRARY, into: place });

		place.remove();

		expect(await settled(result)).toBe(true);
		expect(await result).toBeNull();
	});

	it('stays open when something else of the page is removed', async () => {
		const other = popup('other');
		const place = popup();
		const result = open({ url: LIBRARY, into: place });

		other.remove();

		expect(await settled(result)).toBe(false);
		expect(frameIn(place)).not.toBeNull();
	});

	it('refuses an element that is not in the page, with a rejected promise', async () => {
		const added = vi.spyOn(window, 'addEventListener');
		const place = document.createElement('div');

		const result = open({ url: LIBRARY, into: place });

		await expect(result).rejects.toThrow('has to be in the page');
		expect(place.childNodes).toHaveLength(0);
		expect(added).not.toHaveBeenCalledWith('message', expect.anything());
	});

	it('gives each of two in one page its own answer', async () => {
		const [one, two] = [popup('one'), popup('two')];
		const first = open({ url: LIBRARY, into: one });
		const second = open({ url: LIBRARY, into: two });

		fromFrame(mark({ type: 'chosen', files: [file('b.png')] }), { source: frameIn(two).contentWindow });

		expect(await second).toEqual(file('b.png'));
		expect(await settled(first)).toBe(false);
		fromFrame(mark({ type: 'chosen', files: [file('a.png')] }), { source: frameIn(one).contentWindow });
		expect(await first).toEqual(file('a.png'));
	});

	it('can be opened again in the same element', async () => {
		const place = popup();
		const first = open({ url: LIBRARY, into: place });
		place.replaceChildren();
		expect(await first).toBeNull();

		const second = open({ url: LIBRARY, into: place });
		fromFrame(mark({ type: 'chosen', files: [file('a.png')] }));

		expect(await second).toEqual(file('a.png'));
	});
});
