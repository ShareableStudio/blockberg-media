<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { largestBox, moveBox, resizeBox, toPixels, type Corner } from '../../core/crop';
import type { MediaFile } from '../../core/types';
import { useMedia } from '../context';
import { goOnText, useQuestions } from '../questions';
import AppIcon from './AppIcon.vue';
import QuestionList from './QuestionList.vue';

const props = defineProps<{ file: MediaFile }>();
const emit = defineEmits<{ close: [] }>();

const CORNERS: Corner[] = ['nw', 'ne', 'sw', 'se'];
const SHAPES = [
	{ value: 0, name: '' },
	{ value: 1, name: '1:1' },
	{ value: 4 / 3, name: '4:3' },
	{ value: 16 / 9, name: '16:9' },
];
const SIDES = [1920, 1280, 800];

const { library, t, explain } = useMedia();
const dialog = ref<HTMLDialogElement>();
const stage = ref<HTMLElement>();
const room = ref({ width: 1, height: 1 });
const rotate = ref(0);
const mirrored = ref(false);
const flipped = ref(false);
const shape = ref(0);
const longestSide = ref(0);
const isSaving = ref(false);
const cancelButton = ref<HTMLButtonElement>();
const { questions, isHeld, ask } = useQuestions();
/** It can't be stopped any more. */
const isGoingOn = computed(() => isSaving.value && questions.value.length > 0);
const problem = ref('');

// Time and size, so a picture edited before is not shown from the cache.
const source = `${props.file.url}${props.file.url.includes('?') ? '&' : '?'}v=${props.file.modified}-${props.file.size}`;
const original = { width: props.file.width ?? 1, height: props.file.height ?? 1 };
const isOnItsSide = computed(() => rotate.value % 180 !== 0);
/** The picture as turned: what the crop is measured on. */
const area = computed(() => (isOnItsSide.value ? { width: original.height, height: original.width } : original));
const box = ref(largestBox(original, 0));

const scale = computed(() => Math.min(room.value.width / area.value.width, room.value.height / area.value.height));
const crop = computed(() => toPixels(box.value, area.value));
const limit = computed(() => {
	const { width, height } = crop.value ?? area.value;

	return longestSide.value > 0 && longestSide.value < Math.max(width, height) ? longestSide.value : null;
});
const result = computed(() => {
	const { width, height } = crop.value ?? area.value;
	const factor = limit.value === null ? 1 : limit.value / Math.max(width, height);

	return `${Math.max(1, Math.round(width * factor))} × ${Math.max(1, Math.round(height * factor))}`;
});
const isChanged = computed(() => rotate.value !== 0 || mirrored.value || flipped.value || crop.value !== null || limit.value !== null);

const px = (value: number): string => `${value * scale.value}px`;
const frameStyle = computed(() => ({ width: px(area.value.width), height: px(area.value.height) }));
const boxStyle = computed(() => ({
	left: px(box.value.x),
	top: px(box.value.y),
	width: px(box.value.width),
	height: px(box.value.height),
}));
// Turned first and mirrored after, as the server does it.
const pictureStyle = computed(() => ({
	width: px(original.width),
	height: px(original.height),
	transform: `translate(-50%, -50%) scale(${mirrored.value ? -1 : 1}, ${flipped.value ? -1 : 1}) rotate(${rotate.value}deg)`,
}));

const observer = new ResizeObserver(([entry]) => {
	if (entry) {
		room.value = { width: Math.max(1, entry.contentRect.width), height: Math.max(1, entry.contentRect.height) };
	}
});
onMounted(() => {
	dialog.value?.showModal();
	window.addEventListener('keydown', escape);
	if (stage.value) {
		observer.observe(stage.value);
	}
});
onBeforeUnmount(() => {
	observer.disconnect();
	window.removeEventListener('keydown', escape);
});

function turn(degrees: number): void {
	rotate.value = (rotate.value + degrees + 360) % 360;
	setShape(shape.value);
}

function setShape(value: number): void {
	shape.value = value;
	box.value = largestBox(area.value, value);
}

function drag(event: PointerEvent): void {
	const target = event.currentTarget as HTMLElement;
	const corner = (event.target as HTMLElement).dataset.corner as Corner | undefined;
	const before = box.value;
	const from = { x: event.clientX, y: event.clientY };
	const move = (moved: PointerEvent): void => {
		const dx = (moved.clientX - from.x) / scale.value;
		const dy = (moved.clientY - from.y) / scale.value;
		box.value = corner ? resizeBox(before, corner, dx, dy, area.value, shape.value) : moveBox(before, dx, dy, area.value);
	};
	const stop = (): void => {
		target.removeEventListener('pointermove', move);
		target.removeEventListener('pointerup', stop);
		target.removeEventListener('pointercancel', stop);
	};
	target.setPointerCapture(event.pointerId);
	target.addEventListener('pointermove', move);
	target.addEventListener('pointerup', stop);
	target.addEventListener('pointercancel', stop);
}

function press(event: KeyboardEvent): void {
	const direction = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
	if (direction === undefined) {
		return;
	}
	event.preventDefault();
	const step = Math.max(1, Math.round(Math.max(area.value.width, area.value.height) / 100));
	const [dx = 0, dy = 0] = direction.map((part) => part * step);
	box.value = event.shiftKey
		? resizeBox(box.value, 'se', dx, dy, area.value, shape.value)
		: moveBox(box.value, dx, dy, area.value);
}

async function save(asCopy: boolean): Promise<void> {
	isSaving.value = true;
	problem.value = '';
	const change = {
		rotate: rotate.value,
		flipHorizontal: mirrored.value,
		flipVertical: flipped.value,
		crop: crop.value,
		maxWidth: limit.value,
		maxHeight: limit.value,
		asCopy,
	};
	try {
		await library.editImage(props.file, change, !asCopy && questions.value.length > 0);
		dialog.value?.close();
	} catch (error) {
		if (!ask(error)) {
			problem.value = explain(error);
		}
	} finally {
		isSaving.value = false;
	}
	if (questions.value.length > 0) {
		await nextTick();
		cancelButton.value?.focus();
	}
}

/** The first Cancel, or Escape, answers the question; what was edited stays. */
function cancel(event: Event): void {
	if (questions.value.length > 0) {
		event.preventDefault();
		if (!isGoingOn.value) {
			questions.value = [];
		}
	} else if (event.type === 'click') {
		dialog.value?.close();
	}
}

/** Before the browser sees it, which closes a dialog at the second Escape whatever the page says. */
function escape(event: KeyboardEvent): void {
	if (event.key === 'Escape') {
		cancel(event);
	}
}
</script>

<template>
	<dialog ref="dialog" class="editor" :aria-label="t('editImage')" @cancel="cancel" @close="emit('close')">
		<div class="editor-bar is-top">
			<strong>{{ file.name }}</strong>
			<button ref="cancelButton" type="button" class="button" :disabled="isGoingOn" @click="cancel">{{ t('cancel') }}</button>
			<button v-if="library.may('Copy')" type="button" class="button" :disabled="!isChanged || isSaving || isHeld" @click="save(true)">{{ t('saveCopy') }}</button>
			<button type="button" class="button is-main" :disabled="!isChanged || isSaving || isHeld" @click="save(false)">
				{{ questions.length > 0 ? goOnText(questions, t) : t('save') }}
			</button>
			<QuestionList v-if="questions.length > 0" :questions="questions" />
			<p v-if="problem" role="alert" class="problem">{{ problem }}</p>
		</div>
		<div class="editor-stage">
			<div ref="stage" class="editor-room">
				<div class="editor-frame" :style="frameStyle">
					<img :src="source" alt="" :style="pictureStyle" draggable="false" />
					<div class="crop" :style="boxStyle" tabindex="0" role="group" :aria-label="t('cropBox')" @pointerdown.prevent="drag" @keydown="press">
						<i v-for="corner in CORNERS" :key="corner" :data-corner="corner" />
					</div>
				</div>
			</div>
		</div>
		<div class="editor-bar">
			<button type="button" class="button is-square" :aria-label="t('turnLeft')" :title="t('turnLeft')" @click="turn(-90)"><AppIcon name="turnLeft" /></button>
			<button type="button" class="button is-square" :aria-label="t('turnRight')" :title="t('turnRight')" @click="turn(90)"><AppIcon name="turnRight" /></button>
			<button type="button" class="button is-square" :aria-label="t('mirror')" :title="t('mirror')" :aria-pressed="mirrored" @click="mirrored = !mirrored">
				<AppIcon name="mirror" />
			</button>
			<button type="button" class="button is-square" :aria-label="t('flip')" :title="t('flip')" :aria-pressed="flipped" @click="flipped = !flipped">
				<AppIcon name="flip" />
			</button>
			<span class="editor-shapes" role="group" :aria-label="t('shape')">
				<button v-for="{ value, name } in SHAPES" :key="value" type="button" class="button" :aria-pressed="shape === value" @click="setShape(value)">
					{{ name || t('free') }}
				</button>
			</span>
			<span class="select">
				<select v-model.number="longestSide" class="input" :aria-label="t('largest')">
					<option :value="0">{{ t('keepSize') }}</option>
					<option v-for="side in SIDES" :key="side" :value="side">{{ side }} px</option>
				</select>
				<AppIcon name="down" />
			</span>
			<output>{{ result }}</output>
		</div>
	</dialog>
</template>
