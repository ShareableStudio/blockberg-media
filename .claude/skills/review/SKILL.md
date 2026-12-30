---
name: review
description: Review Blockberg Media code against the rules (security, architecture, origin, style) with a severity-tagged report.
argument-hint: "[file | directory | git range]"
---

# Review

Scope: `$ARGUMENTS`; empty means the uncommitted changes. Edit nothing.

**Critical, look for these first**
- An action without `needs()`, or a permission checked on the wrong path (move and copy: source **and** target)
- A path built from a string, disk access outside `Storage\`, a symbolic link followed
- A file written before its type, content and size were checked; a rename that changes the type
- A POST route without CSRF; a request to an address that was not checked
- A looser default, or a server path in an error message
- Copied code; a private name or local path

**Then**: a contract changed without saying so, a framework or editor in core, PHP newer than 8.2, a missing test,
a swallowed exception, a resource left open.

Report one line of summary, then for each finding: `[CRITICAL|MAJOR|MINOR] title`, `file:line`, the rule, how it
fails, the fix. Nothing found: say so.
