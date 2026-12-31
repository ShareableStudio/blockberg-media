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
 * More values set the library up: only=View,Upload (permissions), slug=1, url=1, svg=1, nobody=1, and floes: a JSON
 * list of floes that are asked before a change, each {"on": ["delete", …], "ask" or "refuse": text, "lines": [[text,
 * address], …], "repeat": how many times the lines come, "button": text, "names": the only items it is about}. "{to}" in
 * a text is where the item goes.
 * folders: a JSON list of folders with permissions of their own, {"docs": "View,Rename", …}, for the folder and all in it.
 * The last one that fits counts, and "only" everywhere else.
 * For its look: styles=/a.css,/b.css, title=TEXT, logo=/a.png, fixed=vi (the option "locale").
 */

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Config;
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\BeforeDelete;
use Blockberg\Media\Floe\BeforeEdit;
use Blockberg\Media\Floe\BeforeMove;
use Blockberg\Media\Floe\BeforeRename;
use Blockberg\Media\Floe\BeforeUpload;
use Blockberg\Media\Floe\Line;
use Blockberg\Media\MediaLibrary;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

$root = dirname(__DIR__, 5);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$name = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['lib'] ?? 'default'));

if (str_starts_with($path, '/uploads/') && !str_contains($path, '..')) {
    $file = $root . '/runtime/browser/' . substr($path, 9);
    if (!is_file($file)) {
        http_response_code(404);

        return;
    }
    $types = ['svg' => 'image/svg+xml', 'css' => 'text/css; charset=utf-8', 'ttf' => 'font/ttf'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? mime_content_type($file)));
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

$floe = static fn (array $rule): object => new class ($rule) implements BeforeDelete, BeforeEdit, BeforeMove, BeforeRename, BeforeUpload {
    public function __construct(private readonly array $rule)
    {
    }

    public function beforeDelete(array $items): ?Answer
    {
        return $this->answer('delete', $items[0]->path);
    }

    public function beforeEdit(StoredItem $image): ?Answer
    {
        return $this->answer('edit', $image->path);
    }

    public function beforeMove(array $items, StoragePath $folder): ?Answer
    {
        return $this->answer('move', $items[0]->path, $folder->value);
    }

    public function beforeRename(StoredItem $item, StoragePath $to): ?Answer
    {
        return $this->answer('rename', $item->path, $to->value);
    }

    public function beforeUpload(StoragePath $file, string $mime, int $size): ?Answer
    {
        return $this->answer('upload', $file);
    }

    private function answer(string $hook, StoragePath $item, string $to = ''): ?Answer
    {
        if (!in_array($hook, $this->rule['on'], true) || !in_array($item->name(), $this->rule['names'] ?? [$item->name()], true)) {
            return null;
        }
        if (isset($this->rule['refuse'])) {
            return Answer::refuse(str_replace('{to}', $to, $this->rule['refuse']));
        }
        $lines = array_map(static fn (array $line): Line => new Line(...$line), $this->rule['lines'] ?? []);

        return Answer::ask(
            str_replace('{to}', $to, $this->rule['ask']),
            array_merge(...array_fill(0, $this->rule['repeat'] ?? 1, $lines)),
            $this->rule['button'] ?? null,
        );
    }
};

$only = isset($_GET['only']) ? explode(',', $_GET['only']) : null;
$folders = json_decode($_GET['folders'] ?? '{}', true, 8, JSON_THROW_ON_ERROR);
$access = static function (Permission $permission, StoragePath $path) use ($only, $folders): bool {
    $allowed = $only;
    foreach ($folders as $folder => $permissions) {
        if ($path->isWithin(StoragePath::from($folder))) {
            $allowed = explode(',', $permissions);
        }
    }

    return $allowed === null || in_array($permission->name, $allowed, true);
};
(new MediaLibrary(new Config(
    folder: $root . '/runtime/browser/' . $name,
    url: '/uploads/' . $name,
    access: isset($_GET['nobody']) ? null : $access,
    allowSvg: isset($_GET['svg']),
    allowUrl: isset($_GET['url']),
    slugNames: isset($_GET['slug']),
    floes: array_map($floe, json_decode($_GET['floes'] ?? '[]', true, 8, JSON_THROW_ON_ERROR)),
    styles: isset($_GET['styles']) ? explode(',', $_GET['styles']) : [],
    title: $_GET['title'] ?? null,
    logo: $_GET['logo'] ?? null,
    locale: $_GET['fixed'] ?? null,
)))->run();
