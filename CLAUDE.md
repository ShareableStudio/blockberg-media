# Blockberg Media

A free file manager and media library for any PHP app (`blockberg/media`). Works with any editor, or none.
Open source, MIT. A monorepo: each folder under `packages/` is one Composer package, split into its own read-only
repository when published. Code, issues and pull requests are here only.

## Layout

```
packages/
  core/              blockberg/media: file handling, HTTP API, screens, picker
    src/
      MediaLibrary.php   entry point: run() for plain PHP, handle() for PSR-15
      Config.php         folder, address, limits, access
      Access/            who may do what: Access, Permission
      Storage/           the only code that touches the disk; StoragePath
      Details/           alt text and captions
      Library/           what an action works with and returns: Services, MediaFile, ActionRunner
      Action/            one class per action
      Image/             GD and Imagick drivers, thumbnails, JPEG metadata
      Security/          file types, SVG cleaning, web addresses, CSRF
      Event/  Exception/
      Http/              routes, responses, the page of the screens and its files
    dist/              the built screens, git-ignored, in every release
    tests/             Unit, Security, Http
  frontend/          the screens and the picker, not published on its own
    src/core/          plain TypeScript: API client, state
    src/app/           the screens, Vue
    src/picker/        picker.js: BlockbergMedia.open() and data-blockberg-media
    lang/              en, vi
    tests/             unit (Vitest), browser (Playwright, with its own small site)
  laravel/           blockberg/media-laravel   route, gate, session, events
  symfony/           blockberg/media-symfony   the same, as a bundle
  yii3/              blockberg/media-yii3      the same, for yiisoft/config
  s3/                blockberg/media-s3        a floe: files on Amazon S3 or Cloudflare R2
examples/plain-php/  a sign-in, a form field, TinyMCE; `make zip` packs it for XAMPP
docs/
```

All packages share one version and are released together. The framework packages follow the newest major of their
framework and need PHP 8.4; core and the S3 package stay on 8.2.

## Rules

`.claude/rules/` holds them; they are mandatory. `architecture.md`, `security.md`, `origin.md` and
`git-commit-and-pr.md` are always loaded, `coding-style.md` for PHP files, `frontend.md` for the frontend.

## Commands

Everything runs in Docker; nothing is needed on the host.

```
make build                      # PHP image (PHP 8.2; another one: PHP_VERSION=8.5)
make install                    # Composer and npm dependencies
make frontend                   # build the screens into packages/core/dist; needed before the PHP tests
make frontend-test              # lint and unit tests of the TypeScript code
make browser-test               # Playwright; flags go in ARGS="--project=chromium"
make s3-test                    # install and test the S3 package against a small S3 server
make adapters                   # install and test the framework packages on PHP 8.5
make example                    # http://localhost:8111, password "example"
make zip                        # runtime/blockberg-media.zip for XAMPP
make test                       # PHPUnit; flags go in ARGS="--filter Upload"
make cs-fix                     # php-cs-fixer: PSR-12, strict types, file header
```

## Working here

- Small, focused changes. Show the plan before large edits, deletions or dependency changes
- Tests are written by the `test-generator` agent. A failing test that is right means the source is fixed
- State what was verified and what was not
- Commit when asked. Pushing, tagging, publishing and opening pull requests: ask first
- This repository is public: no private names, local paths or internal references anywhere, commits included
- Before a release read `.claude/reference/releasing.md`
- Personal settings go in `.claude/settings.local.json` (git-ignored). `AGENTS.md` is a symlink to this file
