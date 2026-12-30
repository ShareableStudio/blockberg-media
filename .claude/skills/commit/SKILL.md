---
name: commit
description: Commit the staged changes with a message in the project format.
argument-hint: "[short description]"
disable-model-invocation: true
---

# Commit

Input: `$ARGUMENTS`, an optional description. Follow `.claude/rules/git-commit-and-pr.md`.

1. `git status --short` and `git diff --cached`. Nothing staged: ask what belongs together
2. PHP files staged: run `make cs-check`; if it reports one, run `make cs-fix` and stage it again
3. Look for private names, local paths and secrets in the diff. Any: stop
4. Unrelated changes: propose a split
5. Show the message, commit, report the hash. Don't push
