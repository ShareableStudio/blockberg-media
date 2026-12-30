<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { isWithin } from '../../core/paths';
import type { MediaFolder } from '../../core/types';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';

const props = defineProps<{ path: string; name: string; selected: string; without?: string[] }>();
const emit = defineEmits<{ select: [path: string] }>();

const { library, t, attempt } = useMedia();
const isRoot = computed(() => props.path === '');
const isOpen = ref(isRoot.value);
const children = ref<MediaFolder[] | null>(null);
const shown = computed(() => (children.value ?? []).filter(({ id }) => !props.without?.includes(id)));

async function load(): Promise<void> {
	await attempt(async () => {
		children.value = await library.api.folders(props.path);
	});
}

watch(isOpen, (open) => open && children.value === null && load(), { immediate: true });
watch(
	() => library.foldersChanged,
	() => children.value !== null && load(),
);
watch(
	() => props.selected,
	(selected) => {
		if (selected !== props.path && isWithin(selected, props.path)) {
			isOpen.value = true;
		}
	},
	{ immediate: true },
);
</script>

<template>
	<li>
		<div class="node" :class="{ 'is-current': selected === path }">
			<button
				v-if="!isRoot && (children === null || shown.length > 0)"
				type="button"
				class="node-toggle"
				:class="{ 'is-open': isOpen }"
				:aria-expanded="isOpen"
				:aria-label="t('openFolder', { name })"
				@click="isOpen = !isOpen"
			>
				<AppIcon name="arrow" />
			</button>
			<button type="button" class="node-name" :aria-current="selected === path ? 'true' : undefined" @click="emit('select', path)">
				<AppIcon :name="isRoot ? 'image' : 'folder'" />
				<span>{{ name }}</span>
			</button>
		</div>
		<ul v-if="isOpen && shown.length > 0">
			<FolderNode
				v-for="folder in shown"
				:key="folder.id"
				:path="folder.id"
				:name="folder.name"
				:selected="selected"
				:without="without"
				@select="emit('select', $event)"
			/>
		</ul>
	</li>
</template>
