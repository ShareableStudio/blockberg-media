<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { parentOf } from '../../core/paths';
import type { MediaFile, MediaFolder } from '../../core/types';
import { useMedia } from '../context';
import AppDialog from './AppDialog.vue';
import FolderNode from './FolderNode.vue';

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

function work(): Promise<unknown> {
	const name = value.value.trim();
	switch (task.type) {
		case 'create':
			return library.createFolder(name);
		case 'address':
			return library.api.uploadUrl(library.folder, name).then((file) => library.show([file]));
		case 'rename':
			return library.renameFile(task.file, name);
		case 'renameFolder':
			return library.renameFolder(task.folder, name);
		case 'move':
			return library.move(task.paths, target.value);
		case 'delete':
			return library.delete(task.paths);
	}
}

async function confirm(): Promise<void> {
	isBusy.value = true;
	problem.value = '';
	try {
		await work();
		dialog.value?.close();
	} catch (error) {
		problem.value = explain(error);
	} finally {
		isBusy.value = false;
	}
}
</script>

<template>
	<AppDialog ref="dialog" :title="view.title" :action="view.action" :busy="isBusy" :disabled="task.type === 'move' && target === start" @confirm="confirm" @close="emit('close')">
		<ul v-if="task.type === 'move'" class="tree dialog-tree">
			<FolderNode path="" :name="t('library')" :selected="target" :without="task.paths" @select="target = $event" />
		</ul>
		<p v-else-if="task.type === 'delete'">{{ task.isFolder ? t('deleteFolderText') : t('deleteText') }}</p>
		<label v-else class="field">
			{{ task.type === 'address' ? t('address') : t('name') }}
			<input v-model="value" class="input" :type="task.type === 'address' ? 'url' : 'text'" required autocomplete="off" />
		</label>
		<p v-if="problem" role="alert" class="problem">{{ problem }}</p>
	</AppDialog>
</template>
