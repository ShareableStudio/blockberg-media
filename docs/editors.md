# Text editors

Every editor has a place to connect a file manager, and `BlockbergMedia.open()` is all it needs. Load the picker
first, in [one of two ways](picker.md#load-it): `<script src="media.php?r=picker.js"></script>`.

## Blockberg

[Blockberg](https://github.com/ShareableStudio/blockberg) needs only the address, and loads the picker itself:

```php
// The settings of blockberg/laravel, blockberg/symfony or blockberg/yii3
'editor' => ['mediaLibrary' => '/blockberg-media'],
```

## TinyMCE

```js
tinymce.init({
    selector: '#editor',
    plugins: 'image media link',
    toolbar: 'link image media',
    convert_urls: false,
    file_picker_types: 'file image media',
    file_picker_callback: async (insert, value, { filetype }) => {
        const types = { image: ['image'], media: ['video', 'audio'] }[filetype] ?? [];
        const file = await BlockbergMedia.open({ types });
        if (file) insert(file.url, filetype === 'image' ? { alt: file.alt } : { text: file.name });
    },
});
```

A folder button appears beside the address in the dialogs for pictures, media and links. The
[example](../examples/plain-php) has it.

## CKEditor 5

A small plugin adds a button named `blockbergMedia`:

```js
class BlockbergMediaButton extends Plugin {
    init() {
        const { editor } = this;
        editor.ui.componentFactory.add('blockbergMedia', (locale) => {
            const button = new ButtonView(locale);
            button.set({ label: 'Media', withText: true });
            button.on('execute', async () => {
                const files = await BlockbergMedia.open({ types: ['image'], multiple: true });
                if (files) {
                    editor.execute('insertImage', { source: files.map(({ url, alt }) => ({ src: url, alt })) });
                }
                editor.editing.view.focus();
            });
            return button;
        });
    }
}

ClassicEditor.create(element, {
    licenseKey: 'GPL',
    plugins: [Essentials, Paragraph, Image, ImageInsert, BlockbergMediaButton],
    toolbar: ['blockbergMedia'],
});
```

The key `GPL` works with CKEditor from npm, not from its CDN, where the editor stays read-only.

## Tiptap

```js
button.onclick = async () => {
    const files = await BlockbergMedia.open({ types: ['image'], multiple: true });
    if (files) {
        editor.chain().focus().insertContent(files.map(({ url, alt }) => ({ type: 'image', attrs: { src: url, alt } }))).run();
    }
};
```

It needs the extension `@tiptap/extension-image`.
