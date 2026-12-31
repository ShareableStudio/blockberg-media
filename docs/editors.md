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

## One button for each type

`types` says what a button is for. The user then sees only such files, and can upload only such files:

```js
const image = await BlockbergMedia.open({ types: ['image'] });
const video = await BlockbergMedia.open({ types: ['video'] });
const file = await BlockbergMedia.open({ types: ['document'] });
```

The library has one address for all of them. `types` is no protection: the server takes every type its `Config` allows.
When a type needs its own folder, size limit or permission, give it [its own `Config`](configuration.md) with
`extensions` at an address of its own, and open that one: `open({ url: '/media-video.php', types: ['video'] })`.

The examples for CKEditor and Tiptap below have these three buttons.

## CKEditor 5

A small plugin adds the buttons `mediaImage`, `mediaVideo` and `mediaFile`:

```js
class BlockbergMediaButtons extends Plugin {
    init() {
        const { editor } = this;
        const add = (name, label, types, insert) => editor.ui.componentFactory.add(name, (locale) => {
            const button = new ButtonView(locale);
            button.set({ label, withText: true });
            button.on('execute', async () => {
                const file = await BlockbergMedia.open({ types });
                if (file) insert(file);
                editor.editing.view.focus();
            });
            return button;
        });

        add('mediaImage', 'Image', ['image'], ({ url, alt }) => editor.execute('insertImage', { source: { src: url, alt } }));
        // The editor needs the full address of a video.
        add('mediaVideo', 'Video', ['video'], ({ url }) => editor.execute('mediaEmbed', new URL(url, location.href).href));
        add('mediaFile', 'File', ['document'], ({ url, name }) => editor.model.change((writer) => {
            editor.model.insertContent(writer.createText(name, { linkHref: url }));
        }));
    }
}

ClassicEditor.create(element, {
    licenseKey: 'GPL',
    plugins: [Essentials, Paragraph, Image, ImageInsert, Link, MediaEmbed, BlockbergMediaButtons],
    toolbar: ['mediaImage', 'mediaVideo', 'mediaFile'],
    mediaEmbed: {
        // Saves the <video> itself, not only its address.
        previewsInData: true,
        extraProviders: [{
            name: 'file',
            url: /^.+\.(mp4|m4v|webm|mov)$/i,
            html: ([url]) => `<video controls src="${url.replaceAll('"', '%22')}"></video>`,
        }],
    },
});
```

For several pictures at once use `multiple: true` and give `insertImage` a list as its `source`.

The key `GPL` works with CKEditor from npm, not from its CDN, where the editor stays read-only.

## Tiptap

Tiptap has no node for a video file, so this makes one:

```js
const Video = Node.create({
    name: 'video',
    group: 'block',
    atom: true,
    addAttributes: () => ({ src: { default: null } }),
    parseHTML: () => [{ tag: 'video[src]' }],
    renderHTML: ({ HTMLAttributes }) => ['video', { ...HTMLAttributes, controls: '' }],
});

const editor = new Editor({ element, extensions: [StarterKit, Image, Video] });

const buttons = {
    image: { types: ['image'], node: ({ url, alt }) => ({ type: 'image', attrs: { src: url, alt } }) },
    video: { types: ['video'], node: ({ url }) => ({ type: 'video', attrs: { src: url } }) },
    file: { types: ['document'], node: ({ url, name }) => ({ type: 'text', text: name, marks: [{ type: 'link', attrs: { href: url } }] }) },
};

for (const [name, { types, node }] of Object.entries(buttons)) {
    document.querySelector(`#add-${name}`).onclick = async () => {
        const file = await BlockbergMedia.open({ types });
        if (file) editor.chain().focus().insertContent(node(file)).run();
    };
}
```

`Node` comes from `@tiptap/core`, `Image` from `@tiptap/extension-image`. The link is part of `StarterKit` since
Tiptap 3; add `@tiptap/extension-link` for Tiptap 2.

When your server cleans the HTML of the editor, let it keep `<video controls src>`.
