<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script lang="ts">
import type { Action } from '../actions';

export interface Menu {
	key: number;
	actions: Action[];
	label: string;
	x: number;
	y: number;
	/** What gets the focus back. */
	from: HTMLElement;
	/** What the menu is for, when nothing else on the screen says it. */
	marked: HTMLElement | null;
	/** Opened with the keyboard, so it starts on the first entry. */
	byKey: boolean;
}
</script>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useMedia } from '../context';
import ActionButton from './ActionButton.vue';

/** The least space between the menu and the edge of the window. */
const EDGE = 8;

const props = defineProps<{ menu: Menu }>();
const emit = defineEmits<{ close: [menu: Menu] }>();

const { library } = useMedia();
const list = ref<HTMLElement>();
const place = ref({ left: '0', top: '0' });
let frame = 0;

function entries(): HTMLElement[] {
	return [...(list.value?.children ?? [])] as HTMLElement[];
}

/** At the pointer, or to the other side of it where there is no room. */
function fit(): void {
	if (list.value === undefined) {
		return;
	}
	const { offsetWidth: width, offsetHeight: height } = list.value;
	const within = (at: number, size: number, room: number): string =>
		`${Math.max(EDGE, Math.min(at + size > room - EDGE ? at - size : at, room - size - EDGE))}px`;
	place.value = { left: within(props.menu.x, width, window.innerWidth), top: within(props.menu.y, height, window.innerHeight) };
}

function close(): void {
	props.menu.from.focus({ preventScroll: true });
	emit('close', props.menu);
}

function run(action: Action): void {
	// First, so that a dialog gives the focus back to the item, not to an entry that is gone.
	close();
	action.run?.();
}

function press(event: KeyboardEvent): void {
	const all = entries();
	const index = all.indexOf(document.activeElement as HTMLElement);
	const last = all.length - 1;
	const steps: Record<string, number> = {
		ArrowDown: index === last ? 0 : index + 1,
		ArrowUp: index <= 0 ? last : index - 1,
		Home: 0,
		End: last,
	};
	const step = steps[event.key];
	if (step !== undefined) {
		all[step]?.focus();
	} else if (event.key === 'Enter' || event.key === ' ') {
		all[index]?.click();
	} else if (event.key === 'Escape' || event.key === 'Tab') {
		close();
	} else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
		const letter = plain(event.key);
		[...all.slice(index + 1), ...all.slice(0, index + 1)].find((entry) => plain(entry.textContent).startsWith(letter))?.focus();
	} else {
		return;
	}
	event.preventDefault();
}

/** Without accents, so that "d" finds "Đổi tên". */
function plain(value: string): string {
	return value.trim().normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replaceAll('đ', 'd');
}

function leave(event: FocusEvent): void {
	if (!list.value?.contains(event.relatedTarget as Node | null)) {
		emit('close', props.menu);
	}
}

function scroll(event: Event): void {
	if (event.target !== list.value) {
		close();
	}
}

onMounted(() => {
	fit();
	props.menu.marked?.classList.add('has-menu');
	(props.menu.byKey ? entries()[0] : list.value)?.focus({ preventScroll: true });
	// From the next frame on: until then the browser may still tell of the scrolling that brought the item here.
	frame = requestAnimationFrame(() => window.addEventListener('scroll', scroll, true));
	window.addEventListener('resize', close);
});
onBeforeUnmount(() => {
	props.menu.marked?.classList.remove('has-menu');
	cancelAnimationFrame(frame);
	window.removeEventListener('scroll', scroll, true);
	window.removeEventListener('resize', close);
});
/** Also when something else is chosen: what the menu is for would no longer be what is shown as chosen. */
watch(() => [library.folder, library.foldersChanged, ...library.can, ...library.folders.map(({ id }) => id), ...library.files.map(({ id }) => id), '', ...library.chosen.map(({ id }) => id)].join('\n'), close);
</script>

<template>
	<div
		ref="list"
		class="menu is-floating"
		role="menu"
		tabindex="-1"
		:aria-label="menu.label"
		:style="place"
		@keydown="press"
		@focusout="leave"
		@contextmenu.prevent.stop
	>
		<ActionButton
			v-for="action in menu.actions"
			:key="action.text"
			:action="action"
			role="menuitem"
			tabindex="-1"
			@click="run(action)"
			@pointermove="($event.currentTarget as HTMLElement).focus({ preventScroll: true })"
		/>
	</div>
</template>
