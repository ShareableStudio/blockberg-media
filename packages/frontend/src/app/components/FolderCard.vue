<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { ref, useId } from 'vue';
import type { MediaFolder } from '../../core/types';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';

defineProps<{ folder: MediaFolder }>();
const emit = defineEmits<{ open: []; rename: []; move: []; delete: [] }>();

const { library, t } = useMedia();
const card = ref<HTMLElement>();
const isOpen = ref(false);
const menu = useId();

function run(action: () => void): void {
	isOpen.value = false;
	action();
}

function closeWhenLeft(event: FocusEvent): void {
	if (!card.value?.contains(event.relatedTarget as Node | null)) {
		isOpen.value = false;
	}
}
</script>

<template>
	<div ref="card" class="folder" @focusout="closeWhenLeft" @keydown.esc.stop="isOpen = false">
		<button type="button" class="folder-open" @click="emit('open')">
			<AppIcon name="folder" />
			<span>{{ folder.name }}</span>
		</button>
		<button
			v-if="library.may('Rename') || library.may('Move') || library.may('Delete')"
			type="button"
			class="folder-more"
			:aria-label="t('actions', { name: folder.name })"
			:aria-expanded="isOpen"
			:aria-controls="menu"
			@click="isOpen = !isOpen"
		>
			<AppIcon name="more" />
		</button>
		<div v-if="isOpen" :id="menu" class="menu">
			<button v-if="library.may('Rename')" type="button" @click="run(() => emit('rename'))"><AppIcon name="rename" />{{ t('rename') }}</button>
			<button v-if="library.may('Move')" type="button" @click="run(() => emit('move'))"><AppIcon name="move" />{{ t('move') }}</button>
			<button v-if="library.may('Delete')" type="button" @click="run(() => emit('delete'))"><AppIcon name="delete" />{{ t('delete') }}</button>
		</div>
	</div>
</template>
