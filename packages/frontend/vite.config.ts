/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import vue from '@vitejs/plugin-vue';
import type { Plugin } from 'vite';
import { defineConfig } from 'vitest/config';

/** Says whose files these are, in the built files too. Added last: the minifier drops comments. */
const banner = (): Plugin => ({
	name: 'banner',
	enforce: 'post',
	generateBundle: {
		order: 'post',
		handler(_options, bundle) {
			for (const file of Object.values(bundle)) {
				const vue = file.fileName === 'app.js' ? ' | Contains Vue, (c) Evan You, MIT: see NOTICE.md' : '';
				const line = `/*! Blockberg Media | (c) 2026 Shareable.Studio | Yang <yang@shareable.studio> | https://blockberg.dev | MIT${vue} */\n`;
				if (file.type === 'chunk') {
					file.code = line + file.code;
				} else if (file.fileName.endsWith('.css')) {
					file.source = line + String(file.source);
				}
			}
		},
	},
});

// Two builds into the PHP package: the screens (app.js, app.css) and the picker, one plain script.
export default defineConfig(({ mode }) => ({
	plugins: [vue(), banner()],
	define: mode === 'test' ? {} : { 'process.env.NODE_ENV': '"production"' },
	// LightDark in lightningcss. Its replacement of light-dark() needs a color-scheme without a variable, and ours has one.
	css: { lightningcss: { exclude: 1 << 20 } },
	build: {
		outDir: '../core/dist',
		emptyOutDir: mode !== 'picker',
		target: 'es2022',
		modulePreload: false,
		lib:
			mode === 'picker'
				? { entry: 'src/picker/index.ts', formats: ['iife'], name: 'BlockbergMedia', fileName: () => 'picker.js' }
				: { entry: 'src/app/main.ts', formats: ['es'], fileName: () => 'app.js', cssFileName: 'app' },
		rollupOptions: { output: { exports: 'named' } },
	},
	test: { environment: 'jsdom', include: ['tests/unit/**/*.test.ts'] },
}));
