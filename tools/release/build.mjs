/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

import { cpSync, existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { dirname, join } from 'node:path';

// Makes the contents of the read-only repositories, one folder each, in runtime/release:
//   node tools/release/build.mjs v1.0.0-alpha.1
// push.sh sends them. Build the screens first. See .claude/reference/releasing.md.

const MONOREPO = 'blockberg-media';
const PACKAGES = [
	{ folder: 'packages/core', repository: 'blockberg-media-core', built: { from: 'packages/core/dist', has: 'app.js', to: 'dist' } },
	{ folder: 'packages/laravel', repository: 'blockberg-media-laravel' },
	{ folder: 'packages/symfony', repository: 'blockberg-media-symfony' },
	{ folder: 'packages/yii3', repository: 'blockberg-media-yii3' },
	{ folder: 'packages/s3', repository: 'blockberg-media-s3' },
];

const tag = process.argv[2] ?? '';
if (!/^v\d+\.\d+\.\d+(-(alpha|beta|rc)\.\d+)?$/.test(tag)) {
	throw new Error(`"${tag}" is not a version like v1.2.3 or v1.2.3-alpha.1`);
}
const version = tag.slice(1);
const output = 'runtime/release';
const url = `https://github.com/ShareableStudio/${MONOREPO}`;

rmSync(output, { recursive: true, force: true });

for (const { folder, repository, built } of PACKAGES) {
	const target = join(output, repository);

	// Only what is in Git: no local files, and nothing a user of the package doesn't need.
	const files = execFileSync('git', ['ls-files', '-z', folder], { encoding: 'utf8' }).split('\0').filter(Boolean);
	for (const file of files) {
		const name = file.slice(folder.length + 1);
		if (/^(tests\/|phpunit)|(^|\/)\.git/.test(name)) {
			continue;
		}
		mkdirSync(dirname(join(target, name)), { recursive: true });
		cpSync(file, join(target, name));
	}
	cpSync('LICENSE', join(target, 'LICENSE'));

	if (built) {
		if (!existsSync(join(built.from, built.has))) {
			throw new Error(`${built.from} is not built.`);
		}
		cpSync(built.from, join(target, built.to), { recursive: true });
		built.notices?.(join(target, built.to));
	}

	const composer = JSON.parse(readFileSync(join(target, 'composer.json'), 'utf8'));
	for (const name of Object.keys(composer.require)) {
		if (composer.require[name] === '@dev') {
			composer.require[name] = `^${version}`;
		}
	}
	delete composer['require-dev'];
	delete composer['autoload-dev'];
	// The path to core is for the monorepo.
	delete composer.repositories;
	composer.support = { issues: `${url}/issues`, source: `${url}/tree/${tag}/${folder}`, docs: `${url}/tree/${tag}/docs` };
	writeFileSync(join(target, 'composer.json'), JSON.stringify(composer, null, 4) + '\n');

	// Links that leave the package lead to the monorepo.
	for (const name of readdirSync(target).filter((file) => file.endsWith('.md'))) {
		const text = readFileSync(join(target, name), 'utf8')
			.replace(/\]\((\.\.\/[^)]+)\)/g, (_, link) => `](${url}/blob/${tag}/${join(folder, link)})`);
		writeFileSync(join(target, name), text);
	}

	console.log(`${repository}: ${execFileSync('find', [target, '-type', 'f'], { encoding: 'utf8' }).trim().split('\n').length} files`);
}
