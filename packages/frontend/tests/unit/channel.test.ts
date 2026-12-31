/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { describe, expect, it, vi } from 'vitest';
import { heard, say, type FromPicker, type FromScreens } from '../../src/core/channel';
import { file } from './support/media';

const ORIGIN = window.location.origin;

function target(): { window: Window; post: ReturnType<typeof vi.fn> } {
	const post = vi.fn();

	return { window: { postMessage: post } as unknown as Window, post };
}

function event(data: unknown, init: { origin?: string; source?: Window | null } = {}): MessageEvent {
	return new MessageEvent('message', { data, origin: init.origin ?? ORIGIN, source: 'source' in init ? init.source : window });
}

describe('say', () => {
	it('sends to the origin of the page, never to any origin', () => {
		const { window: other, post } = target();

		say(other, { type: 'ready' });

		expect(post).toHaveBeenCalledWith({ source: 'blockberg-media', type: 'ready' }, ORIGIN);
	});

	it('sends a copy that any object of a framework can become, without what JSON leaves out', () => {
		const { window: other, post } = target();
		const message: FromScreens = { type: 'chosen', files: [file('a.png', { alt: 'x' })] };
		const proxy = new Proxy(message, {});

		say(other, proxy);

		const sent = post.mock.calls[0]?.[0] as { files: unknown[] };
		expect(sent.files[0]).toEqual(file('a.png', { alt: 'x' }));
		expect(sent).not.toBe(message);
		expect(sent.files[0]).not.toBe(message.type === 'chosen' ? message.files[0] : null);
	});

	it('sends the request of the picker', () => {
		const { window: other, post } = target();
		const message: FromPicker = { type: 'open', request: { multiple: true, types: ['image'], folder: 'a', csrf: { header: 'X-A', token: 't' }, hasFrame: false } };

		say(other, message);

		expect(post.mock.calls[0]?.[0]).toEqual({ source: 'blockberg-media', ...message });
	});
});

describe('heard', () => {
	it('gives the message from the window and the origin that are expected', () => {
		const message = { source: 'blockberg-media', type: 'ready' };

		expect(heard<FromScreens>(event(message), window)).toEqual(message);
	});

	it('ignores a message from another origin', () => {
		expect(heard(event({ source: 'blockberg-media', type: 'ready' }, { origin: 'https://evil.example' }), window)).toBeNull();
	});

	it('ignores a message with an origin that only starts like ours', () => {
		expect(heard(event({ source: 'blockberg-media', type: 'ready' }, { origin: ORIGIN + '.evil.example' }), window)).toBeNull();
	});

	it('ignores a message from another window', () => {
		const frame = document.createElement('iframe');
		document.body.append(frame);

		expect(heard(event({ source: 'blockberg-media', type: 'ready' }, { source: frame.contentWindow }), window)).toBeNull();
		frame.remove();
	});

	it('ignores a message when no window is expected', () => {
		expect(heard(event({ source: 'blockberg-media', type: 'ready' }), null)).toBeNull();
	});

	it('ignores a message without a source', () => {
		expect(heard(event({ source: 'blockberg-media', type: 'ready' }, { source: null }), window)).toBeNull();
	});

	it.each([
		['text', 'ready'],
		['null', null],
		['a number', 5],
		['a list', [{ source: 'blockberg-media' }]],
		['an object without a mark', { type: 'ready' }],
		['an object of another mark', { source: 'other', type: 'ready' }],
		['a mark that is not text', { source: 5, type: 'ready' }],
		['nothing', undefined],
	])('ignores %s', (_name, data) => {
		expect(heard(event(data), window)).toBeNull();
	});
});
