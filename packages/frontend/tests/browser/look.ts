/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */
import type { Locator, Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import type { Disk } from './support';

/** Red, green, blue from 0 to 255, and how opaque it is from 0 to 1. */
export type Colour = [number, number, number, number];

/** Puts a file of the application beside the media, in a folder the library does not show, and gives its address. */
export function own(disk: Disk, lib: string, name: string, content: Buffer | string): string {
	disk.put(`.look/${name}`, content);

	return `/uploads/${lib}/.look/${name}`;
}

/** The dark theme as docs/theming.md gives it to the readers. */
export function documentedDark(): string {
	const docs = readFileSync(fileURLToPath(new URL('../../../../docs/theming.md', import.meta.url)), 'utf8');
	const css = /## A dark theme\s+```css\n([\s\S]*?)```/.exec(docs)?.[1];
	if (css === undefined) {
		throw new Error('docs/theming.md has no example of a dark theme.');
	}

	return css;
}

/** A browser from before color-mix() and light-dark(): the parts of our stylesheet that ask for them do not apply. */
export async function withoutColorMix(page: Page): Promise<void> {
	await page.route(/[?&]name=app\.css/, async (route) => {
		const answer = await route.fetch();
		const css = await answer.text();
		const old = css.replace(/@supports\s*\(color:\s*(?:color-mix|light-dark)\(/g, '@supports (color:not-there(');
		if (!/color-mix\(/.test(css) || old === css) {
			throw new Error('The stylesheet does not ask for color-mix() any more.');
		}
		await route.fulfill({ response: answer, body: old });
	});
}

/** A colour of an element as the browser computed it, whatever way it writes it. */
export async function colourOf(element: Locator, property: string, pseudo?: string): Promise<Colour> {
	return element.evaluate((node, [name, part]) => {
		const value = getComputedStyle(node, part).getPropertyValue(name as string);
		const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true }) as CanvasRenderingContext2D;
		context.fillStyle = value;
		context.fillRect(0, 0, 1, 1);
		const [red = 0, green = 0, blue = 0, alpha = 0] = context.getImageData(0, 0, 1, 1).data;

		return [red, green, blue, alpha / 255] as [number, number, number, number];
	}, [property, pseudo] as const);
}

export interface Reading {
	what: string;
	ratio: number;
}

/**
 * The contrast of every text that can be seen in an element: of its own words, of fields and of placeholders, on the
 * backgrounds below them. What is switched off has no limit in WCAG and is left out.
 */
export async function contrasts(root: Locator): Promise<Reading[]> {
	return root.evaluate((top) => {
		type Rgba = [number, number, number, number];
		const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true }) as CanvasRenderingContext2D;
		const read = (value: string): Rgba => {
			context.clearRect(0, 0, 1, 1);
			context.fillStyle = value;
			context.fillRect(0, 0, 1, 1);
			const [red = 0, green = 0, blue = 0, alpha = 0] = context.getImageData(0, 0, 1, 1).data;

			return [red, green, blue, alpha / 255];
		};
		const over = (front: Rgba, back: Rgba): Rgba => [0, 1, 2].map((at) => (front[at] as number) * front[3] + (back[at] as number) * (1 - front[3])).concat(1) as Rgba;
		const ground = (element: Element | null): Rgba => {
			if (element === null) {
				return [255, 255, 255, 1];
			}
			const own = read(getComputedStyle(element).backgroundColor);

			// A dialog lies on the page, not on its parent, and has a background of its own.
			return own[3] === 1 ? own : over(own, ground(element.parentElement));
		};
		const light = ([red, green, blue]: Rgba): number => {
			const [r = 0, g = 0, b = 0] = [red, green, blue].map((value) => {
				const part = value / 255;

				return part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4;
			});

			return 0.2126 * r + 0.7152 * g + 0.0722 * b;
		};
		const ratio = (text: Rgba, back: Rgba): number => {
			const [a, b] = [light(over(text, back)), light(back)];

			return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
		};

		const found: { what: string; ratio: number }[] = [];
		for (const element of [top, ...top.querySelectorAll('*')]) {
			const style = getComputedStyle(element);
			if (element.closest(':disabled, option') !== null || !element.checkVisibility({ visibilityProperty: true })) {
				continue;
			}
			const words = [...element.childNodes].filter((node) => node.nodeType === Node.TEXT_NODE).map((node) => node.textContent?.trim()).join(' ').trim();
			const isField = element.matches('input:not([type=file]), textarea, select');
			if (words !== '' || isField) {
				const field = element as HTMLInputElement;
				found.push({ what: `${element.tagName.toLowerCase()}.${element.className} "${words || field.value}"`, ratio: ratio(read(style.color), ground(element)) });
				if (isField && field.placeholder) {
					found.push({ what: `placeholder "${field.placeholder}"`, ratio: ratio(read(getComputedStyle(element, '::placeholder').color), ground(element)) });
				}
			}
		}

		return found;
	});
}

/** The texts that are too weak to read: WCAG AA asks for 4.5 : 1. */
export async function weakTexts(root: Locator): Promise<string[]> {
	const all = await contrasts(root);
	if (all.length === 0) {
		throw new Error('No text was found.');
	}

	return all.filter(({ ratio }) => ratio < 4.5).map(({ what, ratio }) => `${what}: ${ratio.toFixed(2)}`);
}

/** Listens for a press of the mouse or a finger on an element, before the test makes it; ask for the answer afterwards. */
export async function pressesOn(element: Locator): Promise<() => Promise<string | undefined>> {
	await element.evaluate((node: HTMLElement) => {
		node.addEventListener('pointerdown', (event) => (node.dataset.pressedWith = event.pointerType), { once: true });
	});

	return () => element.evaluate((node: HTMLElement) => node.dataset.pressedWith);
}

/** The middle of the arrow beside a field, on the screen. */
export async function arrowOf(field: Locator): Promise<{ x: number; y: number }> {
	const box = await field.locator('xpath=following-sibling::*[1]').boundingBox();
	if (box === null || box.width < 8) {
		throw new Error('The field has no arrow that can be seen.');
	}

	return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}
