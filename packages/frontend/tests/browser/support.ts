/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { expect, test as base, type FrameLocator, type JSHandle, type Locator, type Page, type Response } from '@playwright/test';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, statSync, utimesSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export { expect };

/** runtime/browser, which the site of the tests serves its libraries from (compose.yaml mounts the repository). */
const BROWSER_FOLDER = fileURLToPath(new URL('../../../../runtime/browser', import.meta.url));

/** Messages that a test expects the browser to print, for example the answer 409 of a name that exists. */
export class Messages {
	readonly found: string[] = [];
	private allowed: RegExp[] = [];

	allow(...patterns: RegExp[]): void {
		this.allowed.push(...patterns);
	}

	add(message: string): void {
		if (!this.allowed.some((pattern) => pattern.test(message))) {
			this.found.push(message);
		}
	}
}

/** Where the files of a library are, and what is in them. */
export class Disk {
	constructor(readonly folder: string) {}

	put(name: string, content: Buffer | string): this {
		const file = join(this.folder, name);
		mkdirSync(dirname(file), { recursive: true });
		writeFileSync(file, content);

		return this;
	}

	/** Sets the time of change, in seconds since 1970, so that "newest" has an order. */
	touch(name: string, seconds: number): this {
		utimesSync(join(this.folder, name), seconds, seconds);

		return this;
	}

	folderOf(name: string): this {
		mkdirSync(join(this.folder, name), { recursive: true });

		return this;
	}

	has(name: string): boolean {
		return existsSync(join(this.folder, name));
	}

	read(name: string): Buffer {
		return readFileSync(join(this.folder, name));
	}

	size(name: string): number {
		return statSync(join(this.folder, name)).size;
	}

	/** The names of the files and folders in a folder, without the folder of the library for its own data. */
	list(name = ''): string[] {
		const folder = join(this.folder, name);

		return existsSync(folder) ? readdirSync(folder).filter((entry) => !entry.startsWith('.')).sort() : [];
	}
}

interface Fixtures {
	/** The name of the library of this test, used by no other test. */
	lib: string;
	disk: Disk;
	messages: Messages;
}

const slug = (text: string): string => text.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 28);

export const test = base.extend<Fixtures>({
	// Playwright reads the fixtures a function needs from its first parameter, so it has to be a pattern, even an empty one.
	// eslint-disable-next-line no-empty-pattern
	lib: async ({}, use, info) => {
		const hash = createHash('sha1').update(info.titlePath.join('|') + info.project.name + info.repeatEachIndex).digest('hex').slice(0, 8);
		await use(`${slug(info.title)}-${hash}`);
	},

	// Automatic, so that the folder of a test that only reads is removed too.
	disk: [async ({ lib }, use) => {
		const folder = join(BROWSER_FOLDER, lib);
		rmSync(folder, { recursive: true, force: true });
		mkdirSync(folder, { recursive: true });
		await use(new Disk(folder));
		// The server may still be writing a thumbnail when the test ends.
		rmSync(folder, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 });
	}, { auto: true }],

	// Every test fails on a console error, a script error or a violation of the content security policy.
	messages: [
		async ({ page }, use) => {
			const messages = new Messages();
			await page.addInitScript(() => {
				document.addEventListener('securitypolicyviolation', (event) => {
					console.error(`CSP violation: ${event.violatedDirective} ${event.blockedURI}`);
				});
			});
			page.on('console', (message) => {
				// Firefox warns about layout that Playwright's own evaluation forced.
				if ((message.type() === 'error' || message.type() === 'warning') && !message.text().includes('debugger eval code')) {
					messages.add(`console ${message.type()}: ${message.text()}`);
				}
			});
			page.on('pageerror', (error) => messages.add(`script error: ${error.message}`));
			await use(messages);
			expect(messages.found, 'The browser printed errors').toEqual([]);
		},
		{ auto: true },
	],
});

/** Opens the screens of a library and waits until the first list is there. */
export async function openLibrary(page: Page, lib: string, values: Record<string, string> = {}): Promise<Screens> {
	const query = new URLSearchParams({ r: 'app', lib, ...values });
	await page.goto(`/media.php?${query}`);
	const screens = new Screens(page);
	await screens.ready();

	return screens;
}

/** The parts of the screens, found the way a user finds them. */
export class Screens {
	constructor(readonly page: Page) {}

	get root(): Locator {
		return this.page.locator('.media');
	}

	get main(): Locator {
		return this.page.locator('main.main');
	}

	get tiles(): Locator {
		return this.page.locator('.tile');
	}

	tile(name: string): Locator {
		return this.page.getByRole('option', { name, exact: true });
	}

	get folders(): Locator {
		return this.page.locator('.folder');
	}

	folderCard(name: string): Locator {
		return this.page.locator('.folder', { has: this.page.getByRole('button', { name, exact: true }) });
	}

	get tree(): Locator {
		return this.page.getByRole('navigation', { name: /^(Folders|Thư mục)$/ });
	}

	get crumbs(): Locator {
		return this.page.locator('.crumbs');
	}

	get details(): Locator {
		return this.page.locator('aside.details');
	}

	get dialog(): Locator {
		return this.page.locator('dialog[open]');
	}

	get search(): Locator {
		return this.page.getByRole('searchbox');
	}

	get notice(): Locator {
		return this.page.locator('.notice');
	}

	async ready(): Promise<void> {
		await expect(this.root).toBeVisible();
		await expect(this.main).toHaveAttribute('aria-busy', 'false');
	}

	async names(): Promise<string[]> {
		return this.tiles.evaluateAll((tiles) => tiles.map((tile) => tile.getAttribute('aria-label') ?? ''));
	}

	async open(folder: string): Promise<void> {
		await this.folderCard(folder).getByRole('button', { name: folder, exact: true }).click();
		await expect(this.crumbs.locator('strong')).toHaveText(folder);
		await expect(this.main).toHaveAttribute('aria-busy', 'false');
	}

	async choose(name: string): Promise<void> {
		await this.tile(name).click();
		await expect(this.tile(name)).toHaveAttribute('aria-selected', 'true');
	}

	/** A button of the dialog that is open. */
	button(name: string | RegExp): Locator {
		return this.dialog.getByRole('button', typeof name === 'string' ? { name, exact: true } : { name });
	}
}

/** Where every folder card and every tile is, and how large. */
export async function places(page: Page): Promise<string[]> {
	return page.locator('.folder, .tile').evaluateAll((items) => items.map((item) => {
		const { x, y, width, height } = item.getBoundingClientRect();
		const name = item.getAttribute('aria-label') ?? item.textContent?.trim();

		return `${name}: ${[x, y, width, height].map((value) => value.toFixed(1)).join(' ')}`;
	}));
}

/**
 * The answer to the save that carries both texts. Each field is saved when it is left, so "Saved" can still be about
 * the first one. Call it before the last field is left.
 */
export async function savedDetails(page: Page, alt: string, caption: string): Promise<Response> {
	const answer = await page.waitForResponse((response) => {
		if (!response.url().includes('r=details')) {
			return false;
		}
		const values = response.request().postDataJSON() as { alt: string; caption: string };

		return values.alt === alt && values.caption === caption;
	});
	expect(answer.status()).toBe(200);
	await answer.finished();

	return answer;
}

/** A file made of this content, as a user's disk would hand it to a file field or a drop. */
export function upload(name: string, content: Buffer, mimeType = 'image/png'): { name: string; mimeType: string; buffer: Buffer } {
	return { name, mimeType, buffer: content };
}

/** What a browser puts in a drag that carries files. */
export async function transferOf(page: Page, files: { name: string; mimeType: string; buffer: Buffer }[]): Promise<JSHandle<DataTransfer>> {
	return page.evaluateHandle((list) => {
		const data = new DataTransfer();
		for (const { name, mimeType, base64 } of list) {
			const bytes = Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
			data.items.add(new File([bytes], name, { type: mimeType }));
		}

		return data;
	}, files.map(({ name, mimeType, buffer }) => ({ name, mimeType, base64: buffer.toString('base64') })));
}

/** Drops files on the screens: the drag events that a browser sends, with the files in them. */
export async function dropFiles(page: Page, files: { name: string; mimeType: string; buffer: Buffer }[]): Promise<void> {
	const transfer = await transferOf(page, files);
	const target = page.locator('.media');
	await target.dispatchEvent('dragenter', { dataTransfer: transfer });
	await target.dispatchEvent('dragover', { dataTransfer: transfer });
	await target.dispatchEvent('drop', { dataTransfer: transfer });
}

/** A pop-up that the page has of its own, with the library in it (the option `into`). */
export interface Popup {
	/** The element that the library fills. */
	body: Locator;
	frame: Locator;
	screens: FrameLocator;
	/** Empty until open() has an answer, then that answer as JSON. */
	answer: Locator;
}

/** On page.html, once it has the picker. The same id again opens in the same pop-up. */
export async function openInPopup(page: Page, options: Record<string, unknown> = {}, id = 'popup', tag: 'section' | 'dialog' = 'section'): Promise<Popup> {
	await page.evaluate(({ options, id, tag }) => {
		if (document.getElementById(id) === null) {
			const popup = document.createElement(tag);
			popup.id = id;
			popup.style.cssText = 'width: 800px; max-width: 100%; box-sizing: border-box; padding: 0; border: 0';
			popup.innerHTML = '<h2>A pop-up of the page</h2><div class="body" style="height: 480px"></div>';
			const answer = document.createElement('output');
			answer.id = `${id}-answer`;
			document.body.prepend(popup, answer);
			if (popup instanceof HTMLDialogElement) {
				popup.showModal();
			}
		}
		const answer = document.getElementById(`${id}-answer`) as HTMLElement;
		answer.textContent = '';
		const { BlockbergMedia } = window as unknown as { BlockbergMedia: { open: (options: object) => Promise<unknown> } };
		void BlockbergMedia.open({ ...options, into: document.querySelector(`#${id} .body`) }).then((chosen) => {
			answer.textContent = JSON.stringify(chosen);
		});
	}, { options, id, tag });

	return {
		body: page.locator(`#${id} .body`),
		frame: page.locator(`#${id} iframe`),
		screens: page.frameLocator(`#${id} iframe`),
		answer: page.locator(`#${id}-answer`),
	};
}
