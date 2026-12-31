/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { dropFiles, expect, openLibrary, test, upload, type Disk, type Screens } from './support';
import { quarters, readPng, solid } from './png';

/** The floes that are asked before a change, on the screens. The site of the tests makes them from the address. */

const vi = JSON.parse(readFileSync(new URL('../../lang/vi.json', import.meta.url), 'utf8')) as Record<string, string>;

interface Rule {
	on: ('delete' | 'rename' | 'move' | 'edit' | 'upload')[];
	ask?: string;
	refuse?: string;
	lines?: [string, string?][];
	button?: string;
	names?: string[];
}

const withFloes = (...rules: Rule[]): { floes: string } => ({ floes: JSON.stringify(rules) });

/** What was sent as "confirmed" to a route, request by request. */
function confirmedOf(page: Page, route: string): unknown[] {
	const found: unknown[] = [];
	page.on('request', (request) => {
		if (request.method() === 'POST' && new URL(request.url()).searchParams.get('r') === route) {
			found.push((request.postDataJSON() as { confirmed?: unknown }).confirmed);
		}
	});

	return found;
}

/** Holds the answers of a route back until the test lets them go; "fail" answers with an error of the server instead. */
async function hold(page: Page, route: string): Promise<{ arrived: Promise<void>; release: (fail?: boolean) => void }> {
	let arrive!: () => void;
	let release!: (fail?: boolean) => void;
	const arrived = new Promise<void>((done) => (arrive = done));
	const released = new Promise<boolean>((done) => (release = (fail = false) => done(fail)));
	await page.route(
		(url) => url.searchParams.get('r') === route,
		async (handler) => {
			arrive();
			if (await released) {
				await handler.fulfill({ status: 409, contentType: 'application/json', body: '{"error":"It failed.","code":"conflict"}' });
			} else {
				await handler.continue();
			}
		},
		{ times: 1 },
	);

	return { arrived, release };
}

async function openEditor(page: Page, lib: string, disk: Disk, ...rules: Rule[]): Promise<Screens> {
	disk.put('pic.png', quarters(120, 80));
	const screens = await openLibrary(page, lib, withFloes(...rules));
	await screens.choose('pic.png');
	await screens.details.getByRole('button', { name: 'Edit picture' }).click();
	await expect(screens.dialog).toHaveClass(/editor/);
	await page.getByRole('button', { name: 'Turn right' }).click();

	return screens;
}

const sizeOf = (disk: Disk, name: string): [number, number] => {
	const { width, height } = readPng(disk.read(name));

	return [width, height];
};

test.beforeEach(({ messages }) => {
	// The browser prints the answer 409, which is what these tests are about.
	messages.allow(/409/);
});

test.describe('delete', () => {
	test('shows the question with its lines and its button, and deletes after the user went on', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8)).put('dog.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], ask: 'These pages use it:', lines: [['Home', '/pages/1'], ['A page without a link']], button: 'Delete it anyway' }));
		const confirmed = confirmedOf(page, 'delete');
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();

		await screens.button('Delete').click();

		const question = screens.dialog.getByRole('alert');
		await expect(question.locator('p')).toHaveText('These pages use it:');
		await expect(question.locator('li')).toHaveText(['Home', 'A page without a link']);
		await expect(question.getByRole('link')).toHaveCount(1);
		await expect(screens.button('Delete')).toHaveCount(0);
		await expect(screens.button('Cancel')).toBeFocused();
		expect(disk.list()).toEqual(['cat.png', 'dog.png']);

		await screens.button('Delete it anyway').click();

		await expect(screens.dialog).toHaveCount(0);
		await expect(screens.tile('cat.png')).toHaveCount(0);
		expect(disk.list()).toEqual(['dog.png']);
		expect(confirmed).toEqual([false, true]);
	});

	test('keeps the file after Cancel, and asks again the next time', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], ask: 'Sure?' }));
		const confirmed = confirmedOf(page, 'delete');
		await screens.choose('cat.png');

		for (const leave of [() => screens.button('Cancel').click(), () => page.keyboard.press('Escape')]) {
			await screens.details.getByRole('button', { name: 'Delete' }).click();
			await expect(screens.dialog.getByRole('alert')).toHaveCount(0);
			await screens.button('Delete').click();
			await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');
			await leave();
			await expect(screens.dialog).toHaveCount(0);
		}

		expect(disk.list()).toEqual(['cat.png']);
		expect(confirmed).toEqual([false, false]);
	});

	test('shows the questions of all floes and of the library together, with a button of its own', async ({ page, lib, disk }) => {
		disk.put('docs/cat.png', solid(8, 8)).put('docs/a/data.sql', 'x').put('docs/run.exe', 'x');
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], ask: 'First?', button: 'One' }, { on: ['delete'], ask: 'Second?', button: 'Two' }));
		await screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' }).click();
		await screens.folderCard('docs').getByRole('button', { name: 'Delete' }).click();

		await screens.button('Delete').click();

		await expect(screens.dialog.getByRole('alert').locator('p')).toHaveText(['First?', 'Second?', 'This also deletes 2 files of types that are not shown here.']);
		await screens.button('Go on anyway').click();
		await expect(screens.dialog).toHaveCount(0);
		expect(disk.list()).toEqual([]);
	});

	test('says it in the right number when one file is hidden', async ({ page, lib, disk }) => {
		disk.put('docs/data.sql', 'x');
		const screens = await openLibrary(page, lib);
		await screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' }).click();
		await screens.folderCard('docs').getByRole('button', { name: 'Delete' }).click();

		await screens.button('Delete').click();

		await expect(screens.dialog.getByRole('alert')).toHaveText('This also deletes 1 file of a type that is not shown here.');
		expect(disk.list('docs')).toEqual(['data.sql']);
	});

	test('says the question of the library in Vietnamese', async ({ page, lib, disk }) => {
		disk.put('docs/data.sql', 'x').put('docs/run.exe', 'x');
		const screens = await openLibrary(page, lib, { locale: 'vi' });
		await screens.folderCard('docs').locator('.folder-more').click();
		await screens.folderCard('docs').getByRole('button', { name: vi.delete, exact: true }).click();

		await screens.button(vi.delete as string).click();

		await expect(screens.dialog.getByRole('alert')).toHaveText((vi.hiddenFiles as string).replace('{count}', '2'));
		await expect(screens.button(vi.goOn as string)).toBeVisible();
	});

	test('shows a refusal in the words of the application in Vietnamese, with nothing to go on', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, { locale: 'vi', ...withFloes({ on: ['delete'], refuse: 'The home page needs this file.' }) });
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: vi.delete, exact: true }).click();

		await screens.button(vi.delete as string).click();

		await expect(screens.dialog.getByRole('alert')).toHaveText('The home page needs this file.');
		await expect(screens.button(vi.goOn as string)).toHaveCount(0);
		await expect(screens.button(vi.delete as string)).toBeEnabled();
		expect(disk.list()).toEqual(['cat.png']);
	});
});

test.describe('what the application writes', () => {
	const HTML = '<img src="/x.png" onerror="window.__hacked = true"><b>bold</b> & {count}';

	test('stays text, also when it looks like HTML', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], ask: HTML, lines: [[HTML], [HTML, '/pages/1']], button: HTML }));
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();

		await screens.button('Delete').click();

		await expect(screens.dialog.locator('.questions p')).toHaveText(HTML);
		await expect(screens.dialog.locator('.questions li')).toHaveText([HTML, HTML]);
		await expect(screens.dialog.locator('button[type=submit]')).toHaveText(HTML);
		await expect(screens.dialog.locator('img, b')).toHaveCount(0);
		expect(await page.evaluate(() => '__hacked' in window)).toBe(false);
	});

	test('stays text in a refusal', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], refuse: HTML }));
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();

		await screens.button('Delete').click();

		await expect(screens.dialog.getByRole('alert')).toHaveText(HTML);
		await expect(screens.dialog.locator('img, b')).toHaveCount(0);
	});

	test('opens a link in a new tab that knows nothing of the library, and keeps the question', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], ask: 'Used:', lines: [['Home', '/page.html?id=1']] }));
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();
		await screens.button('Delete').click();
		const link = screens.dialog.getByRole('link', { name: 'Home' });
		await expect(link).toHaveAttribute('href', '/page.html?id=1');
		await expect(link).toHaveAttribute('target', '_blank');
		await expect(link).toHaveAttribute('rel', /\bnoopener\b/);

		const opened = page.context().waitForEvent('page');
		await link.click();
		const tab = await opened;
		await tab.waitForLoadState();

		expect(new URL(tab.url()).pathname).toBe('/page.html');
		expect(await tab.evaluate(() => window.opener === null)).toBe(true);
		await expect(screens.dialog.getByRole('alert')).toContainText('Used:');
		expect(disk.list()).toEqual(['cat.png']);
	});
});

test.describe('nobody confirms by accident', () => {
	test('a second Enter cancels, because the focus is on Cancel', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['rename'], ask: 'Sure?' }));
		const confirmed = confirmedOf(page, 'rename');
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Rename' }).click();
		await page.keyboard.type('dog');
		await page.keyboard.press('Enter');
		await expect(screens.button('Cancel')).toBeFocused();

		await page.keyboard.press('Enter');

		await expect(screens.dialog).toHaveCount(0);
		expect(confirmed).toEqual([false]);
		expect(disk.list()).toEqual(['cat.png']);
	});

	test('the button to go on waits half a second in a dialog', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		await page.clock.install();
		const screens = await openLibrary(page, lib, withFloes({ on: ['delete'], ask: 'Sure?', button: 'Go' }));
		const confirmed = confirmedOf(page, 'delete');
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();
		await page.clock.pauseAt(Date.now() + 3_600_000);

		await screens.button('Delete').click();

		await expect(screens.button('Go')).toBeDisabled();
		await screens.button('Go').click({ force: true });
		await page.clock.runFor(450);
		await expect(screens.button('Go')).toBeDisabled();
		expect(confirmed).toEqual([false]);
		await page.clock.runFor(100);
		await expect(screens.button('Go')).toBeEnabled();
		await screens.button('Go').click();
		await expect.poll(() => disk.list()).toEqual([]);
	});

	test('the buttons wait half a second in the editor, "Save as a copy" too', async ({ page, lib, disk }) => {
		await page.clock.install();
		const screens = await openEditor(page, lib, disk, { on: ['edit'], ask: 'Sure?', button: 'Go' });
		const confirmed = confirmedOf(page, 'image/edit');
		await page.clock.pauseAt(Date.now() + 3_600_000);

		await screens.button('Save').click();

		await expect(screens.button('Go')).toBeDisabled();
		await expect(screens.button('Save as a copy')).toBeDisabled();
		await expect(screens.button('Cancel')).toBeEnabled();
		await page.clock.runFor(550);
		await expect(screens.button('Go')).toBeEnabled();
		await expect(screens.button('Save as a copy')).toBeEnabled();
		expect(confirmed).toEqual([false]);
	});

	for (const [what, button] of [['Delete', 'Delete'], ['Rename', 'Save']] as const) {
		test(`a double-click on the button of ${what} only asks`, async ({ page, lib, disk }) => {
			disk.put('cat.png', solid(8, 8));
			const screens = await openLibrary(page, lib, withFloes({ on: ['delete', 'rename'], ask: 'Sure?' }));
			const confirmed = [confirmedOf(page, 'delete'), confirmedOf(page, 'rename')];
			await screens.choose('cat.png');
			await screens.details.getByRole('button', { name: what }).click();
			if (what === 'Rename') {
				await screens.dialog.getByLabel('Name').fill('dog.png');
			}

			await screens.button(button).dblclick();

			await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');
			await expect(screens.button('Go on anyway')).toBeEnabled();
			expect(confirmed.flat()).toEqual([false]);
			expect(disk.list()).toEqual(['cat.png']);
		});
	}

	test('confirmed=1 in the address of the screens confirms nothing', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8)).put('docs/data.sql', 'x');
		const screens = await openLibrary(page, lib, { confirmed: '1', ...withFloes({ on: ['delete'], ask: 'Sure?', names: ['cat.png'] }) });
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Delete' }).click();
		await screens.button('Delete').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');
		await screens.button('Cancel').click();

		await screens.folderCard('docs').getByRole('button', { name: 'Actions for docs' }).click();
		await screens.folderCard('docs').getByRole('button', { name: 'Delete' }).click();
		await screens.button('Delete').click();
		await expect(screens.dialog.getByRole('alert')).toContainText('1 file');

		expect(disk.list()).toEqual(['cat.png', 'docs']);
		expect(disk.list('docs')).toEqual(['data.sql']);
	});
});

test.describe('rename and move', () => {
	test('another name is asked about again', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['rename'], ask: 'Rename to {to}?', button: 'Yes' }));
		const confirmed = confirmedOf(page, 'rename');
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Rename' }).click();
		const field = screens.dialog.getByLabel('Name');
		await field.fill('dog.png');
		await screens.button('Save').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Rename to dog.png?');

		await field.fill('bird.png');

		await expect(screens.dialog.getByRole('alert')).toHaveCount(0);
		await screens.button('Save').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Rename to bird.png?');
		expect(disk.list()).toEqual(['cat.png']);
		await screens.button('Yes').click();
		await expect(screens.dialog).toHaveCount(0);
		await expect(screens.tile('bird.png')).toHaveAttribute('aria-selected', 'true');
		expect(disk.list()).toEqual(['bird.png']);
		expect(confirmed).toEqual([false, false, true]);
	});

	test('a question about a name that was changed meanwhile is not shown', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['rename'], ask: 'Rename to {to}?' }));
		const confirmed = confirmedOf(page, 'rename');
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Rename' }).click();
		const field = screens.dialog.getByLabel('Name');
		await field.fill('dog.png');
		const { arrived, release } = await hold(page, 'rename');
		await screens.button('Save').click();
		await arrived;

		await field.fill('bird.png');
		const answer = page.waitForResponse((response) => response.url().includes('r=rename'));
		release();
		await answer;

		await expect(screens.button('Save')).toBeEnabled();
		await expect(screens.dialog.getByRole('alert')).toHaveCount(0);
		await screens.button('Save').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Rename to bird.png?');
		expect(confirmed).toEqual([false, false]);
		expect(disk.list()).toEqual(['cat.png']);
	});

	test('a folder is renamed after its question', async ({ page, lib, disk }) => {
		disk.put('old/in.png', solid(8, 8));
		const screens = await openLibrary(page, lib, withFloes({ on: ['rename'], ask: 'Rename to {to}?' }));
		await screens.folderCard('old').getByRole('button', { name: 'Actions for old' }).click();
		await screens.folderCard('old').getByRole('button', { name: 'Rename' }).click();
		await screens.dialog.getByLabel('Name').fill('new');
		await screens.button('Save').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Rename to new?');

		await screens.button('Go on anyway').click();

		await expect(screens.folderCard('new')).toBeVisible();
		expect(disk.list()).toEqual(['new']);
	});

	test('another folder is asked about again', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8)).folderOf('a').folderOf('b');
		const screens = await openLibrary(page, lib, withFloes({ on: ['move'], ask: 'Move to {to}?' }));
		const confirmed = confirmedOf(page, 'move');
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: 'Move' }).click();
		await screens.dialog.getByRole('button', { name: 'a', exact: true }).click();
		await screens.button('Move here').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Move to a?');

		await screens.dialog.getByRole('button', { name: 'b', exact: true }).click();

		await expect(screens.dialog.getByRole('alert')).toHaveCount(0);
		await screens.button('Move here').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Move to b?');
		expect(disk.has('cat.png')).toBe(true);
		await screens.button('Go on anyway').click();
		await expect(screens.dialog).toHaveCount(0);
		expect(disk.list('b')).toEqual(['cat.png']);
		expect(disk.list('a')).toEqual([]);
		expect(confirmed).toEqual([false, false, true]);
	});
});

test.describe('while what was confirmed is being done', () => {
	/** Opens the dialog of a change of cat.png and brings it to its question. */
	async function askAbout(screens: Screens, change: 'delete' | 'rename' | 'move'): Promise<void> {
		await screens.choose('cat.png');
		await screens.details.getByRole('button', { name: { delete: 'Delete', rename: 'Rename', move: 'Move' }[change] }).click();
		if (change === 'rename') {
			await screens.dialog.getByLabel('Name').fill('dog.png');
		} else if (change === 'move') {
			await screens.dialog.getByRole('button', { name: 'sub', exact: true }).click();
		}
		await screens.button({ delete: 'Delete', rename: 'Save', move: 'Move here' }[change]).click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');
	}

	for (const change of ['delete', 'rename', 'move'] as const) {
		test(`Cancel and Escape do nothing in the dialog of ${change}`, async ({ page, lib, disk }) => {
			disk.put('cat.png', solid(8, 8)).folderOf('sub');
			const screens = await openLibrary(page, lib, withFloes({ on: [change], ask: 'Sure?' }));
			await askAbout(screens, change);
			const { arrived, release } = await hold(page, change);
			await screens.button('Go on anyway').click();
			await arrived;

			await expect(screens.button('Cancel')).toBeDisabled();
			await page.keyboard.press('Escape');
			await page.keyboard.press('Escape');
			await expect(screens.dialog).toBeVisible();

			release();
			await expect(screens.dialog).toHaveCount(0);
			expect(disk.has('cat.png')).toBe(false);
		});

		test(`Cancel and Escape work again after an error in the dialog of ${change}`, async ({ page, lib, disk }) => {
			disk.put('cat.png', solid(8, 8)).folderOf('sub');
			const screens = await openLibrary(page, lib, withFloes({ on: [change], ask: 'Sure?' }));

			for (const leave of [() => screens.button('Cancel').click(), () => page.keyboard.press('Escape')]) {
				await askAbout(screens, change);
				const { arrived, release } = await hold(page, change);
				await screens.button('Go on anyway').click();
				await arrived;
				release(true);
				await expect(screens.dialog.getByRole('alert')).toHaveText('It failed.');
				await expect(screens.button('Cancel')).toBeEnabled();
				await leave();
				await expect(screens.dialog).toHaveCount(0);
			}

			expect(disk.has('cat.png')).toBe(true);
		});
	}

	test('Cancel and Escape do nothing when the name is changed meanwhile', async ({ page, lib, disk }) => {
		disk.put('cat.png', solid(8, 8)).folderOf('sub');
		const screens = await openLibrary(page, lib, withFloes({ on: ['rename'], ask: 'Sure?' }));
		await askAbout(screens, 'rename');
		const { arrived, release } = await hold(page, 'rename');
		await screens.button('Go on anyway').click();
		await arrived;

		await screens.dialog.getByLabel('Name').fill('bird.png');
		await expect(screens.button('Cancel')).toBeDisabled();
		await page.keyboard.press('Escape');
		await expect(screens.dialog).toBeVisible();

		release();
		await expect(screens.dialog).toHaveCount(0);
		expect(disk.list()).toEqual(['dog.png', 'sub']);
	});

	test('Cancel and Escape do nothing in the editor, and work again after an error', async ({ page, lib, disk }) => {
		const screens = await openEditor(page, lib, disk, { on: ['edit'], ask: 'Sure?' });
		await screens.button('Save').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');
		const { arrived, release } = await hold(page, 'image/edit');
		await screens.button('Go on anyway').click();
		await arrived;

		await expect(screens.button('Cancel')).toBeDisabled();
		await page.keyboard.press('Escape');
		await page.keyboard.press('Escape');
		await expect(screens.dialog).toBeVisible();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');

		release(true);
		await expect(screens.dialog.getByRole('alert')).toHaveText('It failed.');
		await expect(screens.button('Cancel')).toBeEnabled();
		await page.keyboard.press('Escape');
		await expect(screens.dialog).toHaveCount(0);
		expect(sizeOf(disk, 'pic.png')).toEqual([120, 80]);
	});
});

test.describe('the editor', () => {
	test('replaces the picture after the question', async ({ page, lib, disk }) => {
		const screens = await openEditor(page, lib, disk, { on: ['edit'], ask: 'These pages show it:', lines: [['Home', '/pages/1']], button: 'Change it everywhere' });
		const confirmed = confirmedOf(page, 'image/edit');

		await screens.button('Save').click();

		await expect(screens.dialog.getByRole('alert')).toContainText('These pages show it:');
		await expect(screens.button('Cancel')).toBeFocused();
		await expect(screens.button('Save')).toHaveCount(0);
		expect(sizeOf(disk, 'pic.png')).toEqual([120, 80]);
		await screens.button('Change it everywhere').click();
		await expect(screens.dialog).toHaveCount(0);
		expect(sizeOf(disk, 'pic.png')).toEqual([80, 120]);
		expect(confirmed).toEqual([false, true]);
	});

	for (const [name, leave] of [
		['Cancel', (_page: Page, screens: Screens) => screens.button('Cancel').click()],
		['Escape', (page: Page) => page.keyboard.press('Escape')],
	] as const) {
		test(`${name} answers the question first and keeps what was edited, then closes`, async ({ page, lib, disk }) => {
			const screens = await openEditor(page, lib, disk, { on: ['edit'], ask: 'Sure?' });
			const confirmed = confirmedOf(page, 'image/edit');
			// Twice: some browsers let a page keep a dialog open only once.
			for (let time = 0; time < 2; time++) {
				await screens.button('Save').click();
				await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');
				await leave(page, screens);
				await expect(screens.dialog.getByRole('alert')).toHaveCount(0);
				await expect(screens.dialog).toHaveClass(/editor/);
				await expect(page.locator('output')).toHaveText('80 × 120');
				await expect(screens.button('Save')).toBeEnabled();
			}

			await leave(page, screens);

			await expect(screens.dialog).toHaveCount(0);
			expect(confirmed).toEqual([false, false]);
			expect(sizeOf(disk, 'pic.png')).toEqual([120, 80]);
		});
	}

	test('saves a copy without a question, also when one is open', async ({ page, lib, disk }) => {
		const screens = await openEditor(page, lib, disk, { on: ['edit'], ask: 'Sure?' });
		const confirmed = confirmedOf(page, 'image/edit');
		await screens.button('Save').click();
		await expect(screens.dialog.getByRole('alert')).toHaveText('Sure?');

		await screens.button('Save as a copy').click();

		await expect(screens.dialog).toHaveCount(0);
		expect(sizeOf(disk, 'pic.png')).toEqual([120, 80]);
		expect(sizeOf(disk, 'pic-2.png')).toEqual([80, 120]);
		expect(confirmed).toEqual([false, false]);
	});

	test('shows a refusal in the editor and keeps what was edited', async ({ page, lib, disk }) => {
		const screens = await openEditor(page, lib, disk, { on: ['edit'], refuse: 'Không sửa được ảnh này.' });

		await screens.button('Save').click();

		await expect(screens.dialog.getByRole('alert')).toHaveText('Không sửa được ảnh này.');
		await expect(page.locator('output')).toHaveText('80 × 120');
		await expect(screens.button('Save')).toBeEnabled();
		expect(sizeOf(disk, 'pic.png')).toEqual([120, 80]);
	});
});

test.describe('upload', () => {
	test('says the refusal beside the file it is about, while the others are uploaded', async ({ page, lib, disk }) => {
		const screens = await openLibrary(page, lib, { locale: 'vi', ...withFloes({ on: ['upload'], refuse: 'This name is <b>reserved</b>.', names: ['logo.png'] }) });

		await dropFiles(page, [upload('one.png', solid(8, 8)), upload('logo.png', solid(9, 9)), upload('two.png', solid(10, 10))]);

		const failed = page.locator('.uploads-failed li');
		await expect(failed).toHaveCount(1);
		await expect(failed.locator('strong')).toHaveText((vi.uploadFailed as string).replace('{name}', 'logo.png'));
		await expect(failed).toContainText('This name is <b>reserved</b>.');
		await expect(screens.tile('one.png')).toBeVisible();
		await expect(screens.tile('two.png')).toBeVisible();
		await expect(screens.tiles).toHaveCount(2);
		expect(disk.list()).toEqual(['one.png', 'two.png']);
	});
});
