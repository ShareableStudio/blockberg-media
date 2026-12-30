<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';

const { uploads, t, explain, tell } = useMedia();

watch(
	() => uploads.active,
	(active) => {
		if (!active && uploads.done > 0) {
			tell(t('uploaded', { count: uploads.done }));
		}
	},
);

const warn = (event: BeforeUnloadEvent): void => {
	if (uploads.active) {
		event.preventDefault();
	}
};
window.addEventListener('beforeunload', warn);
onBeforeUnmount(() => window.removeEventListener('beforeunload', warn));
</script>

<template>
	<div v-if="uploads.active || uploads.failed.length > 0" class="uploads">
		<div v-if="uploads.active" role="status">
			{{ uploads.waiting > 0 ? t('uploadingMany', { name: uploads.current, left: uploads.waiting }) : t('uploading', { name: uploads.current }) }}
			<progress :value="uploads.percent" max="100" />
		</div>
		<div v-if="uploads.failed.length > 0" role="alert" class="uploads-failed">
			<ul>
				<li v-for="(failure, index) in uploads.failed" :key="index">
					<strong>{{ t('uploadFailed', { name: failure.name }) }}</strong>
					{{ typeof failure.reason === 'string' ? failure.reason : explain(failure.reason) }}
				</li>
			</ul>
			<button v-if="!uploads.active" type="button" class="button is-square" :aria-label="t('close')" @click="uploads.dismiss()">
				<AppIcon name="close" />
			</button>
		</div>
	</div>
</template>
