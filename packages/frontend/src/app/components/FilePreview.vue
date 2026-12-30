<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { MediaFile } from '../../core/types';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';

const props = defineProps<{ file: MediaFile; size: 160 | 320 | 640 }>();

const { library } = useMedia();
const broken = ref(false);
const source = computed(() => {
	if (props.file.type !== 'image') {
		return null;
	}

	// No thumbnail for SVG, nor on a server without GD and Imagick: the browser makes the file itself smaller.
	return library.isEditable(props.file) ? library.api.thumbnail(props.file, props.size) : props.file.url;
});
const extension = computed(() => props.file.name.slice(props.file.name.lastIndexOf('.') + 1).toUpperCase());

watch(source, () => (broken.value = false));
</script>

<template>
	<span class="preview">
		<img v-if="source !== null && !broken" :key="source" :src="source" alt="" loading="lazy" decoding="async" @error="broken = true" />
		<template v-else>
			<AppIcon :name="file.type" />
			<span class="preview-type">{{ extension }}</span>
		</template>
	</span>
</template>
