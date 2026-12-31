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

/*
 * The site the browser tests use, for PHP's own web server:
 *
 *   /media.php?lib=NAME   a library with its own folder, runtime/browser/NAME
 *   /page.html?lib=NAME   a page that opens the picker
 *   /static.html?lib=NAME a page with a static copy of the picker, told the library by data-url
 *   /js/picker.js         that static copy: the built picker.js, as a file of the site
 *   /uploads/NAME/…       the files, sent as a web server does
 *
 * More values set the library up: only=View,Upload (permissions), slug=1, url=1, svg=1, nobody=1.
 */

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Config;
use Blockberg\Media\MediaLibrary;

$root = dirname(__DIR__, 5);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$name = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['lib'] ?? 'default'));

if (str_starts_with($path, '/uploads/') && !str_contains($path, '..')) {
    $file = $root . '/runtime/browser/' . substr($path, 9);
    if (!is_file($file)) {
        http_response_code(404);

        return;
    }
    header('Content-Type: ' . (str_ends_with($file, '.svg') ? 'image/svg+xml' : mime_content_type($file)));
    readfile($file);

    return;
}

if ($path === '/page.html') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/page.html');

    return;
}

if ($path === '/static.html') {
    header('Content-Type: text/html; charset=utf-8');
    echo str_replace('LIBRARY', $name, (string) file_get_contents(__DIR__ . '/static.html'));

    return;
}

if ($path === '/js/picker.js') {
    header('Content-Type: text/javascript; charset=utf-8');
    readfile($root . '/packages/core/dist/picker.js');

    return;
}

if ($path !== '/media.php') {
    http_response_code(404);

    return;
}

require $root . '/vendor/autoload.php';
session_start();

$only = isset($_GET['only']) ? explode(',', $_GET['only']) : null;
(new MediaLibrary(new Config(
    folder: $root . '/runtime/browser/' . $name,
    url: '/uploads/' . $name,
    access: isset($_GET['nobody']) ? null : fn (Permission $permission): bool => $only === null || in_array($permission->name, $only, true),
    allowSvg: isset($_GET['svg']),
    allowUrl: isset($_GET['url']),
    slugNames: isset($_GET['slug']),
)))->run();
