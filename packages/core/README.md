# Blockberg Media

A free file manager and media library for any PHP app. Works with any editor, or none.

- Folders, search, upload by dropping, alt texts, and a picture editor: crop, turn, mirror, make smaller
- A picker for your forms and for TinyMCE, CKEditor and Tiptap
- Floes, the plugins of Blockberg: add your own rules without changing the library
- No database, no framework, no Node. Packages for Laravel, Symfony and Yii3
- In English and Vietnamese, on a phone too
- PHP 8.2 – 8.6, with GD or Imagick for thumbnails and image editing
- Safe by default: everything is refused until you say who may use it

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

## Floes

A floe is a plugin of Blockberg: a piece of ice next to the big one. `SlugNames` comes with the library and turns
`Ảnh Đẹp.JPG` into `anh-dep.jpg`:

```php
use Blockberg\Media\Floe\SlugNames;

new Config(
    // ...
    floes: [new SlugNames()],
);
```

## Documentation

- [Getting started](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/getting-started.md), also on XAMPP without Composer
- [The picker](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/picker.md) and [text editors](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/editors.md)
- [Laravel, Symfony and Yii3](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/frameworks.md)
- [Configuration](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/configuration.md)
- [Floes](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/floes.md): use one, or write your own
- [HTTP API](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/http-api.md)
- [Security, and the rule nginx needs](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/security.md)
- [Report a vulnerability](https://github.com/ShareableStudio/blockberg-media/blob/main/SECURITY.md)

## Credits

The idea started with [fileimagemanager](https://github.com/radekhulan/fileimagemanager) by Radek Hulán. The code
of Blockberg Media is written from scratch.

## Licence

MIT. See [LICENSE](LICENSE).
