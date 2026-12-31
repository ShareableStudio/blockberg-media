<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import type { Question } from '../../core/types';
import { useMedia } from '../context';

defineProps<{ questions: Question[] }>();

const { t } = useMedia();

function textOf({ text, code, count = 0 }: Question): string {
	return code === 'hidden_files' ? t(count === 1 ? 'hiddenFile' : 'hiddenFiles', { count }) : text;
}
</script>

<template>
	<div role="alert" class="questions">
		<template v-for="(question, index) in questions" :key="index">
			<p>{{ textOf(question) }}</p>
			<ul v-if="question.lines.length > 0">
				<li v-for="(line, number) in question.lines" :key="number">
					<a v-if="line.url !== null" :href="line.url" target="_blank" rel="noopener">{{ line.text }}</a>
					<template v-else>{{ line.text }}</template>
				</li>
			</ul>
		</template>
	</div>
</template>
