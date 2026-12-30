# Security

Always loaded. This is an upload endpoint many people install with its defaults, so the defaults are the strict
ones. Never loosen one, and keep at least one test in `packages/core/tests/Security` for each row.

| Risk | Default |
|---|---|
| Forgotten sign-in | Everything is refused until `access` is given |
| Uploading code | List of allowed types; the content must match the extension; every part of a name such as `a.php.jpg` is checked, also on rename |
| Running an uploaded file | An `.htaccess` in the folder turns scripts off on Apache; the docs give the nginx rule |
| Leaving the folder | `StoragePath`; symbolic links are never followed |
| SVG with script | Off. When allowed, cleaned on upload |
| Very large images | Pixel limit, checked before decoding |
| Upload from an address (SSRF) | Off. When on: http(s) only, no private address, checked again after each redirect and for the address really connected to |
| Forged requests | A CSRF token for every POST |
| Location in photos | Removed from uploaded JPEG files |

- Use lists of what is allowed, not of what is forbidden, wherever that is possible
- Error messages never show a path on the server
- When a check can't be made, refuse
