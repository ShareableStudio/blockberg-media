# Blockberg Media

[![Latest version](https://img.shields.io/packagist/v/blockberg/media)](https://packagist.org/packages/blockberg/media)
[![CI](https://img.shields.io/github/actions/workflow/status/ShareableStudio/blockberg-media/ci.yml?branch=main&label=CI)](https://github.com/ShareableStudio/blockberg-media/actions/workflows/ci.yml?query=branch%3Amain)
[![PHP](https://img.shields.io/packagist/dependency-v/blockberg/media/php)](https://packagist.org/packages/blockberg/media)

A free file manager and media library for any PHP app. Works with any editor, or none.

**[Try it in your browser](https://blockberg.dev/demo/media/)**, with nothing to install. Your files stay on your device.

![The library: folders on the left, pictures in the middle, the details of the chosen one on the right](docs/images/library.png)

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Quick start](#quick-start)
- [Blockberg Floes](#blockberg-floes)
- [Documentation](#documentation)
- [Credits](#credits)
- [Licence](#licence)

## Features

**For the people who use it**

- Folders, search, sorting and a filter by type, as a grid or a list
- Upload by dropping files anywhere on the page
- Rename, move, duplicate, delete and download, with buttons or a right click
- Alt text and caption for every picture
- A picture editor: crop, turn, mirror, make smaller, and save over the file or as a copy
- In English and Vietnamese, with the keyboard, and on a phone

**For your app**

- A picker for your forms and for TinyMCE, CKEditor and Tiptap: one script, one attribute
- No database, no framework, no Node. Packages for Laravel, Symfony and Yii3
- You decide who may do what, for each action and each folder
- [Blockberg Floes](#blockberg-floes), our plugins: add your own rules without changing the library
- [Your own look](docs/theming.md), dark too: colours, font, title and logo, with a few CSS variables
- Files on the server, on [Amazon S3 or Cloudflare R2](docs/s3.md), or in your own storage
- Events, an HTTP API, and hooks that ask or refuse before something is changed
- PHP 8.2 – 8.6, with GD or Imagick for thumbnails and image editing

**Safe by default**

- Everything is refused until you say who may use it
- Only known file types, and the content has to match the name
- On Apache an uploaded script never runs; nginx needs one rule, which is in the docs
- The place where a photo was taken is removed from JPEG files

[How it protects your site](docs/security.md)

## Screenshots

| The picker, over your own page | The picture editor |
|---|---|
| ![The picker with a picture chosen and the button Insert](docs/images/picker.png) | ![The picture editor with a crop of 16:9](docs/images/editor.png) |

<img src="docs/images/phone.png" width="260" alt="The library on a phone">

## Quick start

```
composer require blockberg/media
```

```php
// media.php
session_start();
require 'vendor/autoload.php';

use Blockberg\Media\{Config, MediaLibrary};

(new MediaLibrary(new Config(
    folder: __DIR__ . '/uploads',
    url: '/uploads',
    access: fn (): bool => isset($_SESSION['user_id']),
)))->run();
```

```html
<input id="cover" name="cover">
<button type="button" data-blockberg-media="#cover" data-types="image">Choose</button>
<script src="media.php?r=picker.js"></script>
```

## Blockberg Floes

A floe is a plugin of Blockberg: a piece of ice next to the big one.

| Floe | What it does | Where |
|---|---|---|
| `SlugNames` | Turns `Ảnh Đẹp.JPG` into `anh-dep.jpg` | In the library |
| `ResizeImages` | Makes large pictures smaller on upload | In the library |
| `S3Files` | Keeps the files on [Amazon S3 or Cloudflare R2](docs/s3.md) | `composer require blockberg/media-s3` |

```php
use Blockberg\Media\Floe\{ResizeImages, SlugNames};

new Config(
    // ...
    floes: [new SlugNames(), new ResizeImages(2560, 2560)],
);
```

## Documentation

- [Getting started](docs/getting-started.md), also on XAMPP without Composer
- [The picker](docs/picker.md) and [text editors](docs/editors.md)
- [Laravel, Symfony and Yii3](docs/frameworks.md)
- [Configuration](docs/configuration.md)
- [Amazon S3 and Cloudflare R2](docs/s3.md)
- [Theming](docs/theming.md): your colours, font, title and logo
- [Blockberg Floes](docs/floes.md): use one, or write your own
- [HTTP API](docs/http-api.md)
- [Security, and the rule nginx needs](docs/security.md)
- [Report a vulnerability](SECURITY.md)

## Credits

The idea started with [fileimagemanager](https://github.com/radekhulan/fileimagemanager) by Radek Hulán. The code
of Blockberg Media is written from scratch.

## Author

Yang <yang@shareable.studio>, Shareable.Studio · <https://blockberg.dev>

## Licence

MIT. See [LICENSE](LICENSE).
