---
paths:
  - "**/*.php"
---

# PHP style

- PSR-12, `declare(strict_types=1)` and the file header, all applied by `make cs-fix`
- **PHP 8.2 – 8.6.** No typed class constants, `#[\Override]`, `json_validate()`, property hooks or anything
  newer than 8.2. Docker runs 8.2, so it fails at once
- `final` classes; `readonly` for values; promoted constructor properties
- Depend on an interface where one exists. No static state: a worker serves many requests
- Throw a class from `Exception\`, never a bare `\Exception`. Never swallow an exception silently
- An optional extension (gd, imagick, curl) is checked before use, with an error that names it
- No `echo`, `exit`, `var_dump` or commented-out code; only `MediaLibrary::run()` sends output
- Files under 400 lines. Comment only a *why* the code can't show. PHPDoc only for what types can't say
