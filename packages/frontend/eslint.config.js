/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import js from '@eslint/js';
import vue from 'eslint-plugin-vue';
import ts from 'typescript-eslint';

export default ts.config(
	{ ignores: ['node_modules', 'test-results', 'playwright-report'] },
	js.configs.recommended,
	...ts.configs.strict,
	...vue.configs['flat/essential'],
	{ files: ['**/*.vue'], languageOptions: { parserOptions: { parser: ts.parser } } },
	{ files: ['**/*.{ts,vue}'], rules: { 'no-undef': 'off', 'vue/no-v-html': 'error' } },
);
