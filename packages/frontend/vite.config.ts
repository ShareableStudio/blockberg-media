/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @license   MIT (see LICENSE)
 */

import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

const banner = '/*! Blockberg Media | (c) 2026 Shareable.Studio | MIT | app.js contains Vue, (c) Evan You, MIT: see NOTICE.md */';

// Two builds into the PHP package: the screens (app.js, app.css) and the picker, one plain script.
export default defineConfig(({ mode }) => ({
	plugins: [vue()],
	define: mode === 'test' ? {} : { 'process.env.NODE_ENV': '"production"' },
	build: {
		outDir: '../core/dist',
		emptyOutDir: mode !== 'picker',
		target: 'es2022',
		modulePreload: false,
		lib:
			mode === 'picker'
				? { entry: 'src/picker/index.ts', formats: ['iife'], name: 'BlockbergMedia', fileName: () => 'picker.js' }
				: { entry: 'src/app/main.ts', formats: ['es'], fileName: () => 'app.js', cssFileName: 'app' },
		rollupOptions: { output: { banner, exports: 'named' } },
	},
	test: { environment: 'jsdom', include: ['tests/unit/**/*.test.ts'] },
}));
