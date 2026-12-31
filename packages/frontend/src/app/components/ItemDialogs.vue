<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { parentOf } from '../../core/paths';
import type { MediaFile, MediaFolder, Question } from '../../core/types';
import { useMedia } from '../context';
import { goOnText, questionsOf } from '../questions';
import AppDialog from './AppDialog.vue';
import FolderNode from './FolderNode.vue';
import QuestionList from './QuestionList.vue';

export type Task =
	| { type: 'create' }
	| { type: 'address' }
	| { type: 'rename'; file: MediaFile }
	| { type: 'renameFolder'; folder: MediaFolder }
	| { type: 'move'; paths: string[] }
	| { type: 'delete'; paths: string[]; name: string; isFolder: boolean };

const props = defineProps<{ task: Task }>();
const emit = defineEmits<{ close: [] }>();

const { library, t, explain } = useMedia();
const task = props.task;
const value = ref(task.type === 'rename' ? task.file.name : task.type === 'renameFolder' ? task.folder.name : '');
const start = task.type === 'move' ? parentOf(task.paths[0] ?? '') : '';
const target = ref(start);
const dialog = ref<InstanceType<typeof AppDialog>>();
const isBusy = ref(false);
const problem = ref('');
const input = computed(() => JSON.stringify([value.value, target.value]));
const asked = ref<{ input: string; questions: Question[] } | null>(null);
/** Only for what they were asked about: another name or folder has to be asked about again. */
const questions = computed(() => (asked.value?.input === input.value ? asked.value.questions : []));

const view = computed(() => {
	switch (task.type) {
		case 'create':
			return { title: t('newFolder'), action: t('create') };
		case 'address':
			return { title: t('uploadUrl'), action: t('upload') };
		case 'move':
			return { title: t('moveTo'), action: t('moveHere') };
		case 'delete':
			return {
				title: task.paths.length > 1 ? t('deleteTitleMany', { count: task.paths.length }) : t('deleteTitle', { name: task.name }),
				action: t('delete'),
			};
		default:
			return { title: t('rename'), action: t('save') };
	}
});

function work(confirmed: boolean): Promise<unknown> {
	const name = value.value.trim();
	switch (task.type) {
		case 'create':
			return library.createFolder(name);
		case 'address':
			return library.api.uploadUrl(library.folder, name).then((file) => library.show([file]));
		case 'rename':
			return library.renameFile(task.file, name, confirmed);
		case 'renameFolder':
			return library.renameFolder(task.folder, name, confirmed);
		case 'move':
			return library.move(task.paths, target.value, confirmed);
		case 'delete':
			return library.delete(task.paths, confirmed);
	}
}

async function confirm(): Promise<void> {
	isBusy.value = true;
	problem.value = '';
	const sent = input.value;
	try {
		await work(questions.value.length > 0);
		dialog.value?.close();
	} catch (error) {
		asked.value = { input: sent, questions: questionsOf(error) };
		problem.value = asked.value.questions.length > 0 ? '' : explain(error);
	} finally {
		isBusy.value = false;
	}
	if (questions.value.length > 0) {
		// Not on the button that goes on: a second press of Enter would confirm what nobody read.
		await nextTick();
		dialog.value?.focusCancel();
	}
}
</script>

<template>
	<AppDialog ref="dialog" :title="view.title" :action="questions.length > 0 ? goOnText(questions, t) : view.action" :busy="isBusy" :disabled="task.type === 'move' && target === start" @confirm="confirm" @close="emit('close')">
		<ul v-if="task.type === 'move'" class="tree dialog-tree">
			<FolderNode path="" :name="t('library')" :selected="target" :without="task.paths" @select="target = $event" />
		</ul>
		<p v-else-if="task.type === 'delete'">{{ task.isFolder ? t('deleteFolderText') : t('deleteText') }}</p>
		<label v-else class="field">
			{{ task.type === 'address' ? t('address') : t('name') }}
			<input v-model="value" class="input" :type="task.type === 'address' ? 'url' : 'text'" required autocomplete="off" />
		</label>
		<QuestionList v-if="questions.length > 0" :questions="questions" />
		<p v-if="problem" role="alert" class="problem">{{ problem }}</p>
	</AppDialog>
</template>
