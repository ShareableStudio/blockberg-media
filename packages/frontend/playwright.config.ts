/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { defineConfig, devices } from '@playwright/test';

// The site is started by compose.yaml (make browser-test).
export default defineConfig({
	testDir: 'tests/browser',
	fullyParallel: true,
	forbidOnly: !!process.env.CI,
	retries: 0,
	reporter: 'list',
	use: { baseURL: 'http://localhost:8000', locale: 'en-US', trace: 'retain-on-failure' },
	projects: [
		{ name: 'chromium', use: { ...devices['Desktop Chrome'] }, testIgnore: /phone/ },
		{ name: 'firefox', use: { ...devices['Desktop Firefox'] }, testIgnore: /phone/ },
		{ name: 'webkit', use: { ...devices['Desktop Safari'] }, testIgnore: /phone/ },
		{ name: 'phone', use: { ...devices['Pixel 7'] }, testMatch: /phone\.spec\.ts/ },
	],
});
