# Blockberg Floes

A floe is a plugin of Blockberg: a piece of ice next to the big one. It adds something to the library without changing
it. It is a PHP class; give an object of it to `Config`:

```php
use Blockberg\Media\Floe\SlugNames;

new Config(
    folder: __DIR__ . '/uploads',
    url: '/uploads',
    access: fn (): bool => isset($_SESSION['user_id']),
    floes: [new SlugNames()],
);
```

They run in the order of the list.

| Floe | What it does |
|---|---|
| `SlugNames` | `Ảnh Đẹp.JPG` becomes `anh-dep.jpg`: see [clean names](configuration.md#clean-names) |
| `S3Files`, in the package `blockberg/media-s3` | Keeps the files on Amazon S3 or Cloudflare R2: see [S3 and R2](s3.md) |

## Write one

A floe implements the interface of the place it wants to take part in. More will follow.

### `NamesItems`: names of new files and folders

It is asked on upload, for a new folder, and when renaming. This one puts the date in front of every file:

```php
use Blockberg\Media\Floe\NamesItems;

final class DatedNames implements NamesItems
{
    public function fileName(string $name): string
    {
        // A file that is renamed has its date already.
        return preg_match('/^\d{4}-\d\d-\d\d-/', $name) === 1 ? $name : date('Y-m-d') . '-' . $name;
    }

    public function folderName(string $name): string
    {
        return $name;
    }
}
```

- Keep the extension. The name is checked afterwards like any other: a floe can't store a type of file that is not
  allowed, nor put a file into another folder
- When a file has that name already, the new one gets a number: `cat-2.jpg`
- Work with the name only. The floe runs before the permission is checked
- With several floes, each gets the name the one before it wrote. Put `SlugNames` last

### `StoresFiles` and `StoresData`: another place for the files

`StoresFiles` gives the `Storage` the files are in, instead of the folder. `StoresData` gives the `DataStorage` for
thumbnails, alt texts and captions, instead of `dataFolder`; what it returns must not be public. The comments of these
interfaces say what each method has to do. One floe can be both, and only one floe can do each.

To do something after a file was stored, moved, edited or deleted, use the [`events`](configuration.md).

## In a framework

- Laravel: name the class in `config/blockberg-media.php`, `'options' => ['floes' => [DatedNames::class]]`. The container
  makes it
- Yii3: the same, in the params of `blockberg/media-yii3`
- Symfony: a class that implements a floe interface is found by itself when it is a service with autoconfiguration, as
  the ones in `src/` are. The tag is `blockberg_media.floe`, and a `priority` on it sets the order

A floe that others can use is a Composer package of its own that requires `blockberg/media`. Give it the keyword
`blockberg-floe`, so people [find it on Packagist](https://packagist.org/?tags=blockberg-floe).
