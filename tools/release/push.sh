#!/usr/bin/env bash

# This file is part of Blockberg Media.
#
# @copyright 2026 Shareable.Studio
# @author    Yang <yang@shareable.studio>
# @link      https://blockberg.dev
# @license   MIT (see LICENSE)

# Sends the folders of build.mjs to the read-only repositories: a commit on main, and the tag.
#   SPLIT_TOKEN=... tools/release/push.sh v1.0.0-alpha.1
# Run by .github/workflows/release.yml. A tag that exists already in one of them stops everything before the first push.
set -euo pipefail

tag=$1
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# Git asks for the password with this, so the token is in no address and no output.
printf '#!/bin/sh\necho "$SPLIT_TOKEN"\n' > "$work/askpass"
chmod +x "$work/askpass"
export GIT_ASKPASS="$work/askpass" GIT_TERMINAL_PROMPT=0

export GIT_AUTHOR_NAME GIT_AUTHOR_EMAIL
GIT_AUTHOR_NAME=$(git log -1 --format=%an)
GIT_AUTHOR_EMAIL=$(git log -1 --format=%ae)
export GIT_COMMITTER_NAME=$GIT_AUTHOR_NAME GIT_COMMITTER_EMAIL=$GIT_AUTHOR_EMAIL

for folder in runtime/release/*/; do
	name=$(basename "$folder")
	git clone --quiet "${SPLIT_BASE:-https://x-access-token@github.com/ShareableStudio}/$name" "$work/$name" 2>&1 | grep -v 'empty repository' || true
	cd "$work/$name"
	if [ -n "$(git ls-remote --tags origin "refs/tags/$tag")" ]; then
		echo "$name has $tag already." >&2
		exit 1
	fi
	cd "$OLDPWD"
done

for folder in runtime/release/*/; do
	name=$(basename "$folder")
	copy="$work/$name"
	git -C "$copy" checkout --quiet -B main
	find "$copy" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
	cp -R "$folder." "$copy/"
	git -C "$copy" add --all --force
	git -C "$copy" commit --quiet --allow-empty -m "Release $tag"
	git -C "$copy" tag "$tag"
	git -C "$copy" push --quiet --atomic origin main "refs/tags/$tag"
	echo "$name $tag"
done
