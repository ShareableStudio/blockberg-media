<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

require __DIR__ . '/session.php';

if (!isSignedIn()) {
    header('Location: index.php');

    return;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blockberg Media in TinyMCE</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<p><a href="index.php">Back</a></p>
<h1>TinyMCE</h1>
<textarea id="editor">&lt;p&gt;Choose the picture button, then the folder beside the address.&lt;/p&gt;</textarea>

<script src="media.php?r=picker.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tinymce@8.12.0/tinymce.min.js"
        integrity="sha384-fiA6qMez8uLDL9CJzDiR6RywYnm1AOHScoMygk4yVI2kX1LwKTGfy8/5HjekZsgy" crossorigin="anonymous"></script>
<script>
    tinymce.init({
        selector: '#editor',
        license_key: 'gpl',
        height: 480,
        plugins: 'image media link',
        toolbar: 'undo redo | bold italic | link image media',
        convert_urls: false,
        file_picker_types: 'file image media',
        file_picker_callback: async (insert, value, { filetype }) => {
            const types = { image: ['image'], media: ['video', 'audio'] }[filetype] ?? [];
            const file = await BlockbergMedia.open({ types });
            if (file) insert(file.url, filetype === 'image' ? { alt: file.alt } : { text: file.name });
        },
    });
</script>
</body>
</html>
