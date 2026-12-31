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
import type { Action } from '../actions';
import { useMedia } from '../context';
import ActionButton from './ActionButton.vue';
import AppIcon from './AppIcon.vue';

defineProps<{ folder: MediaFolder; actions: Action[] }>();
const emit = defineEmits<{ open: []; menu: [event: MouseEvent] }>();
/** Known outside, so that only one menu is open at a time. */
const isOpen = defineModel<boolean>('expanded', { required: true });

const { t } = useMedia();
const card = ref<HTMLElement>();
const menu = useId();

function run(action: Action): void {
	isOpen.value = false;
	action.run?.();
}

function closeWhenLeft(event: FocusEvent): void {
	if (isOpen.value && !card.value?.contains(event.relatedTarget as Node | null)) {
		isOpen.value = false;
	}
}
</script>

<template>
	<div ref="card" class="folder" @focusout="closeWhenLeft" @keydown.esc.stop="isOpen = false" @contextmenu="emit('menu', $event)">
		<button type="button" class="folder-open" @click="emit('open')">
			<AppIcon name="folder" />
			<span>{{ folder.name }}</span>
		</button>
		<button
			v-if="actions.length > 0"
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
			<ActionButton v-for="action in actions" :key="action.text" :action="action" @click="run(action)" />
		</div>
	</div>
</template>
