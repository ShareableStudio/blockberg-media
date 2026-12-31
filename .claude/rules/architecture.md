# Architecture

Always loaded. If a change seems to need an exception, stop and ask.

## Packages: dependencies go one way

| Layer | Package | Knows |
|---|---|---|
| 1. Core | `blockberg/media` (`packages/core`) | No framework, no editor |
| 2. Framework | `blockberg/media-laravel`, `-symfony`, `-yii3` | Core only |
| 2. Floe | `blockberg/media-s3` | Core only |
| 3. Editor | none, a few lines in `docs/editors.md` | The picker's `open()` only |

- Core works alone, with plain PHP and an `<input>`
- `blockberg/media` never requires `blockberg/core`, nor the reverse

- One repository, one version, released together. A change in core that affects an adapter updates it in the same
  pull request
- An adapter only wires core into its framework: file handling and rules belong in core

## Inside core

1. **One class per action.** Its constructor takes typed input, `run()` returns a result. It knows nothing of HTTP
2. **A path is a `StoragePath`, never a string.** It checks itself when created. Turn input into one at the edge
3. **Only `Storage\` touches the disk.** Image and upload work uses `TemporaryFile`. Another storage is then one
   new class
4. **Permission is checked in one place**, `ActionRunner`, before the action runs. Every action declares what it
   needs in `needs()`; one that declares nothing is refused

## Contracts

`Access`, `Permission`, `Storage`, `DataStorage`, `DetailsStore`, `Csrf`, `ImageDriver`, the events, everything in
`Floe\`, `Config`, the HTTP API, the picker's options and the CSS variables in `docs/theming.md` are what others build
on. They don't change within a major version: ask before changing one.
Everything else is marked `@internal`.
