/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { heard, say, type FromScreens } from '../core/channel';
import { isLocale, text, type Locale } from '../core/i18n';
import type { CsrfHeader, MediaFile } from '../core/types';

export type { MediaFile };

export interface PickerOptions {
	/** Address of the library; by default `data-url` of the script, or the address this script came from. */
	url?: string;
	/** Several files; the result is then a list. */
	multiple?: boolean;
	/** `image`, `video`, `audio`, `document`, or MIME types. */
	types?: string[];
	/** Folder to open first. */
	folder?: string;
	csrf?: CsrfHeader;
	locale?: Locale;
}

const ownAddress = document.currentScript instanceof HTMLScriptElement ? addressIn(document.currentScript) : '';

/** A copy of this file says nothing about where the library is; `media.php?r=picker.js` does. */
function addressIn(script: HTMLScriptElement): string {
	if (script.dataset.url) {
		return script.dataset.url;
	}

	return script.src !== '' && new URL(script.src).searchParams.get('r') === 'picker.js' ? script.src : '';
}

export function open(options: PickerOptions & { multiple: true }): Promise<MediaFile[] | null>;
export function open(options?: PickerOptions & { multiple?: false }): Promise<MediaFile | null>;
export function open(options?: PickerOptions): Promise<MediaFile | MediaFile[] | null>;

/** Opens the library over the page. Null means the user closed it. */
export async function open(options: PickerOptions = {}): Promise<MediaFile | MediaFile[] | null> {
	const files = await show(screensAddress(options), options);

	return files === null || options.multiple ? files : (files[0] ?? null);
}

/**
 * `<button data-blockberg-media="#cover, #preview" data-types="image">`: the address of the chosen file goes into the
 * fields and pictures that the selector finds.
 */
document.addEventListener('click', (event) => {
	const button = event.target instanceof Element ? event.target.closest<HTMLElement>('[data-blockberg-media]') : null;
	if (button === null || event.defaultPrevented) {
		return;
	}
	event.preventDefault();

	const { blockbergMedia = '', types, folder, locale } = button.dataset;
	void open({
		types: types?.split(/[\s,]+/).filter((type) => type !== ''),
		folder,
		locale: isLocale(locale) ? locale : undefined,
	}).then((file) => {
		if (file !== null && !Array.isArray(file)) {
			document.querySelectorAll<HTMLElement>(blockbergMedia).forEach((target) => fill(target, file));
		}
	});
});

function fill(target: HTMLElement, file: MediaFile): void {
	if (target instanceof HTMLImageElement) {
		target.src = file.url;
		target.alt = file.alt;
	} else if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) {
		target.value = file.url;
		target.dispatchEvent(new Event('input', { bubbles: true }));
		target.dispatchEvent(new Event('change', { bubbles: true }));
	}
}

function screensAddress(options: PickerOptions): string {
	const given = options.url ?? ownAddress;
	if (given === '') {
		throw new Error('Where is the media library? Add data-url="/media.php" to the script of the picker, or give open() the option "url".');
	}
	const url = new URL(given, document.baseURI);
	if (url.origin !== window.location.origin) {
		throw new Error('The media library has to be on the same site as the page.');
	}

	url.searchParams.set('r', 'app');
	url.searchParams.set('picker', '1');
	if (isLocale(options.locale)) {
		url.searchParams.set('locale', options.locale);
	}

	return url.href;
}

function show(address: string, options: PickerOptions): Promise<MediaFile[] | null> {
	const locale = isLocale(options.locale) ? options.locale : navigator.language.startsWith('vi') ? 'vi' : 'en';
	const dialog = document.createElement('dialog');
	const frame = document.createElement('iframe');
	const close = document.createElement('button');

	// The styles of the page must not reach in, so everything is set here, over any rule of its own. Only the variables
	// of a theme do (docs/theming.md): `all` leaves variables alone.
	style(dialog, {
		display: 'block',
		position: 'fixed',
		inset: '0',
		width: '100vw',
		height: '100dvh',
		'max-width': 'none',
		'max-height': 'none',
		margin: '0',
		border: '0',
		padding: window.innerWidth > 760 ? '3vh 3vw' : '0',
		'box-sizing': 'border-box',
		background: 'var(--blockberg-media-backdrop, rgb(0 0 0 / 60%))',
		overflow: 'hidden',
	});
	style(frame, {
		width: '100%',
		height: '100%',
		border: '0',
		'border-radius': window.innerWidth > 760 ? 'calc(var(--blockberg-media-radius, 8px) * 1.75)' : '0',
		background: 'var(--blockberg-media-paper, #fff)',
		display: 'block',
	});
	style(close, {
		cursor: 'pointer',
		position: 'absolute',
		top: 'calc(3vh + 10px)',
		right: 'calc(3vw + 10px)',
		padding: '8px 14px',
		border: '1px solid var(--blockberg-media-text, #111)',
		'border-radius': 'var(--blockberg-media-radius, 8px)',
		background: 'var(--blockberg-media-paper, #fff)',
		color: 'var(--blockberg-media-text, #111)',
		font: '600 14px var(--blockberg-media-font, system-ui, sans-serif)',
	});
	close.type = 'button';
	close.textContent = text(locale, 'close');
	frame.src = address;
	frame.title = text(locale, 'library');
	dialog.append(frame, close);

	return new Promise((resolve) => {
		let result: MediaFile[] | null = null;
		const listen = (event: MessageEvent): void => {
			const message = heard<FromScreens>(event, frame.contentWindow);
			if (message?.type === 'ready' && frame.contentWindow) {
				// The screens have their own button; this one is for when they can't load.
				close.remove();
				frame.focus();
				say(frame.contentWindow, {
					type: 'open',
					request: {
						multiple: options.multiple === true,
						types: options.types ?? [],
						folder: options.folder ?? '',
						csrf: options.csrf ?? null,
					},
				});
			} else if (message?.type === 'chosen') {
				result = message.files;
				dialog.close();
			} else if (message?.type === 'closed') {
				dialog.close();
			}
		};

		close.addEventListener('click', () => dialog.close());
		dialog.addEventListener('click', (event) => {
			if (event.target === dialog) {
				dialog.close();
			}
		});
		dialog.addEventListener('close', () => {
			window.removeEventListener('message', listen);
			dialog.remove();
			resolve(result);
		});
		window.addEventListener('message', listen);

		document.body.append(dialog);
		// A modal dialog lies over every z-index, keeps the focus, closes with Escape and gives the focus back.
		dialog.showModal();
	});
}

function style(element: HTMLElement, rules: Record<string, string>): void {
	for (const [name, value] of Object.entries({ all: 'initial', ...rules })) {
		element.style.setProperty(name, value, 'important');
	}
}
