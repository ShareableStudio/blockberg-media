/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { stubDialog } from './support/dialog';

const ORIGIN = window.location.origin;
const WHERE = 'Where is the media library? Add data-url="/media.php" to the script of the picker, or give open() the option "url".';

type Listener = EventListenerOrEventListenerObject;
const added: [string, Listener][] = [];

/** A fresh copy of the picker, run as the given script element would run it. */
async function load(attributes: { src?: string; dataUrl?: string } | null): Promise<typeof import('../../src/picker')> {
	let script: HTMLScriptElement | null = null;
	if (attributes !== null) {
		script = document.createElement('script');
		if (attributes.src !== undefined) {
			script.setAttribute('src', attributes.src);
		}
		if (attributes.dataUrl !== undefined) {
			script.dataset.url = attributes.dataUrl;
		}
	}
	Object.defineProperty(document, 'currentScript', { configurable: true, get: () => script });
	vi.resetModules();
	const original = document.addEventListener.bind(document);
	const spy = vi.spyOn(document, 'addEventListener').mockImplementation((type: string, listener: Listener, options?: boolean | AddEventListenerOptions) => {
		added.push([type, listener]);
		original(type, listener, options);
	});
	const module = await import('../../src/picker');
	spy.mockRestore();

	return module;
}

function framed(): URL {
	const frame = document.querySelector('iframe');
	if (frame === null) {
		throw new Error('No library was opened.');
	}

	return new URL(frame.src);
}

beforeEach(() => {
	stubDialog();
});

afterEach(() => {
	// An older copy of the picker must not answer the clicks of the next test.
	for (const [type, listener] of added.splice(0)) {
		document.removeEventListener(type, listener);
	}
	document.body.innerHTML = '';
});

describe('data-url of a static copy', () => {
	it.each([
		['a relative address', '/media.php', '/media.php', {}],
		['an address of the same site', `${ORIGIN}/lib/media.php`, '/lib/media.php', {}],
		['an address without a slash at the start', 'media.php', '/media.php', {}],
		['an address with values of its own', '/index.php?page=media&site=shop', '/index.php', { page: 'media', site: 'shop' }],
	])('is used by open(), with %s', (_name, dataUrl, path, values) => {
		return load({ src: '/js/picker.js', dataUrl }).then(({ open }) => {
			void open();

			const address = framed();
			expect(address.pathname).toBe(path);
			expect(Object.fromEntries(address.searchParams)).toEqual({ ...values, r: 'app', picker: '1' });
		});
	});

	it('is used by a button with data-blockberg-media, with the values of its own', async () => {
		await load({ src: '/js/picker.js', dataUrl: '/media.php?site=shop' });
		document.body.innerHTML = '<input id="x"><button data-blockberg-media="#x" data-locale="vi">Pick</button>';

		(document.querySelector('button') as HTMLElement).click();

		const address = framed();
		expect(address.pathname).toBe('/media.php');
		expect(Object.fromEntries(address.searchParams)).toEqual({ site: 'shop', r: 'app', picker: '1', locale: 'vi' });
	});

	it('wins over the address of the script itself', async () => {
		const { open } = await load({ src: `${ORIGIN}/other.php?r=picker.js&lib=a`, dataUrl: '/media.php?lib=b' });

		void open();

		expect(framed().pathname).toBe('/media.php');
		expect(framed().searchParams.get('lib')).toBe('b');
	});

	it('loses to the option url', async () => {
		const { open } = await load({ src: '/js/picker.js', dataUrl: '/media.php' });

		void open({ url: '/own.php?x=1' });

		expect(framed().pathname).toBe('/own.php');
		expect(framed().searchParams.get('x')).toBe('1');
	});

	it.each([
		['another site', 'https://evil.example/media.php'],
		['another port', 'http://localhost:9999/media.php'],
		['a javascript address', 'javascript:alert(1)'],
		['no scheme, two slashes', '//evil.example/media.php'],
	])('is refused for %s, and nothing opens', async (_name, dataUrl) => {
		const { open } = await load({ src: '/js/picker.js', dataUrl });

		await expect(open()).rejects.toThrow('The media library has to be on the same site as the page.');

		expect(document.querySelector('dialog')).toBeNull();
	});

	it('counts as absent when it is empty', async () => {
		const library = await load({ src: `${ORIGIN}/media.php?r=picker.js&lib=photos`, dataUrl: '' });
		void library.open();

		expect(framed().pathname).toBe('/media.php');
		expect(framed().searchParams.get('lib')).toBe('photos');
	});

	it('counts as absent when it is empty, for a static copy too: the message says what to do', async () => {
		const { open } = await load({ src: '/js/picker.js', dataUrl: '' });

		await expect(open()).rejects.toThrow(WHERE);
	});
});

describe('the address of the script itself', () => {
	it('is the library when the script comes from media.php?r=picker.js', async () => {
		const { open } = await load({ src: `${ORIGIN}/media.php?r=picker.js` });

		void open();

		expect(framed().pathname).toBe('/media.php');
		expect(Object.fromEntries(framed().searchParams)).toEqual({ r: 'app', picker: '1' });
	});

	it('keeps the other values of the address', async () => {
		const { open } = await load({ src: `${ORIGIN}/media.php?lib=photos&r=picker.js&site=shop` });

		void open();

		expect(Object.fromEntries(framed().searchParams)).toEqual({ lib: 'photos', site: 'shop', r: 'app', picker: '1' });
	});

	it('is used by a button', async () => {
		await load({ src: `${ORIGIN}/media.php?r=picker.js&lib=photos` });
		document.body.innerHTML = '<button data-blockberg-media="#x">Pick</button>';

		(document.querySelector('button') as HTMLElement).click();

		expect(framed().searchParams.get('lib')).toBe('photos');
	});

	it.each([
		['a static copy', '/js/picker.js'],
		['a file of the library that is not the picker', `${ORIGIN}/media.php?r=asset&name=app.js`],
		['a script with no route', `${ORIGIN}/media.php`],
		['a script that is no script of the library', `${ORIGIN}/js/other.js?r=picker.js.map`],
	])('says nothing about the library for %s', async (_name, src) => {
		const { open } = await load({ src });

		await expect(open()).rejects.toThrow(WHERE);
		expect(document.querySelector('dialog')).toBeNull();
	});

	it('says nothing when there is no script element, as in a bundle', async () => {
		const { open } = await load(null);

		await expect(open()).rejects.toThrow(WHERE);
	});

	it('says nothing for a script without an address', async () => {
		const { open } = await load({});

		await expect(open()).rejects.toThrow(WHERE);
	});

	it('works for a static copy when open() gets the option url', async () => {
		const { open } = await load({ src: '/js/picker.js' });

		void open({ url: '/media.php?lib=own' });

		expect(framed().pathname).toBe('/media.php');
		expect(framed().searchParams.get('lib')).toBe('own');
	});

	it('is checked for its site, whatever else it says', async () => {
		const { open } = await load({ src: 'https://evil.example/media.php?r=picker.js' });

		await expect(open()).rejects.toThrow('same site');
	});
});
