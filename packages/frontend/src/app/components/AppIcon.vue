<!--
This file is part of Blockberg Media.

@copyright 2026 Shareable.Studio
@author    Yang <yang@shareable.studio>
@link      https://blockberg.dev
@license   MIT (see LICENSE)
-->
<script lang="ts">
const SHAPES = {
	image: 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15.5 9h.01',
	video: 'M3 6h13v12H3zM16 11l5-3v8l-5-3',
	audio: 'M9 18V6l10-2v12M9 18a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0M19 16a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0',
	document: 'M6 3h8l4 4v14H6zM14 3v4h4',
	folder: 'M3 6h6l2 2h10v11H3z',
	upload: 'M12 16V4M7 9l5-5 5 5M4 20h16',
	download: 'M12 4v12M7 11l5 5 5-5M4 20h16',
	link: 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
	search: 'M11 18a7 7 0 1 1 0-14 7 7 0 0 1 0 14M20 20l-4-4',
	plus: 'M12 5v14M5 12h14',
	grid: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
	list: 'M4 6h16M4 12h16M4 18h16',
	check: 'M5 12l5 5L19 7',
	close: 'M6 6l12 12M18 6L6 18',
	arrow: 'M9 6l6 6-6 6',
	down: 'M6 9l6 6 6-6',
	more: 'M5 12h.01M12 12h.01M19 12h.01',
	info: 'M12 21a9 9 0 1 1 0-18 9 9 0 0 1 0 18M12 11v5M12 8h.01',
	menu: 'M4 7h16M4 12h16M4 17h16',
	crop: 'M7 2v15h15M2 7h15v15',
	turnRight: 'M20 11a8 8 0 1 0-2 6M20 4v7h-7',
	turnLeft: 'M4 11a8 8 0 1 1 2 6M4 4v7h7',
	mirror: 'M12 3v18M8 7l-5 10h5zM16 7l5 10h-5z',
	flip: 'M3 12h18M7 8l10-5v5zM7 16l10 5v-5z',
	copy: 'M9 9h11v11H9zM5 15H4V4h11v1',
	duplicate: 'M9 9h11v11H9zM5 15H4V4h11v1M14.5 12v5M12 14.5h5',
	rename: 'M4 20l1-5L16 4l4 4L9 19z',
	move: 'M3 6h6l2 2h10v11H3zM9 14h7M13 11l3 3-3 3',
	delete: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
} as const;

export type IconName = keyof typeof SHAPES;
</script>

<script setup lang="ts">
defineProps<{ name: IconName }>();
</script>

<template>
	<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path :d="SHAPES[name]" /></svg>
</template>
