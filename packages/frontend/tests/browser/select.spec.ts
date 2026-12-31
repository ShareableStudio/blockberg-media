/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */
import type { Locator, Page } from '@playwright/test';
import { arrowOf, pressesOn } from './look';
import { quarters } from './png';
import { expect, openLibrary, test } from './support';

/** Clicks the arrow and says what the field was pressed with. Not every browser tells whether the list of the system is open. */
async function pressArrow(page: Page, field: Locator): Promise<string | undefined> {
	const pressed = await pressesOn(field);
	const { x, y } = await arrowOf(field);
	await page.mouse.click(x, y);

	return pressed();
}

test('gives a click on the arrow of a field to the field', async ({ page, lib, disk }) => {
	disk.put('cat.png', quarters(60, 40));
	const screens = await openLibrary(page, lib);
	for (const name of ['Type', 'Sort']) {
		expect(await pressArrow(page, page.getByLabel(name, { exact: true })), name).toBe('mouse');
		await page.keyboard.press('Escape');
	}

	await screens.choose('cat.png');
	await screens.details.getByRole('button', { name: 'Edit picture' }).click();
	expect(await pressArrow(page, screens.dialog.locator('select')), 'The sizes in the editor').toBe('mouse');
});

test('opens the list in our own style with a click on its arrow', async ({ page, lib }) => {
	await openLibrary(page, lib);
	test.skip(!(await page.evaluate(() => CSS.supports('appearance', 'base-select'))), 'This browser shows the list of the system');
	const sort = page.getByLabel('Sort');
	const { x, y } = await arrowOf(sort);

	await page.mouse.click(x, y);
	await expect.poll(() => sort.evaluate((select) => select.matches(':open'))).toBe(true);
	await sort.getByRole('option', { name: 'Name' }).click();

	await expect(sort).toHaveValue('name');
	await expect.poll(() => sort.evaluate((select) => select.matches(':open'))).toBe(false);
});

test('has no stop for the keyboard at an arrow, and says nothing of it to screen readers', async ({ page, lib }) => {
	await openLibrary(page, lib);
	const type = page.getByLabel('Type');
	await type.focus();

	await page.keyboard.press('Tab');

	await expect(page.getByLabel('Sort')).toBeFocused();
	await expect(type.locator('xpath=following-sibling::*[1]')).toHaveAttribute('aria-hidden', 'true');
	await expect(type).toHaveAccessibleName('Type');
});

test('shows one arrow only in each field', async ({ page, lib }) => {
	await openLibrary(page, lib);

	for (const name of ['Type', 'Sort']) {
		const field = page.getByLabel(name, { exact: true });
		expect(await field.evaluate((select) => getComputedStyle(select).backgroundImage)).toBe('none');
		expect(['none', 'base-select']).toContain(await field.evaluate((select) => getComputedStyle(select).appearance));
		await expect(field.locator('xpath=following-sibling::*')).toHaveCount(1);
	}
});
