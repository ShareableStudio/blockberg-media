# Blockberg Media

A free file manager and media library for any PHP app. Works with any editor, or none.

> **Alpha.** It works and is tested, but may still change before 1.0.

- Folders, search, upload by dropping, alt texts, and a picture editor: crop, turn, mirror, make smaller
- A picker for your forms and for TinyMCE, CKEditor and Tiptap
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

- [Getting started](docs/getting-started.md), also on XAMPP without Composer
- [The picker](docs/picker.md) and [text editors](docs/editors.md)
- [Laravel, Symfony and Yii3](docs/frameworks.md)
- [Configuration](docs/configuration.md)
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
