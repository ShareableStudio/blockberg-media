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

namespace Blockberg\Media\Tests\Support;

use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/**
 * The smallest complete Storage: everything is in memory. It passes {@see StorageCases}, so it can be read as an
 * example of what the interface asks for.
 */
final class MemoryStorage implements Storage
{
    /** @var list<string> the paths of the files that were opened */
    public array $opened = [];

    /** @var array<array-key, array{?string, int, string}> content (null for a folder), time and version by path */
    private array $items = [];

    private readonly int $created;

    private int $writes = 0;

    /**
     * @param \Closure(): int|null $clock       the time of new files, for a test that needs to choose it
     * @param bool                 $hasVersions whether a file has a version; a storage may leave it out
     */
    public function __construct(private readonly ?\Closure $clock = null, private readonly bool $hasVersions = true)
    {
        $this->created = $this->now();
    }

    public function list(StoragePath $folder): array
    {
        if (!$this->existing($folder)->isFolder) {
            throw new NotFoundException('The folder does not exist.');
        }

        $items = [];
        foreach (array_keys($this->items) as $value) {
            $path = StoragePath::from((string) $value);
            if ($path->parent()->equals($folder)) {
                $items[] = $this->existing($path);
            }
        }

        return $items;
    }

    public function info(StoragePath $path): ?StoredItem
    {
        if ($path->isRoot()) {
            return new StoredItem($path, true, 0, $this->created);
        }
        if (!isset($this->items[$path->value])) {
            return null;
        }
        [$content, $modified, $version] = $this->items[$path->value];

        return new StoredItem($path, $content === null, strlen($content ?? ''), $modified, $version);
    }

    public function isTaken(StoragePath $path): bool
    {
        return $this->info($path) !== null;
    }

    public function read(StoragePath $file)
    {
        $content = $this->existing($file)->isFolder ? null : $this->items[$file->value][0];
        if ($content === null) {
            throw new NotFoundException('The file does not exist.');
        }
        $this->opened[] = $file->value;

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false || fwrite($stream, $content) !== strlen($content) || !rewind($stream)) {
            throw new StorageException('Could not open the file.');
        }

        return $stream;
    }

    public function write(StoragePath $file, $content, bool $replace = false): void
    {
        $this->checkParent($file);
        $there = $this->info($file);
        if ($there !== null && (!$replace || $there->isFolder)) {
            throw new ConflictException('Something with this name exists already.');
        }

        $bytes = stream_get_contents($content);
        if ($bytes === false) {
            throw new StorageException('Could not read the content.');
        }
        $this->items[$file->value] = [$bytes, $this->now(), $this->newVersion()];
    }

    public function move(StoragePath $from, StoragePath $to): void
    {
        $isFolder = $this->source($from)->isFolder;
        if ($from->equals($to)) {
            return;
        }
        if ($isFolder && $to->isWithin($from)) {
            throw new InvalidPathException('A folder can\'t be moved into itself.');
        }
        $this->checkFree($to);

        foreach ($this->within($from) as $value) {
            $this->items[$to->value . substr($value, strlen($from->value))] = $this->items[$value];
            unset($this->items[$value]);
        }
    }

    public function copy(StoragePath $from, StoragePath $to): void
    {
        if ($this->source($from)->isFolder && $to->isWithin($from)) {
            throw new InvalidPathException('A folder can\'t be copied into itself.');
        }
        $this->checkFree($to);

        foreach ($this->within($from) as $value) {
            $this->items[$to->value . substr($value, strlen($from->value))] = [
                $this->items[$value][0],
                $this->now(),
                $this->items[$value][0] === null ? '' : $this->newVersion(),
            ];
        }
    }

    public function delete(StoragePath $path): void
    {
        $this->existing($path);
        $this->refuseRoot($path);
        foreach ($this->within($path) as $value) {
            unset($this->items[$value]);
        }
    }

    public function createFolder(StoragePath $folder): void
    {
        $this->checkFree($folder);
        $this->items[$folder->value] = [null, $this->now(), ''];
    }

    /** @return list<string> the path itself and everything below it */
    private function within(StoragePath $path): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys($this->items)),
            static fn (string $value): bool => StoragePath::from($value)->isWithin($path),
        ));
    }

    private function existing(StoragePath $path): StoredItem
    {
        return $this->info($path) ?? throw new NotFoundException('The file or folder does not exist.');
    }

    private function source(StoragePath $from): StoredItem
    {
        $source = $this->existing($from);
        $this->refuseRoot($from);

        return $source;
    }

    private function checkParent(StoragePath $path): void
    {
        $this->refuseRoot($path);
        if (!$this->existing($path->parent())->isFolder) {
            throw new NotFoundException('The folder does not exist.');
        }
    }

    private function checkFree(StoragePath $path): void
    {
        $this->checkParent($path);
        if ($this->isTaken($path)) {
            throw new ConflictException('Something with this name exists already.');
        }
    }

    private function refuseRoot(StoragePath $path): void
    {
        if ($path->isRoot()) {
            throw new InvalidPathException('This can\'t be done with the main folder.');
        }
    }

    private function newVersion(): string
    {
        return $this->hasVersions ? 'v' . ++$this->writes : '';
    }

    private function now(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }
}
