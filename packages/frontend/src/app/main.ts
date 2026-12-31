/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { createApp } from 'vue';
import { heard, say, type FromPicker } from '../core/channel';
import type { PickerRequest } from '../core/types';
import App from './App.vue';
import './app.css';
import { lookOf } from './look';

const look = lookOf(document.querySelector<HTMLElement>('#app')?.dataset ?? {});
const address = new URL(window.location.href);
const inPicker = address.searchParams.has('picker') && window.parent !== window;

function start(request: PickerRequest | null): void {
	const folder = request?.folder ?? address.searchParams.get('folder') ?? '';
	for (const name of ['r', 'picker', 'locale', 'folder']) {
		address.searchParams.delete(name);
	}
	address.hash = '';
	createApp(App, { address: address.href, folder, picker: request, look }).mount('#app');
}

if (inPicker) {
	const listen = (event: MessageEvent): void => {
		const message = heard<FromPicker>(event, window.parent);
		if (message?.type === 'open') {
			window.removeEventListener('message', listen);
			start(message.request);
		}
	};
	window.addEventListener('message', listen);
	say(window.parent, { type: 'ready' });
} else {
	start(null);
}
