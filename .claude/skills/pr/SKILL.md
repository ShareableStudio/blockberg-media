---
name: pr
description: Draft a pull request from the real commits and diff, and open it after approval.
argument-hint: "[target-branch]"
disable-model-invocation: true
---

# Pull request

Target: `$ARGUMENTS`, or `main`. Follow `.claude/rules/git-commit-and-pr.md`.

1. On `main`: stop and offer a branch. Uncommitted changes: say so
2. Read the commits and the diff against the target. Note changes to contracts and dependencies
3. Write the title and the description: Summary, Changes, Breaking changes, How it was verified
4. Show both. Ask before `git push` and before `gh pr create`
