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
      Http/              routes, responses
    tests/             Unit, Security, Http
docs/
```

Planned: `packages/laravel`, `packages/symfony`, `packages/yii3` (after core), `packages/frontend` (TypeScript and
Vue, built into `packages/core/dist`), `examples/`. All packages share one version and are released together.

## Rules

`.claude/rules/` holds them; they are mandatory. `architecture.md`, `security.md`, `origin.md` and
`git-commit-and-pr.md` are always loaded, `coding-style.md` for PHP files, `frontend.md` for the frontend.

## Commands

Everything runs in Docker; nothing is needed on the host.

```
make build                      # PHP image (PHP 8.2; another one: PHP_VERSION=8.5)
make install                    # Composer dependencies
make test                       # PHPUnit; flags go in ARGS="--filter Upload"
make cs-fix                     # php-cs-fixer: PSR-12, strict types, file header
```

## Working here

- Small, focused changes. Show the plan before large edits, deletions or dependency changes
- Tests are written by the `test-generator` agent. A failing test that is right means the source is fixed
- State what was verified and what was not
- Commit when asked. Pushing, tagging, publishing and opening pull requests: ask first
- This repository is public: no private names, local paths or internal references anywhere, commits included
- Personal settings go in `.claude/settings.local.json` (git-ignored). `AGENTS.md` is a symlink to this file
