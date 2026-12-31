# The picker

One script. It opens the library over the page and gives back what was chosen.

## Load it

There are two ways. Everything below works the same with both.

**From the library** (recommended):

```html
<script src="/media.php?r=picker.js"></script>
```

**As a file of your own**: copy `vendor/blockberg/media/dist/picker.js` into your web folder, and say where the library
is:

```html
<script src="/js/picker.js" data-url="/media.php"></script>
```

| | From the library | As a file of your own |
|---|---|---|
| Setup | Nothing to copy | Copy the file, add `data-url` |
| After `composer update` | Always the right version | Copy it again, or an old picker meets a new library |
| Speed | PHP starts for each page view; the browser keeps the file and gets a short "not changed" | The web server or a CDN sends it, without PHP |
| Your own bundle or CDN | No | Yes. In a bundle there is no `data-url`: give `open()` the option `url` |
| Suits | Most sites, and admin pages | Busy pages, or when all scripts have to be static files |

Composer can copy the file for you:

```json
"scripts": {
    "copy-picker": "@php -r \"copy('vendor/blockberg/media/dist/picker.js', 'public/js/picker.js');\"",
    "post-install-cmd": "@copy-picker",
    "post-update-cmd": "@copy-picker"
}
```

The library itself, `media.php`, is needed in both ways, on the same site as the page.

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
| `url` | `data-url` of the script, or where the script came from | Address of the library |
| `multiple` | `false` | Choose several files; the result is then a list |
| `types` | all | `image`, `video`, `audio`, `document`, or MIME types such as `image/png` |
| `folder` | the main folder | Folder to open first |
| `locale` | the language of the browser | `en` or `vi` |
| `csrf` | none | `{ header, token }`: one more header for every change, when something before the library asks for it |
| `into` | over the page | An element of your page that the library fills, see [below](#in-your-own-pop-up) |

The result is a [file](http-api.md#a-file), or `null` when the user closed the library.

- The library has to be on the same site as the page
- Its frame takes the colours of a [theme](theming.md#the-picker), when your page has one
- `types` helps the user. It is no protection: check on your server what your form receives
- If your site sends a Content Security Policy, allow `frame-src 'self'` and `script-src 'self'`
- The address of the library may have values of your own: `BlockbergMedia.open({ url: '/index.php?page=media' })`

## In your own pop-up

When your app has pop-ups of its own, with a title and a close button, open the library inside one:

```js
const popup = openPopup('Choose a picture'); // your own function
const file = await BlockbergMedia.open({ types: ['image'], into: popup.body });
popup.close();
if (file) {
    input.value = file.url;
}
```

- The library fills the element, so the element needs a height, such as `height: 70vh`, and no padding
- There is no shade behind it, and the library has no close button: your pop-up has one
- When your pop-up removes the element from the page, the result is `null`. When it only hides the element, empty it:
  `popup.body.replaceChildren()`
- Escape inside the library gives `null` too. The focus is yours to give back
