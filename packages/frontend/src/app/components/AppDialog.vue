<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { onMounted, ref, useId } from 'vue';
import { useMedia } from '../context';

defineProps<{ title: string; action: string; busy?: boolean; disabled?: boolean }>();
const emit = defineEmits<{ confirm: []; close: [] }>();

const { t } = useMedia();
const dialog = ref<HTMLDialogElement>();
const cancel = ref<HTMLButtonElement>();
const heading = useId();

defineExpose({
	/** Closed by the browser itself, which gives the focus back to where it was. */
	close: () => dialog.value?.close(),
	focusCancel: () => cancel.value?.focus(),
});

onMounted(() => {
	dialog.value?.showModal();
	const field = dialog.value?.querySelector('input');
	if (field) {
		// A name without its extension, which has to stay as it is.
		const dot = field.value.lastIndexOf('.');
		field.focus();
		field.setSelectionRange(0, dot > 0 ? dot : field.value.length);
	}
});
</script>

<template>
	<dialog ref="dialog" class="dialog" :aria-labelledby="heading" @close="emit('close')">
		<form @submit.prevent="emit('confirm')">
			<h2 :id="heading">{{ title }}</h2>
			<slot />
			<div class="dialog-buttons">
				<button ref="cancel" type="button" class="button" @click="dialog?.close()">{{ t('cancel') }}</button>
				<button type="submit" class="button is-main" :disabled="busy || disabled">{{ action }}</button>
			</div>
		</form>
	</dialog>
</template>
