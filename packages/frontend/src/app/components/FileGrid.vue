<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { sizeText } from '../../core/i18n';
import type { MediaFile } from '../../core/types';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';
import FilePreview from './FilePreview.vue';

const emit = defineEmits<{ use: [file: MediaFile]; delete: []; menu: [event: MouseEvent, file: MediaFile] }>();

const { library, locale, t } = useMedia();

defineExpose({
	focusFile: (file: MediaFile) => tileAt(library.files.findIndex(({ id }) => id === file.id))?.focus({ preventScroll: true }),
});

const list = ref<HTMLElement>();
const focused = ref('');

/** One tile is in the tab order; the arrow keys go to the others. */
const tabStop = computed(() => (library.files.some(({ id }) => id === focused.value) ? focused.value : library.files[0]?.id));

function click(event: MouseEvent, file: MediaFile): void {
	const onBox = event.target instanceof Element && event.target.closest('.tile-box') !== null;
	if (event.shiftKey) {
		library.chooseRange(file);
	} else if (onBox || event.ctrlKey || event.metaKey) {
		library.toggle(file);
	} else {
		library.choose(file);
	}
}

function press(event: KeyboardEvent, index: number): void {
	const file = library.files[index];
	if (file === undefined) {
		return;
	}
	if (event.key === ' ') {
		library.toggle(file);
	} else if (event.key === 'Enter') {
		library.choose(file);
		emit('use', file);
	} else if (event.key === 'Delete' && library.chosen.length > 0) {
		emit('delete');
	} else {
		const target = neighbour(event.key, index);
		if (target === null) {
			return;
		}
		void focus(target);
	}
	event.preventDefault();
}

function neighbour(key: string, index: number): number | null {
	const last = library.files.length - 1;
	const steps: Record<string, number> = {
		ArrowLeft: index - 1,
		ArrowRight: index + 1,
		ArrowUp: index - columns(),
		ArrowDown: index + columns(),
		Home: 0,
		End: last,
	};
	const target = steps[key];

	return target === undefined ? null : target < 0 || target > last ? index : target;
}

function columns(): number {
	const tiles = [...(list.value?.children ?? [])] as HTMLElement[];

	return Math.max(1, tiles.filter((tile) => tile.offsetTop === tiles[0]?.offsetTop).length);
}

async function focus(index: number): Promise<void> {
	focused.value = library.files[index]?.id ?? '';
	await nextTick();
	tileAt(index)?.focus();
}

function tileAt(index: number): HTMLElement | undefined {
	return list.value?.children[index] as HTMLElement | undefined;
}
</script>

<template>
	<div ref="list" class="tiles" role="listbox" aria-multiselectable="true" :aria-label="t('files')">
		<div
			v-for="(file, index) in library.files"
			:key="file.id"
			class="tile"
			role="option"
			:aria-selected="library.isChosen(file)"
			:aria-label="file.name"
			:tabindex="file.id === tabStop ? 0 : -1"
			@click="click($event, file)"
			@dblclick="emit('use', file)"
			@contextmenu="emit('menu', $event, file)"
			@focus="focused = file.id"
			@keydown="press($event, index)"
		>
			<span class="tile-box"><AppIcon name="check" /></span>
			<FilePreview :file="file" :size="320" />
			<span class="tile-name" :title="file.name">{{ file.name }}</span>
			<span class="tile-facts">
				<template v-if="file.width && file.height">{{ file.width }} × {{ file.height }} · </template>{{ sizeText(locale, file.size) }}
			</span>
		</div>
	</div>
</template>
