# Theming

The screens can take the colours, the font and the name of your app. Everything here is optional.

```php
new Config(
    // ...
    styles: ['/css/media-theme.css'],
    title: 'Our pictures',
    logo: '/images/logo.svg',
    locale: 'vi',
);
```

```css
/* media-theme.css */
:root {
    --blockberg-media-main: #0b6e4f;
    --blockberg-media-main-text: #fff;
    --blockberg-media-radius: 3px;
}
```

## The variables

Set them on `:root`. Set only those you need:

- `selected` follows `main`, and `main` follows `text`. `quiet`, `line`, `field` and `soft` are mixed from `text` and
  `paper`
- `error`, `focus`, `color-scheme`, `radius`, `font` and `backdrop` follow nothing: they keep their default until you set
  them. A [dark theme](#a-dark-theme) has to set the first three

| Variable | Default | For |
|---|---|---|
| `--blockberg-media-paper` | `#fff` | Background of the screens, dialogs and menus |
| `--blockberg-media-text` | `#111` | Text, icons, and the frame of buttons |
| `--blockberg-media-main` | the text | The main button, such as Upload and Insert |
| `--blockberg-media-main-text` | the paper | Text on it |
| `--blockberg-media-selected` | the main colour | Chosen files, the open folder, a button that is switched on |
| `--blockberg-media-selected-text` | the text on the main colour | Text on it |
| `--blockberg-media-quiet` | mixed, `#636363` | Less important text |
| `--blockberg-media-line` | mixed, `#ddd` | Lines between the parts |
| `--blockberg-media-field` | mixed, `#8a8a8a` | Frame of text fields |
| `--blockberg-media-soft` | mixed, `#f3f3f3` | Soft background: previews, the folder under the mouse |
| `--blockberg-media-error` | `#b00020` | Error messages; their background follows |
| `--blockberg-media-focus` | `#2f6bff` | Frame around what the keyboard is on |
| `--blockberg-media-backdrop` | black, half transparent | What lies between the page and a dialog |
| `--blockberg-media-radius` | `8px` | Round corners; larger parts get more of it. `0px` for none |
| `--blockberg-media-font` | the font of the system | Font family |
| `--blockberg-media-color-scheme` | `light` | `light` or `dark`: scroll bars, players and other parts drawn by the browser |

- Browsers without `color-mix()` (before Chrome 111, Firefox 113 and Safari 16.2) can't mix: there these four keep the
  greys above, unless you set them
- Check the contrast of each text on its background: at least 4.5 : 1. Above all, set `--blockberg-media-main-text`
  together with `--blockberg-media-main`
- The picture editor stays dark, with colours of its own, so a picture is seen as it is. It takes the font and the
  corners, and its list of sizes, once opened, has the colours of the theme
- The order of the stylesheets does not matter

**What is stable:** these variables and the options keep their names and meaning in all 1.x versions. Class names and
the HTML are not part of that. They can change in any version, so a rule for `.button` or `.tile` may stop working.

## A dark theme

```css
:root {
    --blockberg-media-color-scheme: dark;
    --blockberg-media-paper: #17191d;
    --blockberg-media-text: #ececec;
    --blockberg-media-quiet: #a3a3a5;
    --blockberg-media-line: #35373b;
    --blockberg-media-field: #808183;
    --blockberg-media-soft: #222427;
    --blockberg-media-main: #7aa2ff;
    --blockberg-media-main-text: #10131a;
    --blockberg-media-error: #ff9aa5;
    --blockberg-media-focus: #7aa2ff;
}
```

- Always set `color-scheme`, `paper`, `text`, `error` and `focus`. With `color-scheme` the browser draws its own parts
  dark, and dialogs get a thin edge, because a shadow can't be seen on dark
- `quiet`, `line`, `field` and `soft` are here for browsers without `color-mix()`
- Put it inside `@media (prefers-color-scheme: dark) { ... }` to follow the setting of the user

## The backdrop

Before Chrome 122, Firefox 120 and Safari 17.4 the backdrop of a dialog does not see what is set on `:root`. Name it too:

```css
:root, ::backdrop {
    --blockberg-media-backdrop: rgb(20 30 60 / 60%);
}
```

## Your stylesheets

- `styles` is a list of paths on the same site, each starting with one `/`. Addresses of other sites are refused
- To make browsers take a new version, change the address: `/css/media-theme.css?v=2`
- A font has to come from the same site too:

```css
@font-face {
    font-family: 'Our Font';
    src: url('/fonts/our-font.woff2') format('woff2');
}

:root {
    --blockberg-media-font: 'Our Font', sans-serif;
}
```

## Title, logo and language

- `title` is the heading and the title of the page. With `title: ''` there is no heading; screen readers still get a name
- `logo` is a path on the same site, or an address on the server of `url`, such as your CDN. It is shown up to 160 × 32
  pixels, before the title. For the logo alone, give `title: ''` too. On a phone only the logo is shown
- `locale` fixes the language: `en` or `vi`. The button for the language is gone, and `locale` in the address or in the
  picker's options no longer changes the screens. Without it, those two choose the language the screens start with
- With a fixed `locale`, give the [picker](picker.md) the same one. Your page does not know the option, and the name of
  the frame and its Close button would be in the language of the browser

## The picker

The screens in the picker take the theme from `styles`. The frame around them belongs to your page, and reads the
variables `backdrop`, `paper`, `text`, `radius` and `font`, with the same prefix, from there.
Load the same stylesheet in the page, or set these on its `:root`.
