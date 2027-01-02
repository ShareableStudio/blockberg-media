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
| `ResizeImages` | Makes large pictures smaller on upload |

### Smaller pictures

```php
use Blockberg\Media\Floe\ResizeImages;

floes: [new ResizeImages(1600, 1200)],
```

A new picture that is wider than 1600 or higher than 1200 pixels is made to fit, and keeps its shape. A photo is measured
as people see it, also when the phone was turned.

- It applies to uploads, also from a web address. Files that are there already stay as they are, and no picture is made
  larger
- JPEG, PNG, GIF and WebP. Moving pictures, SVG, AVIF, BMP, WebP files that say in EXIF how they are turned (browsers don't
  turn them), and pictures the server has not enough memory for are stored unchanged
- So is a picture that would need more bytes when it is smaller, as some drawings with few colours do
- `maxPixels` and `maxBytes` count for the file that is sent: a picture above them is refused, not made smaller
- The original is not kept. Imagick keeps the colour profile, GD only that of a JPEG or PNG in RGB

## Write one

A floe implements the interface of the place it wants to take part in, or of several.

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

### `ChangesUploads`: the content of new files

It is asked for every upload, after the name and the content were checked and before the file is stored. This one writes
photos as WebP:

```php
use Blockberg\Media\Floe\{ChangedUpload, ChangesUploads, Upload};
use Blockberg\Media\Image\{ImageDriver, ImageEdit};

final class PhotosAsWebp implements ChangesUploads
{
    public function changeUpload(Upload $upload, ?ImageDriver $images): ?ChangedUpload
    {
        if ($upload->mime !== 'image/jpeg' || $images?->supports('image/webp') !== true) {
            return null;
        }

        $target = tempnam(sys_get_temp_dir(), 'webp');
        try {
            $images->edit($upload->path, $upload->mime, $target, 'image/webp', new ImageEdit());

            return new ChangedUpload(file_get_contents($target), pathinfo($upload->name, PATHINFO_FILENAME) . '.webp');
        } finally {
            unlink($target);
        }
    }
}
```

- `null` leaves the file as it is. `$images` is `null` on a server without GD and Imagick
- `$upload->isAnimated()` says whether it is a moving GIF, WebP or PNG; the image drivers would keep only the first picture
- For large content, such as a video, write a temporary file and give `ChangedUpload::fromFile($path, $name)`. The library
  takes that file over and deletes it, also when the upload is refused
- What you give back is checked like an upload: name, type, content, `maxBytes` and `maxPixels`. When it fails, the upload
  is refused
- An exception of the image driver refuses the upload too. Catch it to store the file unchanged
- With several floes, each gets what the one before it made. The floes for names have run already

### Before something is changed

These are asked after the permission was checked and before anything is changed:

| Interface | Method | Asked before |
|---|---|---|
| `BeforeDelete` | `beforeDelete(array $items)` | Files or folders are deleted |
| `BeforeRename` | `beforeRename(StoredItem $item, StoragePath $to)` | A file or folder gets another name |
| `BeforeMove` | `beforeMove(array $items, StoragePath $folder)` | Files or folders go into another folder |
| `BeforeEdit` | `beforeEdit(StoredItem $image)` | An edited picture replaces the old one; not when it is saved as a copy |
| `BeforeUpload` | `beforeUpload(StoragePath $file, string $mime, int $size)` | An uploaded file is stored, also one from a web address |

Each returns `null` to go on, or an `Answer`: `Answer::ask()` shows the user a question first, `Answer::refuse()` says
why it can't be done. This one asks before a file is deleted that a page still uses:

```php
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\BeforeDelete;
use Blockberg\Media\Floe\Line;

final class AskBeforeDeletingUsedFiles implements BeforeDelete
{
    public function __construct(private readonly Pages $pages)
    {
    }

    public function beforeDelete(array $items): ?Answer
    {
        $lines = [];
        foreach ($items as $item) {
            // A chosen folder is one item: look for everything below it.
            $pages = $item->isFolder ? $this->pages->usingFolder($item->path->value) : $this->pages->using($item->path->value);
            foreach ($pages as $page) {
                $lines[] = new Line($page->title, '/pages/' . $page->id);
            }
        }

        return $lines === [] ? null : Answer::ask('These pages use it:', $lines, 'Delete it anyway');
    }
}
```

- `$items` is a list of `StoredItem`, everything that was chosen, in one call. `$item->path->value` is the path, such as
  `images/cat.jpg`
- All texts are plain text, not HTML, and are shown as they are: write them in the language of your users
- A line is a text or a `Line` with a link, which opens in a new tab. The address starts with `https://`, `http://` or a
  single `/`, and has no spaces, control characters or `\`; anything else throws a `FloeException`. Use `rawurlencode()`
  for each part that comes from your data: `'/pages/' . rawurlencode($page->slug)`
- The third value of `ask()` is the text of the button to go on. Without it, or with more than one question, the library
  uses its own
- With several floes all are asked. The first refusal wins; otherwise the user sees all questions together
- When the user goes on, the floes are asked again: a question is then passed over, a refusal still counts. So only
  look here, and change nothing; for that there are the events
- An upload can only be refused. `Answer::ask()` from `beforeUpload()` throws a `FloeException`. `$file` has the name
  the file will have, and `$size` is what will be stored
- When a floe throws, nothing was changed, and the error goes to the log like any other
- To protect files that are used, implement `BeforeDelete`, `BeforeRename`, `BeforeMove` and `BeforeEdit` together: a
  new name or folder changes the address too, and an edit changes the picture at the same address
- Copying and "Save as a copy" ask no floe. So `BeforeUpload` alone is no quota and no lock for a folder: use
  [`access`](configuration.md) for that

The library asks one question itself: before a folder is deleted that has files of types it doesn't show. Files
with a name the library can't use are not counted, but they are deleted with the folder: hidden files, which start with a
dot, and names such as `a: b.psd`, with a space or a dot at the end, or reserved on Windows, such as `con.txt`.

### Afterwards

To do something after a file was stored, moved, edited or deleted, use the [`events`](configuration.md).

## In a framework

- Laravel: name the class in `config/blockberg-media.php`, `'options' => ['floes' => [DatedNames::class]]`. The container
  makes it. When the constructor needs values, say them in `AppServiceProvider::register()`, and put
  `ResizeImages::class` in the list:

  ```php
  $this->app->bind(ResizeImages::class, fn (): ResizeImages => new ResizeImages(1600, 1200));
  ```

- Yii3: the same, in the params of `blockberg/media-yii3`. The values go in `config/common/di/`:
  `ResizeImages::class => ['__construct()' => [1600, 1200]]`
- Symfony: a class that implements a floe interface is found by itself when it is a service with autoconfiguration, as
  the ones in `src/` are. The tag is `blockberg_media.floe`, and a `priority` on it sets the order.
  A floe of the library, or one with values, is written in `config/services.yaml`:

  ```yaml
  Blockberg\Media\Floe\ResizeImages:
      arguments: [1600, 1200]
      autoconfigure: true
  ```

A floe that others can use is a Composer package of its own that requires `blockberg/media`. Give it the keyword
`blockberg-floe`, so people [find it on Packagist](https://packagist.org/?tags=blockberg-floe).
