# Releasing

> Read on demand: `CLAUDE.md` points here.

All packages have one version. The tag is the version: nothing in the repository has to be raised.

1. Cut `release/vX.Y.Z` from `main`. Fixes for the release go there
2. Write what changed in `CHANGELOG.md`
3. Tag test versions on that branch: `v1.1.0-alpha.1`, `.2` …, then `-rc.1`
4. When it is good, bring the branch to `main` and tag `vX.Y.Z` there

`.github/workflows/release.yml` does the rest: it refuses a tag on the wrong branch, runs CI, builds the packages
(`tools/release/build.mjs`), sends them to the read-only repositories (`tools/release/push.sh`) and makes the GitHub
release with the zip for XAMPP. Packagist reads those repositories. Started by hand (Actions → Release → Run workflow) it only builds.

In a built package `@dev` is replaced by `^` and the version, tests are left out, and links to other folders lead to this
repository.

**A new package**, once: make its read-only repository, give the token of `SPLIT_TOKEN` access to it, and submit it on
packagist.org after its first tag.

**Before the first release**, once:

- A fine-grained token of the organisation for the read-only repositories, with *Contents: read and write*, as the
  secret `SPLIT_TOKEN` of this repository
- After the first tag: submit each read-only repository on packagist.org

A tag that was published is never moved or used again: make the next one.
