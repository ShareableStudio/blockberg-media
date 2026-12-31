<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { dateText, sizeText } from '../../core/i18n';
import type { MediaFile } from '../../core/types';
import { copyText } from '../clipboard';
import { useMedia } from '../context';
import AppIcon from './AppIcon.vue';
import FilePreview from './FilePreview.vue';

const props = defineProps<{ file: MediaFile }>();
const emit = defineEmits<{ close: []; edit: []; rename: []; move: []; delete: [] }>();

const { library, locale, t, tell, attempt } = useMedia();
const alt = ref('');
const caption = ref('');
const canEdit = computed(() => library.isEditable(props.file) && library.may('EditImage') && (props.file.width ?? 0) > 0);

/** What was sent last, or what the file came with. Not `props.file`: that is old while a save is on its way. */
let sent: { alt: string; caption: string } | null = null;

watch(
	() => props.file,
	(file, before) => {
		// The answer to a save must not take away what was typed since.
		if (file.id !== before?.id) {
			alt.value = file.alt;
			caption.value = file.caption;
			sent = { alt: file.alt, caption: file.caption };
		}
	},
	{ immediate: true },
);

async function save(): Promise<void> {
	const { file } = props;
	const values = { alt: alt.value, caption: caption.value };
	if (values.alt === sent?.alt && values.caption === sent.caption) {
		return;
	}
	sent = values;
	const isSaved = await attempt(() => library.saveDetails(file, values.alt, values.caption));
	// A newer save says for itself how it ended.
	if (sent !== values) {
		return;
	}
	if (isSaved) {
		tell(t('saved'));
	} else {
		sent = null;
	}
}

async function copyAddress(): Promise<void> {
	const address = new URL(props.file.url, window.location.href).href;
	const copied = await copyText(address);
	tell(copied ? t('copied') : address);
}
</script>

<template>
	<aside class="details" :aria-label="file.name">
		<div class="details-head">
			<h2>{{ file.name }}</h2>
			<button type="button" class="button is-quiet is-square" :aria-label="t('close')" @click="emit('close')"><AppIcon name="close" /></button>
		</div>
		<video v-if="file.type === 'video'" :key="file.url" :src="file.url" controls preload="metadata" />
		<audio v-else-if="file.type === 'audio'" :key="file.url" :src="file.url" controls preload="metadata" />
		<FilePreview v-else :file="file" :size="640" />
		<button v-if="canEdit" type="button" class="button is-main" @click="emit('edit')"><AppIcon name="crop" />{{ t('editImage') }}</button>
		<dl>
			<dt>{{ t('size') }}</dt>
			<dd>{{ sizeText(locale, file.size) }}</dd>
			<template v-if="file.width && file.height">
				<dt>{{ t('dimensions') }}</dt>
				<dd>{{ file.width }} × {{ file.height }}</dd>
			</template>
			<dt>{{ t('date') }}</dt>
			<dd>{{ dateText(locale, file.modified) }}</dd>
		</dl>
		<label v-if="file.type === 'image'" class="field">
			{{ t('alt') }}
			<textarea v-model="alt" class="input" rows="2" :placeholder="t('altHint')" :readonly="!library.may('EditDetails')" @change="save" />
		</label>
		<label class="field">
			{{ t('caption') }}
			<input v-model="caption" class="input" :readonly="!library.may('EditDetails')" @change="save" />
		</label>
		<div class="details-actions">
			<button type="button" class="button" @click="copyAddress"><AppIcon name="copy" />{{ t('copyAddress') }}</button>
			<a class="button" :href="library.api.download(file)" download><AppIcon name="download" />{{ t('download') }}</a>
			<button v-if="library.may('Rename')" type="button" class="button" @click="emit('rename')"><AppIcon name="rename" />{{ t('rename') }}</button>
			<button v-if="library.may('Move')" type="button" class="button" @click="emit('move')"><AppIcon name="move" />{{ t('move') }}</button>
			<button v-if="library.may('Copy')" type="button" class="button" @click="attempt(() => library.duplicate(file))">
				<AppIcon name="duplicate" />{{ t('duplicate') }}
			</button>
			<button v-if="library.may('Delete')" type="button" class="button" @click="emit('delete')"><AppIcon name="delete" />{{ t('delete') }}</button>
		</div>
	</aside>
</template>
