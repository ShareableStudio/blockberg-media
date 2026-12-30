#!/bin/sh

# This file is part of Blockberg Media.
#
# @copyright 2026 Shareable.Studio
# @author    Yang <yang@shareable.studio>
# @link      https://blockberg.dev
# @license   MIT (see LICENSE)

# Claude Code PostToolUse hook — syntax-check PHP files right after they are written.
# Exit 2 hands the error back to Claude so it fixes the file; anything else stays silent.

input=$(cat)

if command -v jq >/dev/null 2>&1; then
	file=$(printf '%s' "$input" | jq -r '.tool_input.file_path // empty')
else
	file=$(printf '%s' "$input" | sed -n 's/.*"file_path"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | head -1)
fi

case "$file" in
	*.php) ;;
	*) exit 0 ;;
esac

[ -f "$file" ] || exit 0

php_bin=$(command -v php 2>/dev/null)
if [ -z "$php_bin" ]; then
	# Common install locations when php is not on the hook's PATH; add your own (e.g. MAMP) here.
	for candidate in /opt/homebrew/bin/php /usr/local/bin/php /usr/bin/php; do
		if [ -x "$candidate" ]; then
			php_bin=$candidate
			break
		fi
	done
fi

# No PHP on this machine: skip quietly rather than nagging on every edit.
[ -n "$php_bin" ] || exit 0

output=$("$php_bin" -l "$file" 2>&1)
if [ $? -ne 0 ]; then
	printf 'php -l failed for %s\n%s\n' "$file" "$output" >&2
	exit 2
fi

exit 0
