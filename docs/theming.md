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
    --blockberg-main: #0b6e4f;
    --blockberg-main-text: #fff;
    --blockberg-radius: 3px;
}
```

## The variables

Set them on `:root`. Set a few only: the others follow.

| Variable | Default | For |
|---|---|---|
| `--blockberg-paper` | `#fff` | Background of the screens, dialogs and menus |
| `--blockberg-text` | `#111` | Text, icons, and the frame of buttons |
| `--blockberg-main` | the text | The main button, such as Upload and Insert |
| `--blockberg-main-text` | the paper | Text on it |
| `--blockberg-selected` | the main colour | Chosen files, the open folder, a button that is switched on |
| `--blockberg-selected-text` | the text on the main colour | Text on it |
| `--blockberg-quiet` | `#636363` | Less important text |
| `--blockberg-line` | `#ddd` | Lines between the parts |
| `--blockberg-field` | `#8a8a8a` | Frame of text fields |
| `--blockberg-soft` | `#f3f3f3` | Soft background: previews, the folder under the mouse |
| `--blockberg-error` | `#b00020` | Error messages; their background follows |
| `--blockberg-focus` | `#2f6bff` | Frame around what the keyboard is on |
| `--blockberg-backdrop` | black, half transparent | What lies between the page and a dialog |
| `--blockberg-radius` | `8px` | Round corners; larger parts get more of it. `0px` for none |
| `--blockberg-font` | the font of the system | Font family |
| `--blockberg-color-scheme` | `light` | `light` or `dark`: scroll bars, players and other parts drawn by the browser |

- `quiet`, `line`, `field` and `soft` are mixed from the text and the paper. In a browser without `color-mix()` (before
  Chrome 111, Firefox 113 and Safari 16.2) they keep the defaults above, unless you set them
- Check the contrast of each text on its background: at least 4.5 : 1. Above all, set `--blockberg-main-text` together
  with `--blockberg-main`
- The picture editor stays dark, with colours of its own, so a picture is seen as it is. It takes the font and the
  corners
- The order of the stylesheets does not matter

**What is stable:** these variables and the options keep their names and meaning in all 1.x versions. Class names and
the HTML are not part of that. They can change in any version, so a rule for `.button` or `.tile` may stop working.

## A dark theme

```css
:root {
    --blockberg-color-scheme: dark;
    --blockberg-paper: #17191d;
    --blockberg-text: #ececec;
    --blockberg-main: #7aa2ff;
    --blockberg-main-text: #10131a;
    --blockberg-error: #ff9aa5;
    --blockberg-focus: #7aa2ff;
}
```

Put it inside `@media (prefers-color-scheme: dark) { ... }` to follow the setting of the user.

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
    --blockberg-font: 'Our Font', sans-serif;
}
```

## Title, logo and language

- `title` is the heading and the title of the page. With `title: ''` there is no heading; screen readers still get a name
- `logo` is a path on the same site, or an address on the server of `url`, such as your CDN. It is shown up to 160 × 32
  pixels, before the title. For the logo alone, give `title: ''` too. On a phone only the logo is shown
- `locale` fixes the language: `en` or `vi`. The button for the language is gone, and `locale` in the address or in the
  picker's options no longer changes the screens. Without it, those two choose the language the screens start with

## The picker

The screens in the picker take the theme from `styles`. The frame around them belongs to your page, and reads
`--blockberg-backdrop`, `--blockberg-paper`, `--blockberg-text`, `--blockberg-radius` and `--blockberg-font` from there.
Load the same stylesheet in the page, or set these on its `:root`.
