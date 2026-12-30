# Commits and pull requests

Always loaded.

```
[<Area>] <Feature> | <What changed>
```

`[Core] Upload | Refuse Names With A Script Extension`. One line, Title Case, no trailing period, under 100
characters.

| Tag | For |
|---|---|
| `[Core]` | `packages/core` |
| `[Laravel]` `[Symfony]` `[Yii3]` | `packages/<name>` and its example |
| `[Frontend]` | `packages/frontend`, texts |
| `[Examples]` | `examples/`, when no single package is meant |
| `[Docs]` | `docs/`, README, SECURITY |
| `[Deps]` | A dependency upgrade on its own |
| `[Repo]` | Docker, Makefile, CI, `composer.json`, `CLAUDE.md`, `.claude/` |

- Body, when useful: why, **breaking changes** (contracts, `Config`, HTTP API, picker, minimum PHP), `Fixes #12`.
  Attribution lines required by the session stay at the end
- One commit is one logical change. Stage by name, never `git add -A`. Never `.env`, `vendor/`, `runtime/`
- Branches `feature/…`, `fix/…`, `deps/…` from `main`. A pull request has the same title format, and says:
  Summary, Changes, Breaking changes, How it was verified (only what was really run)
- Ask before pushing and before opening a pull request. Never force-push, tag or publish unasked
