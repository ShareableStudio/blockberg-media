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
| `extensions` | all known types but SVG | List of allowed file types: `['jpg', 'png', 'pdf']` |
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
| `events` | none | A PSR-14 dispatcher; it receives `FileUploaded`, `ItemMoved`, `ItemDeleted` and `ImageEdited` |

Known file types: jpg, jpeg, png, gif, webp, avif, svg, mp4, m4v, webm, mov, mp3, m4a, ogg, wav, pdf, txt, csv, docx,
xlsx, pptx, odt, ods, odp.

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

The permissions are `View`, `Upload`, `CreateFolder`, `Rename`, `Move`, `Copy`, `Delete`, `EditImage` and
`EditDetails`. Instead of a function you can give an object that implements `Access`.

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
