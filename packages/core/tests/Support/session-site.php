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
 * A site for php -S that the tests of the session use. Values in the query set it up:
 *
 *   dir=       the media folder          log=       a file that gets one line per fact
 *   login=1    signs the visitor in and stops
 *   nosession=1  no session at all, an own Csrf instead
 *   slow=1     the storage takes a second to list a folder
 */

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Config;
use Blockberg\Media\MediaLibrary;
use Blockberg\Media\Security\Csrf;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$query = $_GET;
$log = (string) ($query['log'] ?? '');
$note = static function (string $line) use ($log): void {
    file_put_contents($log, $line . "\n", FILE_APPEND | LOCK_EX);
};

if (!isset($query['nosession'])) {
    session_start();
}
if (isset($query['login'])) {
    $_SESSION['user'] = 1;
    echo 'signed in';

    return;
}

// Shutdown functions run before PHP closes a session it still holds: 1 is "none", 2 is "active".
register_shutdown_function(static function () use ($note, $query): void {
    $note('end ' . ($query['r'] ?? '') . ' ' . session_status());
});

final class SlowStorage implements Storage
{
    public function __construct(private readonly Storage $inner, private readonly bool $slow, private readonly \Closure $note)
    {
    }

    public function list(StoragePath $folder): array
    {
        if ($this->slow) {
            // Which worker of the server has the request, and when it starts and ends: the test needs to know whether
            // two requests ran side by side.
            ($this->note)('slow-start ' . getmypid() . ' ' . sprintf('%.6f', microtime(true)));
            usleep(1_000_000);
            ($this->note)('slow-end ' . getmypid() . ' ' . sprintf('%.6f', microtime(true)));
        }

        return $this->inner->list($folder);
    }

    public function info(StoragePath $path): ?StoredItem
    {
        return $this->inner->info($path);
    }

    public function isTaken(StoragePath $path): bool
    {
        return $this->inner->isTaken($path);
    }

    public function read(StoragePath $file)
    {
        return $this->inner->read($file);
    }

    public function write(StoragePath $file, $content, bool $replace = false): void
    {
        $this->inner->write($file, $content, $replace);
    }

    public function move(StoragePath $from, StoragePath $to): void
    {
        $this->inner->move($from, $to);
    }

    public function copy(StoragePath $from, StoragePath $to): void
    {
        $this->inner->copy($from, $to);
    }

    public function delete(StoragePath $path): void
    {
        $this->inner->delete($path);
    }

    public function createFolder(StoragePath $folder): void
    {
        $this->inner->createFolder($folder);
    }
}

$own = new class () implements Csrf {
    public function token(): string
    {
        return 'own-token';
    }

    public function check(string $token): bool
    {
        return $token === 'own-token';
    }
};

(new MediaLibrary(new Config(
    folder: (string) $query['dir'],
    url: '/uploads',
    access: static function (Permission $permission) use ($note, $query): bool {
        $note('access ' . session_status() . ' ' . (isset($_SESSION['user']) ? 'user' : 'guest'));

        return isset($query['nosession']) || isset($_SESSION['user']);
    },
    csrf: isset($query['nosession']) ? $own : null,
    storage: new SlowStorage(new LocalStorage((string) $query['dir']), isset($query['slow']), $note),
)))->run();
