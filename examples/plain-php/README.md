# Example: plain PHP

A sign-in with one password, a form field with a **Choose** button, the library on its own page, and TinyMCE.

1. Copy the folder into the web folder, for XAMPP `htdocs`
2. Open `config.php` and write a password
3. Open `http://localhost/blockberg-media/`

From a copy of the repository, run `make example` instead and open <http://localhost:8111>; the password is `example`.

`media.php` is the whole integration. In your own project, copy it and let `access` ask your own sign-in.

TinyMCE comes from a public CDN, under the GPL.
