# Blockberg Media

A free file manager and media library for any PHP app. Works with any editor, or none.

> **In development.** The core and its HTTP API exist; the screens and the picker do not yet.

- No database, no framework, no Node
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

- [Configuration](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/configuration.md)
- [HTTP API](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/http-api.md)
- [Security, and the rule nginx needs](https://github.com/ShareableStudio/blockberg-media/blob/main/docs/security.md)
- [Report a vulnerability](https://github.com/ShareableStudio/blockberg-media/blob/main/SECURITY.md)

## Credits

The idea started with [fileimagemanager](https://github.com/radekhulan/fileimagemanager) by Radek Hulán. The code
of Blockberg Media is written from scratch.

## Licence

MIT. See [LICENSE](LICENSE).
