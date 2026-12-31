<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import type { Action } from '../actions';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';

/** Doing it is left to the place it is in: a menu has to close first. */
defineProps<{ action: Action }>();

const { t } = useMedia();
</script>

<template>
	<a v-if="action.href !== undefined" :href="action.href" download><AppIcon :name="action.icon" />{{ t(action.text) }}</a>
	<button v-else type="button"><AppIcon :name="action.icon" />{{ t(action.text) }}</button>
</template>
