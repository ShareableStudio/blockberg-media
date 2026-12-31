/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { file } from './support/media';
import { stubDialog } from './support/dialog';

const ORIGIN = window.location.origin;

beforeAll(async () => {
	// The script knows its own address from the element that is running it.
	const script = document.createElement('script');
	script.src = `${ORIGIN}/media.php?lib=photos&r=picker.js`;
	Object.defineProperty(document, 'currentScript', { configurable: true, get: () => script });
	await import('../../src/picker');
});

beforeEach(() => {
	stubDialog();
});

afterEach(() => {
	document.body.innerHTML = '';
});

const mark = (message: object): object => ({ source: 'blockberg-media', ...message });

function frame(): HTMLIFrameElement | null {
	return document.querySelector('iframe');
}

function fromFrame(data: unknown): void {
	window.dispatchEvent(new MessageEvent('message', { data, origin: ORIGIN, source: frame()?.contentWindow }));
}

/** Clicks the way a user does, so that the click can be cancelled. */
function click(element: EventTarget): MouseEvent {
	const event = new MouseEvent('click', { bubbles: true, cancelable: true });
	element.dispatchEvent(event);

	return event;
}

async function chosen(...files: ReturnType<typeof file>[]): Promise<void> {
	fromFrame(mark({ type: 'chosen', files }));
	await new Promise((resolve) => setTimeout(resolve, 0));
}

function page(html: string): void {
	document.body.innerHTML = html;
}

describe('a button with data-blockberg-media', () => {
	it('opens the library and puts the address of the file into a field', async () => {
		page('<input id="cover"><button type="button" data-blockberg-media="#cover">Choose</button>');

		click(document.querySelector('button') as Element);
		expect(document.querySelectorAll('dialog')).toHaveLength(1);
		await chosen(file('a.png', { url: '/uploads/a.png' }));

		expect((document.getElementById('cover') as HTMLInputElement).value).toBe('/uploads/a.png');
		expect(document.querySelector('dialog')).toBeNull();
	});

	it('fills a picture with the address and the description', async () => {
		page('<img id="preview" alt="old"><button data-blockberg-media="#preview">Choose</button>');

		click(document.querySelector('button') as Element);
		await chosen(file('a.png', { url: '/uploads/a.png', alt: 'A cat' }));

		const picture = document.getElementById('preview') as HTMLImageElement;
		expect(picture.getAttribute('src')).toBe('/uploads/a.png');
		expect(picture.alt).toBe('A cat');
	});

	it('fills a text area too', async () => {
		page('<textarea id="area"></textarea><button data-blockberg-media="#area">Choose</button>');

		click(document.querySelector('button') as Element);
		await chosen(file('a.png', { url: '/uploads/a.png' }));

		expect((document.getElementById('area') as HTMLTextAreaElement).value).toBe('/uploads/a.png');
	});

	it('tells the field with the events input and change, which bubble', async () => {
		page('<form id="form"><input id="cover"></form><button data-blockberg-media="#cover">Choose</button>');
		const seen: string[] = [];
		const form = document.getElementById('form') as HTMLFormElement;
		form.addEventListener('input', () => seen.push('input'));
		form.addEventListener('change', () => seen.push('change'));
		const field = document.getElementById('cover') as HTMLInputElement;
		field.addEventListener('input', () => seen.push(`value at input: ${field.value}`));

		click(document.querySelector('button') as Element);
		await chosen(file('a.png', { url: '/uploads/a.png' }));

		expect(seen).toEqual(['value at input: /uploads/a.png', 'input', 'change']);
	});

	it('fills every target that the selector finds', async () => {
		page('<input id="a"><input class="b"><input class="b"><img id="c" alt=""><input id="other"><button data-blockberg-media="#a, .b, #c">Choose</button>');

		click(document.querySelector('button') as Element);
		await chosen(file('a.png', { url: '/uploads/a.png' }));

		expect([...document.querySelectorAll<HTMLInputElement>('#a, .b')].map((field) => field.value)).toEqual(['/uploads/a.png', '/uploads/a.png', '/uploads/a.png']);
		expect(document.getElementById('c')?.getAttribute('src')).toBe('/uploads/a.png');
		expect((document.getElementById('other') as HTMLInputElement).value).toBe('');
	});

	it('leaves other kinds of elements alone', async () => {
		page('<div id="box">text</div><button data-blockberg-media="#box">Choose</button>');

		click(document.querySelector('button') as Element);
		await chosen(file('a.png'));

		expect(document.getElementById('box')?.outerHTML).toBe('<div id="box">text</div>');
	});

	it('changes nothing when no target is found, and does not fail', async () => {
		page('<button data-blockberg-media="#nowhere">Choose</button>');
		const failures: unknown[] = [];
		const record = (event: PromiseRejectionEvent): void => void failures.push(event.reason);
		window.addEventListener('unhandledrejection', record);

		click(document.querySelector('button') as Element);
		await chosen(file('a.png'));
		await new Promise((resolve) => setTimeout(resolve, 10));

		window.removeEventListener('unhandledrejection', record);
		expect(failures).toEqual([]);
		expect(document.querySelector('dialog')).toBeNull();
	});

	it('changes nothing when the library is closed', async () => {
		page('<input id="cover" value="keep"><button data-blockberg-media="#cover">Choose</button>');
		const events = vi.fn();
		document.getElementById('cover')?.addEventListener('input', events);
		document.getElementById('cover')?.addEventListener('change', events);

		click(document.querySelector('button') as Element);
		fromFrame(mark({ type: 'closed' }));
		await new Promise((resolve) => setTimeout(resolve, 0));

		expect((document.getElementById('cover') as HTMLInputElement).value).toBe('keep');
		expect(events).not.toHaveBeenCalled();
	});

	it('changes nothing when the user chose no file', async () => {
		page('<input id="cover" value="keep"><button data-blockberg-media="#cover">Choose</button>');

		click(document.querySelector('button') as Element);
		await chosen();

		expect((document.getElementById('cover') as HTMLInputElement).value).toBe('keep');
	});

	it('passes data-types, data-folder and data-locale on', () => {
		page('<button data-blockberg-media="#x" data-types="image, video  audio" data-folder="a/b" data-locale="vi">Choose</button>');

		click(document.querySelector('button') as Element);
		const post = vi.spyOn(frame()?.contentWindow as Window, 'postMessage');
		fromFrame(mark({ type: 'ready' }));

		expect(new URL((frame() as HTMLIFrameElement).src).searchParams.get('locale')).toBe('vi');
		expect(post.mock.calls[0]?.[0]).toMatchObject({ request: { multiple: false, types: ['image', 'video', 'audio'], folder: 'a/b' } });
	});

	it('asks for all types and the main folder when there is no data-types or data-folder', () => {
		page('<button data-blockberg-media="#x">Choose</button>');

		click(document.querySelector('button') as Element);
		const post = vi.spyOn(frame()?.contentWindow as Window, 'postMessage');
		fromFrame(mark({ type: 'ready' }));

		expect(post.mock.calls[0]?.[0]).toMatchObject({ request: { types: [], folder: '' } });
		expect(new URL((frame() as HTMLIFrameElement).src).searchParams.has('locale')).toBe(false);
	});

	it('ignores a data-locale that is not offered', () => {
		page('<button data-blockberg-media="#x" data-locale="fr&quot; onload=&quot;x">Choose</button>');

		click(document.querySelector('button') as Element);

		expect(new URL((frame() as HTMLIFrameElement).src).searchParams.has('locale')).toBe(false);
	});

	it('does not submit the form that the button is in', () => {
		page('<form id="form"><input id="cover"><button data-blockberg-media="#cover">Choose</button></form>');
		const submitted = vi.fn((event: Event) => event.preventDefault());
		document.getElementById('form')?.addEventListener('submit', submitted);

		const event = click(document.querySelector('button') as Element);

		expect(event.defaultPrevented).toBe(true);
		expect(submitted).not.toHaveBeenCalled();
		expect(document.querySelectorAll('dialog')).toHaveLength(1);
	});

	it('opens when an icon inside the button is clicked', async () => {
		page('<input id="cover"><button data-blockberg-media="#cover"><svg><path id="icon" d="M0 0"/></svg> <span id="label">Choose</span></button>');

		click(document.getElementById('icon') as unknown as Element);
		expect(document.querySelectorAll('dialog')).toHaveLength(1);
		await chosen(file('a.png', { url: '/uploads/a.png' }));
		click(document.getElementById('label') as Element);
		expect(document.querySelectorAll('dialog')).toHaveLength(1);
		fromFrame(mark({ type: 'closed' }));

		expect((document.getElementById('cover') as HTMLInputElement).value).toBe('/uploads/a.png');
	});

	it('does nothing for a click on anything else', () => {
		page('<button id="plain">Plain</button><p id="text">Text</p>');

		click(document.getElementById('plain') as Element);
		click(document.getElementById('text') as Element);
		click(document);

		expect(document.querySelector('dialog')).toBeNull();
	});

	it('leaves a click that another handler already took', () => {
		page('<button id="b" data-blockberg-media="#x">Choose</button>');
		document.body.addEventListener('click', (event) => event.preventDefault(), { once: true });

		click(document.getElementById('b') as Element);

		expect(document.querySelector('dialog')).toBeNull();
	});

	it('sends the files of a library that sits at the address of the script', () => {
		page('<button data-blockberg-media="#x">Choose</button>');

		click(document.querySelector('button') as Element);

		const address = new URL((frame() as HTMLIFrameElement).src);
		expect(address.pathname).toBe('/media.php');
		expect(Object.fromEntries(address.searchParams)).toEqual({ lib: 'photos', r: 'app', picker: '1' });
	});

	it('opens one library only when the script was loaded twice', async () => {
		page('<input id="cover"><button data-blockberg-media="#cover">Choose</button>');
		vi.resetModules();
		await import('../../src/picker');

		click(document.querySelector('button') as Element);

		expect(document.querySelectorAll('dialog')).toHaveLength(1);
		expect(document.querySelectorAll('iframe')).toHaveLength(1);
		await chosen(file('a.png', { url: '/uploads/a.png' }));
		expect((document.getElementById('cover') as HTMLInputElement).value).toBe('/uploads/a.png');
	});

	it('works for a button that is added to the page later', async () => {
		page('<input id="cover">');
		const late = document.createElement('button');
		late.dataset.blockbergMedia = '#cover';
		document.body.append(late);

		click(late);
		await chosen(file('a.png', { url: '/uploads/late.png' }));

		expect((document.getElementById('cover') as HTMLInputElement).value).toBe('/uploads/late.png');
	});
});
