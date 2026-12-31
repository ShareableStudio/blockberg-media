# Configuration

Everything is given to `Config`. Only `folder` and `url` are required, but nobody can use the library until `access`
says who may.

```php
use Blockberg\Media\{Config, MediaLibrary};

(new MediaLibrary(new Config(
    folder: __DIR__ . '/uploads',
    url: '/uploads',
    access: fn (): bool => isset($_SESSION['user_id']),
    slugNames: true,
)))->run();
```

| Option | Default | Meaning |
|---|---|---|
| `folder` | required | Full path of the folder with the files. It is created when it does not exist |
| `url` | required | Address of that folder: `/uploads` or `https://cdn.example.com/uploads` |
| `access` | nobody | Who may do what, see below |
| `extensions` | the usual types | List of allowed file types: `['jpg', 'png', 'pdf']` |
| `moreTypes` | none | [Types allowed beside these](#more-file-types), also your own |
| `allowSvg` | `false` | Allow SVG files; they are cleaned on upload |
| `allowUrl` | `false` | Allow uploading from a web address. Needs the PHP extension curl |
| `slugNames` | `false` | Write new names for clean addresses, see below |
| `maxBytes` | 20 MB | Largest file. PHP's `upload_max_filesize` and `post_max_size` also apply |
| `maxPixels` | 40 million | Largest picture, width × height. For AVIF this is only what the file says |
| `dataFolder` | `.blockberg` in `folder` | Where thumbnails, alt texts and captions are kept |
| `storage` | files on this server | Your own `Storage`. For Amazon S3 and Cloudflare R2 there is [a floe](s3.md) |
| `details` | JSON files | Your own `DetailsStore`, for example in a database |
| `csrf` | a token in the PHP session | Your own `Csrf` |
| `images` | GD, otherwise Imagick | Your own `ImageDriver` |
| `floes` | none | A list of [Blockberg Floes](floes.md); they run in this order |
| `styles` | none | Your own stylesheets, loaded after ours, to give the screens [another look](theming.md) |
| `title` | `Blockberg Media` | Your own heading and page title. An empty text shows no heading |
| `logo` | none | Address of a picture before the title |
| `locale` | the user chooses | `en` or `vi`: fixes the language and hides the button for it, see [theming](theming.md#title-logo-and-language) |
| `events` | none | A PSR-14 dispatcher; it receives `FileUploaded`, `ItemMoved`, `ItemDeleted` and `ImageEdited`, after it happened. To take part before, write a [floe](floes.md#before-something-is-changed) |

## More file types

| | |
|---|---|
| Allowed by default | jpg, jpeg, png, gif, webp, avif, mp4, m4v, webm, mov, mp3, m4a, ogg, wav, pdf, txt, csv, docx, xlsx, pptx, odt, ods, odp |
| Known, but off | doc, xls, ppt, rtf, zip, rar, 7z, bmp. Name them in `moreTypes` or `extensions` |
| SVG | `allowSvg: true` |

```php
moreTypes: ['doc', 'zip', 'dwg' => ['mime' => 'image/vnd.dwg']],
```

What is in `moreTypes` is allowed beside the default types, or beside your list in `extensions`. A type the library does
not know is declared with:

| Key | Default | Meaning |
|---|---|---|
| `mime` | required | Its MIME type |
| `detected` | the one in `mime` | List of what PHP's `finfo` may say about the content. It differs between PHP versions |
| `kind` | `document` | `image`, `video`, `audio` or `document` |
| `starts` | not checked | List of first bytes, of which the file must have one: `['AC10']`. Required when `detected` has `application/octet-stream`, which is what `finfo` says of everything it does not know |

- In YAML, number the names: `moreTypes: { 0: doc, 1: zip, dwg: { mime: image/vnd.dwg } }`
- To see what PHP finds: `php -r 'echo (new finfo(FILEINFO_MIME_TYPE))->file("plan.dwg");'`
- Types that a server or a browser could run, such as `php`, `html`, `xml`, `js` or `css`, can't be declared, neither by
  extension nor by MIME type. A file of an added type whose content starts with `<` is refused too
- With `kind` `image`, PHP has to be able to read the size of the picture, because `maxPixels` is checked. If it can't,
  as with HEIC before PHP 8.5, use `document`
- A type with the MIME type or the content of a JPEG, PNG, GIF, WebP, AVIF or BMP is checked and treated as such a picture,
  whatever its `kind`
- A bmp has no thumbnail and can't be edited: the browser shows the file itself
- Old Office files can hold macros, and archives can hold anything: what is inside is not checked

## Who may do what

A function that returns `true` to allow. It may look at the permission and the path:

```php
use Blockberg\Media\Access\Permission;
use Blockberg\Media\Storage\StoragePath;

access: fn (Permission $permission, StoragePath $path): bool => match ($permission) {
    Permission::View => isset($_SESSION['user_id']),
    default => ($_SESSION['role'] ?? '') === 'editor',
},
```

The function gets the exact path, not the folders above it. To close a folder with everything in it, use `isWithin()`:

```php
access: fn (Permission $permission, StoragePath $path): bool =>
    isset($_SESSION['user_id']) && !$path->isWithin(StoragePath::from('private')),
```

An action on a folder takes everything in it along, without asking for each file: see
[security](security.md#know-this).

`isset($_SESSION['user_id'])` alone lets everybody who is signed in delete files too. If anyone can register on your
site, check a role, or give each user a folder.

Instead of a function you can give an object that implements `Access`. These are the permissions:

| Permission | Allows | Asked for |
|---|---|---|
| `View` | See, search and download files | The folder or file |
| `Upload` | Upload files, also from a web address | The folder |
| `CreateFolder` | Create a folder | The folder it goes into, and the new one |
| `Rename` | Rename, together with `View` | The old and the new path |
| `Move` | Move, together with `View` | What is moved, and the folder it goes into |
| `Copy` | Duplicate, together with `View` | What is copied, and the folder it goes into |
| `Delete` | Delete | What is deleted |
| `EditImage` | Edit a picture. "Save as a copy" also needs `View` and `Copy` | The picture |
| `EditDetails` | Change the alt text and the caption | The file |

The screens show only the buttons and menu entries that are allowed in the folder. When your function refuses a single
file in it, its buttons are still there, and the server refuses the action. To have the user asked first, or to refuse
with a reason of your own, write a [floe](floes.md#before-something-is-changed).

When you use `run()`, the session is closed once the first permission was given, so many thumbnails load at the same
time. `access` can still read `$_SESSION`; write to it before `run()`.

## A folder for each user

`Config` is made for each request, so the folder can depend on who is signed in:

```php
folder: __DIR__ . '/uploads/users/' . (int) $_SESSION['user_id'],
url: '/uploads/users/' . (int) $_SESSION['user_id'],
```

## Clean names

With `slugNames: true`, `Ảnh Đẹp Đà Lạt.JPG` is stored as `anh-dep-da-lat.jpg`, and a new folder `Hình ảnh 2026` becomes
`hinh-anh-2026`.

- `slugNames: true` is short for the floe `SlugNames`, after the other [floes](floes.md)
- It applies to uploads, new folders and renaming. Existing files keep their names
- Latin letters with marks, Vietnamese included, work on every server. Other scripts are converted when the PHP
  extension intl is there; otherwise their letters stay

## In a framework

`MediaLibrary` is a PSR-15 request handler: pass it a PSR-7 request with `handle($request)`. `csrfToken()` gives the
token for your own forms.
