# The picker

One script, from the library itself: `<script src="media.php?r=picker.js"></script>`. It opens the library over the
page and gives back what was chosen.

## Without JavaScript

```html
<input id="cover" name="cover">
<img id="preview" alt="">
<button type="button" data-blockberg-media="#cover, #preview" data-types="image">Choose</button>
```

`data-blockberg-media` is a CSS selector. The address of the file goes into a field as its value, and into a picture as
its source. A field also gets the events `input` and `change`. `data-types`, `data-folder` and `data-locale` are the
options below.

## With JavaScript

```js
const file = await BlockbergMedia.open({ types: ['image'] });
if (file) {
    input.value = file.url;
}
```

| Option | Default | Meaning |
|---|---|---|
| `url` | where the script came from | Address of the library |
| `multiple` | `false` | Choose several files; the result is then a list |
| `types` | all | `image`, `video`, `audio`, `document`, or MIME types such as `image/png` |
| `folder` | the main folder | Folder to open first |
| `locale` | the language of the browser | `en` or `vi` |
| `csrf` | none | `{ header, token }`: one more header for every change, when something before the library asks for it |

The result is a [file](http-api.md#a-file), or `null` when the user closed the library.

- The library has to be on the same site as the page
- `types` helps the user. It is no protection: check on your server what your form receives
- If your site sends a Content Security Policy, allow `frame-src 'self'` and `script-src 'self'`
- The address of the library may have values of your own: `BlockbergMedia.open({ url: '/index.php?page=media' })`
