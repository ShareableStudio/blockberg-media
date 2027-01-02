# Changelog

All packages share one version. What changes for users is listed here; versions follow
[Semantic Versioning](https://semver.org).

## 1.1.3

- With GD a large picture that doesn't fit into the memory is refused with a message; some ended the request without one. Many
  that were refused get their thumbnail now
- With GD an edited or smaller JPEG or PNG keeps its colour profile: photos of many phones looked dull
- The search finds names with marks, such as "ảnh", that came from a Mac
- A PNG that browsers show turned by its EXIF data is no longer saved lying on its side
- A new file, or a copied or moved folder, no longer gets the alt texts of an earlier one that was deleted outside the library
- On a disk that ignores case, as on Mac and Windows, `Ảnh` can be renamed to `ảnh`
- Files uploaded to two folders in a row are each shown in their own, and nothing of a folder you left is chosen
- Temporary files that an interrupted upload left behind are removed after a day
- An upload from a web address follows a redirect that only changes the part behind "?"
- New dependency: `symfony/polyfill-intl-normalizer`

## 1.1.2

- On a narrow phone the title and the buttons at the top stay in one row

## 1.1.1

- On a phone the details of a file take the whole screen above the buttons
- The name of the file and the button to close its details stay while you scroll
- With a finger the tick box of a file is easier to touch: a touch beside it opened the details
- A phone on its side shows more files, and a larger picture while you edit it
- The button for the language is on a phone too, in the menu with the folders
- Details you closed stay closed while you tick files

## 1.1.0

- `blockberg/media-s3`: a Blockberg Floe that keeps the files on Amazon S3 or Cloudflare R2
- Two new places for floes: `StoresFiles` and `StoresData`
- More file types, off until you name them in the new option `moreTypes`: doc, xls, ppt, rtf, zip, rar, 7z and bmp. The same
  option declares types of your own
- `ResizeImages`, a floe that makes large pictures smaller on upload
- Floes can change a new file before it is stored: `ChangesUploads`
- New files can't have `phtm`, `cshtm`, `cshtml`, `vbhtm`, `vbhtml`, `cfc`, `cfml`, `lua`, `tcl`, `var` or `asis` as any part of
  their extension, such as `notes.var.txt`: some servers run such files, or send them as a page. Files that are there
  already stay in the library; when renamed, they need a name without it
- On PHP 8.6 a moving PNG can be uploaded; it was refused
- In a narrow window a double click inserts a file also when the details open over it
- With GD, a transparent GIF stays transparent when it is edited; it became black
- A moving PNG can no longer be edited, as a moving GIF or WebP: it would stand still. More moving GIF and WebP files are
  recognised
- Floes can take part before something is changed: `BeforeDelete`, `BeforeRename`, `BeforeMove` and `BeforeEdit` refuse
  or have the user asked first, for example when a file is used on a page; `BeforeUpload` refuses. See
  [Blockberg Floes](docs/floes.md#before-something-is-changed)
- Deleting a folder that also has files of types the library doesn't show is no longer silent: the user is asked first.
  **For clients of the HTTP API:** `delete` then answers 409 `needs_confirmation`; send it again with `confirmed: true`
- The picture editor shows an error itself, where it was hidden behind the editor before
- A right click on a file, a folder or the space between them opens a menu with what can be done there, also with
  Shift+F10 or the menu key. Its entry Information opens the details of the file
- A dialog or the picture editor, opened right after the one before was closed, is no longer lost
- The screens can take [the look of your app](docs/theming.md): CSS variables with the prefix `--blockberg-media-`, dark
  themes included, in stylesheets given with `styles`. The frame of the picker reads them too
- `title`, `logo` and `locale` set the heading, a picture before it, and a fixed language
- The picker opens inside a pop-up of your own with `into`: see [the picker](docs/picker.md#in-your-own-pop-up)
- The Content Security Policy of the screens allows fonts from your own site

## 1.0.0

The first version.

- `blockberg/media`: a file manager and picker for plain PHP or any PSR-15 app, with folders, search, uploads, alt texts and
  a picture editor
- `picker.js` for form fields, TinyMCE, CKEditor and Tiptap, from the library or as a static file
- `blockberg/media-laravel`, `blockberg/media-symfony` and `blockberg/media-yii3`
- Blockberg Floes, our plugins: `SlugNames` writes names for clean addresses, and you can write your own for names
- A zip for XAMPP and shared hosting
