# Getting started

## On XAMPP, without Composer

1. Download `blockberg-media.zip` from the releases, and unpack it into `htdocs`
2. Open `config.php` and write a password
3. Open <http://localhost/blockberg-media/>

XAMPP has GD switched off in some versions. Without it there are no thumbnails and no picture editing: in
`php.ini`, remove the `;` before `extension=gd` and restart Apache.

## In your project

```
composer require blockberg/media:^1.0@alpha
```

Write `media.php` in your web folder:

```php
session_start();
require __DIR__ . '/vendor/autoload.php';

use Blockberg\Media\{Config, MediaLibrary};

(new MediaLibrary(new Config(
    folder: __DIR__ . '/uploads',
    url: '/uploads',
    access: fn (): bool => isset($_SESSION['user_id']),
)))->run();
```

`access` answers one question: may this visitor use the library? Ask your own sign-in here. Until you do, everything is
refused.

- `media.php?r=app` is the library on its own page
- In a form, a button opens it over your page:

```html
<input id="cover" name="cover">
<button type="button" data-blockberg-media="#cover" data-types="image">Choose</button>

<script src="media.php?r=picker.js"></script>
```

`picker.js` can also be a [file of your own](picker.md#load-it).

Next: [the picker](picker.md) · [text editors](editors.md) · [Laravel, Symfony, Yii3](frameworks.md) ·
[configuration](configuration.md) · [security, and the rule nginx needs](security.md)

## When something is wrong

| You see | Reason |
|---|---|
| "Nobody may use this library yet" | `access` is not set |
| "You are not allowed to do this" | `access` returned something other than `true`: is the visitor signed in, and was `session_start()` called? |
| "Something went wrong" | The error log of PHP says what. Often the web server may not write into the folder |
| "The file is larger than this server accepts" | `upload_max_filesize` and `post_max_size` in `php.ini`; PHP starts with 2 MB |
| A picture without a thumbnail | GD and Imagick are both missing |
