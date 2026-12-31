# Changelog

All packages share one version. What changes for users is listed here; versions follow
[Semantic Versioning](https://semver.org).

## 1.1.0

Not released yet.

- `blockberg/media-s3`: a Blockberg Floe that keeps the files on Amazon S3 or Cloudflare R2
- Two new places for floes: `StoresFiles` and `StoresData`
- More file types, off until you name them in the new option `moreTypes`: doc, xls, ppt, rtf, zip, rar, 7z and bmp. The same
  option declares types of your own
- `ResizeImages`, a floe that makes large pictures smaller on upload
- Floes can change a new file before it is stored: `ChangesUploads`
- A moving PNG can no longer be edited, as a moving GIF or WebP: it would stand still. More moving GIF and WebP files are
  recognised

## 1.0.0

The first version.

- `blockberg/media`: a file manager and picker for plain PHP or any PSR-15 app, with folders, search, uploads, alt texts and
  a picture editor
- `picker.js` for form fields, TinyMCE, CKEditor and Tiptap, from the library or as a static file
- `blockberg/media-laravel`, `blockberg/media-symfony` and `blockberg/media-yii3`
- Blockberg Floes, our plugins: `SlugNames` writes names for clean addresses, and you can write your own for names
- A zip for XAMPP and shared hosting
