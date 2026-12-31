<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch, watchEffect } from 'vue';
import { nameOf, stepsTo } from '../core/paths';
import type { SortKey } from '../core/library';
import type { TextKey } from '../core/i18n';
import type { Kind, MediaFile, MediaFolder, Permission, PickerRequest } from '../core/types';
import { createActions, type Action } from './actions';
import AppIcon from './components/AppIcon.vue';
import ContextMenu, { type Menu } from './components/ContextMenu.vue';
import DetailsPanel from './components/DetailsPanel.vue';
import FileGrid from './components/FileGrid.vue';
import FolderCard from './components/FolderCard.vue';
import FolderNode from './components/FolderNode.vue';
import ImageEditor from './components/ImageEditor.vue';
import ItemDialogs, { type Task } from './components/ItemDialogs.vue';
import UploadStatus from './components/UploadStatus.vue';
import { createContext } from './context';
import type { Look } from './look';
import { remember, remembered } from './memory';

const props = defineProps<{ address: string; folder: string; picker: PickerRequest | null; look: Look }>();
const context = createContext(props.address, props.picker);
const { library, locale, notice, t, explain } = context;

const KINDS: Record<Kind, TextKey> = { image: 'typeImage', video: 'typeVideo', audio: 'typeAudio', document: 'typeDocument' };
const SORTS: Record<SortKey, TextKey> = { newest: 'sortNewest', name: 'sortName', largest: 'sortLargest' };

const view = ref(remembered('view') === 'list' ? 'list' : 'grid');
const task = ref<Task | null>(null);
const editing = ref<MediaFile | null>(null);
/** How many there were, as keys. */
const opened = ref(0);
const edited = ref(0);
const actions = createActions(context, start, edit);
const menu = shallowRef<Menu | null>(null);
/** The folder whose "…" menu is open. */
const expanded = ref('');
const treeIsOpen = ref(false);
const detailsAreHidden = ref(false);
const grid = ref<InstanceType<typeof FileGrid>>();
const fileField = ref<HTMLInputElement>();
const dragDepth = ref(0);
let searchTimer = 0;
let menus = 0;

const folderName = computed(() => nameOf(library.folder) || t('library'));
/** Without a title of its own the page still needs a name, for screen readers. */
const heading = computed(() => (props.look.title === null ? 'Blockberg Media' : props.look.title || t('library')));
const single = computed(() => (library.chosen.length === 1 ? library.chosen[0] : undefined));
const detailed = computed(() => library.files.find(({ id }) => id === library.asked) ?? single.value);
const details = ref<InstanceType<typeof DetailsPanel>>();
const canInsert = computed(() => library.chosen.length > 0 && (props.picker?.multiple === true || library.chosen.length === 1));
/** A list of types from the page that opened the picker is a promise to it: the user can't widen it. */
const kinds = computed(() => (library.types.length > 0 ? [] : (Object.keys(library.settings?.types ?? {}) as Kind[])));
const accept = computed(() =>
	Object.entries(library.settings?.types ?? {})
		.filter(([kind]) => library.types.length === 0 || library.types.includes(kind) || library.types.some((type) => type.startsWith(kind + '/')))
		.flatMap(([, extensions]) => extensions.map((extension) => '.' + extension))
		.join(','),
);

const savedSort = remembered('sort');
if (savedSort !== null && savedSort in SORTS) {
	library.sort = savedSort as SortKey;
}
void library.start(props.folder);
watchEffect(() => {
	if (props.look.title === '') {
		document.title = heading.value;
	}
});

/** Every dialog is a new one: the browser says only later that the one before was closed, which must not end this one. */
function start(next: Task): void {
	noteFocus();
	task.value = next;
	opened.value++;
}

function edit(file: MediaFile): void {
	noteFocus();
	editing.value = file;
	edited.value++;
}

function endTask(): void {
	task.value = null;
	void refocus();
}

function endEditing(): void {
	editing.value = null;
	void refocus();
}

let wasInDetails = false;
function noteFocus(): void {
	wasInDetails = (details.value?.$el as HTMLElement | undefined)?.contains(document.activeElement) ?? false;
}

/** The browser gives the focus back to where it was. After another name, that is no longer on the page. */
async function refocus(): Promise<void> {
	await nextTick();
	if (document.activeElement !== document.body) {
		return;
	}
	if (wasInDetails) {
		details.value?.focus();
	} else if (detailed.value) {
		grid.value?.focusFile(detailed.value);
	}
}

function open(folder: string): void {
	window.clearTimeout(searchTimer);
	treeIsOpen.value = false;
	expanded.value = '';
	void library.open(folder);
}

function search(): void {
	window.clearTimeout(searchTimer);
	searchTimer = window.setTimeout(() => library.load(), 250);
}

function sort(): void {
	remember('sort', library.sort);
	void library.load();
}

function show(value: 'grid' | 'list'): void {
	view.value = value;
	remember('view', value);
}

function use(file: MediaFile): void {
	if (props.picker !== null) {
		context.insert([file]);
	} else if (library.isEditable(file) && library.may('EditImage')) {
		edit(file);
	} else {
		detailsAreHidden.value = false;
	}
}

function askToDelete(): void {
	actions
		.ofFiles(library.chosen)
		.find(({ text }) => text === 'delete')
		?.run?.();
}

function pickFiles(event: Event): void {
	const field = event.target as HTMLInputElement;
	context.upload(field.files ?? []);
	field.value = '';
}

function enter(event: DragEvent): void {
	if (event.dataTransfer?.types.includes('Files')) {
		event.preventDefault();
		dragDepth.value++;
	}
}

function drop(event: DragEvent): void {
	dragDepth.value = 0;
	context.upload(event.dataTransfer?.files ?? []);
}

function press(event: KeyboardEvent): void {
	if (event.key !== 'Escape') {
		return;
	}
	// Dialogs close themselves, and only then would the library close too.
	if (event.defaultPrevented || document.querySelector('dialog[open]')) {
		return;
	}
	if (treeIsOpen.value) {
		treeIsOpen.value = false;
	} else if (props.picker !== null) {
		context.leave();
	}
}

/** The keys for a menu, which not every system has. Where we have no menu, the browser still opens its own. */
function askForMenu(event: KeyboardEvent): void {
	if (event.key !== 'ContextMenu' && !(event.key === 'F10' && event.shiftKey)) {
		return;
	}
	const isOurs = document.activeElement?.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true })) === false;
	if (isOurs) {
		event.preventDefault();
	}
}
// On the window: right after opening, nothing in the page has the focus yet.
onMounted(() => {
	window.addEventListener('pointerdown', forgetMenu, true);
	window.addEventListener('keydown', forgetMenu, true);
	window.addEventListener('keydown', press);
	window.addEventListener('keydown', askForMenu);
});
onBeforeUnmount(() => {
	window.removeEventListener('pointerdown', forgetMenu, true);
	window.removeEventListener('keydown', forgetMenu, true);
	window.removeEventListener('keydown', press);
	window.removeEventListener('keydown', askForMenu);
});

/** Where a menu goes that was asked for with this event, which then is ours and not the browser's. */
function placeOf(event: MouseEvent): Pick<Menu, 'x' | 'y' | 'from' | 'byKey'> & { item: HTMLElement } {
	event.preventDefault();
	expanded.value = '';
	const item = event.currentTarget as HTMLElement;
	const { left, bottom } = item.getBoundingClientRect();
	// For a key Chromium says "mouse" too, but with button -1. Our own event has no pointer at all. With Ctrl it is a click on a Mac.
	const { button, ctrlKey, pointerType } = event as PointerEvent;
	const byKey = pointerType !== 'touch' && pointerType !== 'pen' && (button === -1 || (button === 0 && !ctrlKey && !pointerType));

	return {
		item,
		x: byKey ? left : event.clientX,
		y: byKey ? bottom + 4 : event.clientY,
		from: item.querySelector<HTMLElement>(':scope > .folder-open, :scope > .node-name') ?? item,
		byKey,
	};
}

/** The entries are settled when it opens: what is chosen later must not become what Delete is about. */
function openMenu(event: MouseEvent, label: string, actions: Action[], isMarked = false): void {
	if (actions.length > 0) {
		const { item, ...place } = placeOf(event);
		menu.value = { ...place, key: ++menus, label, actions, marked: isMarked ? item : null };
	}
}

function openFileMenu(event: MouseEvent, file: MediaFile): void {
	const isOneOfMany = library.chosen.length > 1;
	if (isOneOfMany && library.isChosen(file)) {
		openMenu(event, t('chosen', { count: library.chosen.length }), actions.ofFiles(library.chosen));

		return;
	}
	// Several files for the page that opened the picker, or ticked one by one with a finger: too much work to lose.
	const isKept = isOneOfMany && (props.picker?.multiple === true || (event as PointerEvent).pointerType === 'touch');
	if (!isKept && !library.isChosen(file)) {
		library.choose(file);
		detailsAreHidden.value ||= isNarrow();
	}
	const information: Action = { text: 'information', icon: 'info', run: () => void inform(file) };
	openMenu(event, t('actions', { name: file.name }), [information, ...actions.ofFile(file)], isKept);
}

function folderActions(folder: Pick<MediaFolder, 'id' | 'name'>, can?: Permission[]): Action[] {
	return [{ text: 'open', icon: 'folder', run: () => open(folder.id) }, ...actions.ofFolder(folder, can)];
}

/** Permissions may differ from folder to folder, so they are asked for first: entries that came later would move the others. */
async function openTreeMenu(event: MouseEvent, folder: Pick<MediaFolder, 'id' | 'name'>): Promise<void> {
	const { item, ...place } = placeOf(event);
	const { top } = item.getBoundingClientRect();
	const key = ++menus;
	menu.value = null;
	// Without an answer, or with a late one, there is only Open.
	const none: Permission[] = [];
	const can = await Promise.race([
		library.permissionsIn(folder.id).catch(() => none),
		new Promise<Permission[]>((resolve) => window.setTimeout(resolve, 1000, none)),
	]);
	// Meanwhile the user may have gone on, or the folder may have moved.
	if (key === menus && item.isConnected && item.getBoundingClientRect().top === top) {
		menu.value = { ...place, key, label: t('actions', { name: folder.name }), actions: folderActions(folder, can), marked: item };
	}
}

/** One that is replaced says so too, and by then the next one may be open. */
function closeMenu(closed: Menu): void {
	if (menu.value?.key === closed.key) {
		menu.value = null;
	}
}

/** Another press means that a menu which is still waited for is no longer wanted. */
function forgetMenu(): void {
	menus++;
}

/** On the empty space only: a heading, a button or a text that was selected has the menu of the browser. */
function openPlaceMenu(event: MouseEvent): void {
	const target = event.target as Element;
	const isEmpty = target.matches('.main, .folders, .tiles') || target.closest('.empty') !== null;
	if (!isEmpty || library.failure !== null || (hadSelection && window.getSelection()?.containsNode(target, true))) {
		return;
	}
	const list: Action[] = [];
	if (library.may('CreateFolder')) {
		list.push({ text: 'newFolder', icon: 'plus', run: () => start({ type: 'create' }) });
	}
	if (library.may('Upload')) {
		list.push({ text: 'upload', icon: 'upload', run: () => fileField.value?.click() });
	}
	openMenu(event, t('actions', { name: folderName.value }), list);
}

/** Before the button goes down: on a Mac the browser itself selects the word that is right-clicked. */
let hadSelection = false;
function noteSelection(): void {
	hadSelection = window.getSelection()?.isCollapsed === false;
}

async function inform(file: MediaFile): Promise<void> {
	library.asked = file.id;
	detailsAreHidden.value = false;
	await nextTick();
	details.value?.focus();
}
watch(() => library.chosen.map(({ id }) => id).join('\n'), () => (library.asked = ''));

function closeDetails(file: MediaFile): void {
	detailsAreHidden.value = true;
	library.asked = '';
	grid.value?.focusFile(file);
}

function isNarrow(): boolean {
	return window.matchMedia('(max-width: 1000px)').matches;
}

/**
 * Ticking a box leaves closed details closed. Where they lie over the files it closes them too: ticking several boxes
 * must not bring them up each time.
 */
function showDetails(event: MouseEvent): void {
	const isTicking = event.target instanceof Element && event.target.closest('.tile-box') !== null;
	detailsAreHidden.value = isTicking && (detailsAreHidden.value || isNarrow());
}
</script>

<template>
	<div
		class="media"
		@dragenter="enter"
		@dragover.prevent
		@dragleave="dragDepth = Math.max(0, dragDepth - 1)"
		@drop.prevent="drop"
	>
		<header class="head">
			<button type="button" class="button is-quiet is-square only-small" :aria-label="t('showFolders')" :aria-expanded="treeIsOpen" @click="treeIsOpen = true">
				<AppIcon name="menu" />
			</button>
			<h1 v-if="look.title === null && look.logo === null">Blockberg Media</h1>
			<h1 v-else class="is-own" :class="{ 'is-empty': look.title === '' && look.logo === null }">
				<img v-if="look.logo !== null" :src="look.logo" alt="" />
				<span :class="{ offscreen: look.title === '' }">{{ heading }}</span>
			</h1>
			<label class="search">
				<AppIcon name="search" />
				<input
					v-model="library.search"
					type="search"
					class="input"
					:placeholder="t('search', { name: folderName })"
					:aria-label="t('search', { name: folderName })"
					@input="search"
				/>
			</label>
			<button v-if="picker === null && !look.hasFixedLocale" type="button" class="button only-large" @click="context.setLocale(locale === 'vi' ? 'en' : 'vi')">
				{{ t('switchLanguage') }}
			</button>
			<button v-if="library.may('CreateFolder')" type="button" class="button" :aria-label="t('newFolder')" @click="start({ type: 'create' })">
				<AppIcon name="plus" /><span class="only-large">{{ t('newFolder') }}</span>
			</button>
			<template v-if="library.may('Upload')">
				<button
					v-if="library.settings?.uploadFromUrl"
					type="button"
					class="button is-square"
					:aria-label="t('uploadUrl')"
					:title="t('uploadUrl')"
					@click="start({ type: 'address' })"
				>
					<AppIcon name="link" />
				</button>
				<button type="button" class="button is-main" @click="fileField?.click()"><AppIcon name="upload" />{{ t('upload') }}</button>
				<input ref="fileField" type="file" multiple hidden :accept="accept" @change="pickFiles" />
			</template>
			<button v-if="picker !== null && !picker.hasFrame" type="button" class="button is-quiet is-square" :aria-label="t('close')" @click="context.leave()">
				<AppIcon name="close" />
			</button>
		</header>

		<nav class="side" :class="{ 'is-open': treeIsOpen }" :aria-label="t('folders')">
			<ul v-if="library.settings !== null" class="tree">
				<FolderNode path="" :name="t('library')" :selected="library.folder" @select="open" @menu="openTreeMenu" />
			</ul>
			<button v-if="picker === null && !look.hasFixedLocale" type="button" class="button only-small" @click="context.setLocale(locale === 'vi' ? 'en' : 'vi')">
				{{ t('switchLanguage') }}
			</button>
		</nav>
		<div v-if="treeIsOpen" class="shade" @click="treeIsOpen = false" />

		<main class="main" :class="{ 'is-list': view === 'list', 'has-many': library.chosen.length > 1 }" :aria-busy="library.loading" @pointerdown="noteSelection" @contextmenu="openPlaceMenu">
			<div class="bar">
				<nav class="crumbs">
					<button v-if="library.folder !== ''" type="button" @click="open('')">{{ t('library') }}</button>
					<strong v-else>{{ t('library') }}</strong>
					<template v-for="step in stepsTo(library.folder)" :key="step">
						<span aria-hidden="true">/</span>
						<strong v-if="step === library.folder">{{ nameOf(step) }}</strong>
						<button v-else type="button" @click="open(step)">{{ nameOf(step) }}</button>
					</template>
				</nav>
				<span v-if="kinds.length > 1" class="select">
					<select v-model="library.kind" class="input" :aria-label="t('type')" @change="library.load()">
						<option value="">{{ t('typeAll') }}</option>
						<option v-for="kind in kinds" :key="kind" :value="kind">{{ t(KINDS[kind]) }}</option>
					</select>
					<AppIcon name="down" />
				</span>
				<span class="select">
					<select v-model="library.sort" class="input" :aria-label="t('sort')" @change="sort">
						<option v-for="(name, key) in SORTS" :key="key" :value="key">{{ t(name) }}</option>
					</select>
					<AppIcon name="down" />
				</span>
				<button type="button" class="button is-square" :aria-label="t('grid')" :aria-pressed="view === 'grid'" @click="show('grid')"><AppIcon name="grid" /></button>
				<button type="button" class="button is-square" :aria-label="t('list')" :aria-pressed="view === 'list'" @click="show('list')"><AppIcon name="list" /></button>
			</div>

			<div v-if="library.failure !== null" class="empty" role="alert">
				<p>{{ explain(library.failure) }}</p>
				<button type="button" class="button" @click="library.settings === null ? library.start(library.folder) : library.load()">{{ t('retry') }}</button>
			</div>
			<template v-else>
				<template v-if="library.folders.length > 0">
					<h2>{{ t('folders') }}</h2>
					<div class="folders">
						<FolderCard
							v-for="item in library.folders"
							:key="item.id"
							:folder="item"
							:actions="actions.ofFolder(item)"
							:expanded="expanded === item.id"
							@update:expanded="expanded = $event ? item.id : ''"
							@open="open(item.id)"
							@menu="openMenu($event, t('actions', { name: item.name }), folderActions(item), true)"
						/>
					</div>
				</template>
				<template v-if="library.files.length > 0">
					<h2>{{ t('files') }}</h2>
					<FileGrid ref="grid" @use="use" @delete="askToDelete" @menu="openFileMenu" @click="showDetails" />
					<button v-if="library.page < library.pages" type="button" class="button more" :disabled="library.loading" @click="library.load(library.page + 1)">
						{{ t('loadMore') }}
					</button>
				</template>
				<p v-else-if="library.loading" class="quiet" role="status">{{ t('loading') }}…</p>
				<div v-else-if="library.search !== '' || library.kind !== ''" class="empty">
					<p>{{ t('nothingFound') }}</p>
				</div>
				<div v-else-if="library.folders.length === 0" class="empty">
					<AppIcon name="upload" />
					<strong>{{ t('empty') }}</strong>
					<p v-if="library.may('Upload')">{{ t('emptyHint') }}</p>
				</div>
			</template>
		</main>

		<DetailsPanel
			v-if="detailed && !detailsAreHidden"
			ref="details"
			:key="detailed.id"
			:file="detailed"
			:actions="actions.ofFile(detailed)"
			@close="closeDetails(detailed)"
		/>
		<p v-else-if="!detailsAreHidden" class="details-place">{{ t('detailsHint') }}</p>

		<footer class="foot">
			<span>{{ library.chosen.length > 0 ? t('chosen', { count: library.chosen.length }) : t('nothingChosen') }}</span>
			<template v-if="library.chosen.length > 1">
				<button
					v-for="action in actions.ofFiles(library.chosen)"
					:key="action.text"
					type="button"
					class="button is-square"
					:aria-label="t(action.text)"
					:title="t(action.text)"
					@click="action.run?.()"
				>
					<AppIcon :name="action.icon" />
				</button>
			</template>
			<button v-if="library.chosen.length > 0" type="button" class="button" @click="library.clear()"><AppIcon name="close" />{{ t('clear') }}</button>
			<button v-if="picker !== null" type="button" class="button is-main" :disabled="!canInsert" @click="context.insert(library.chosen)">
				{{ library.chosen.length > 1 && picker.multiple ? t('insertMany', { count: library.chosen.length }) : t('insert') }}
			</button>
		</footer>

		<UploadStatus />
		<div class="notice-place" aria-live="polite">
			<p v-if="notice" class="notice" :class="{ 'is-error': notice.isError }">{{ notice.text }}</p>
		</div>
		<div v-if="dragDepth > 0 && library.may('Upload')" class="drop">{{ t('dropHere', { name: folderName }) }}</div>

		<ContextMenu v-if="menu !== null" :key="menu.key" :menu="menu" @close="closeMenu" />
		<ItemDialogs v-if="task !== null" :key="opened" :task="task" @close="endTask" />
		<ImageEditor v-if="editing !== null" :key="edited" :file="editing" @close="endEditing" />
	</div>
</template>
