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

use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\StoragePath;

/** The smallest complete DataStorage: everything is in memory. It passes {@see DataStorageCases}. */
final class MemoryDataStorage implements DataStorage
{
    /** @var list<string> what was read, one for each call, as `area:path:name` or `area:path|path:name` */
    public array $reads = [];

    /** @var list<string> what was written, as `area:path:name` */
    public array $writes = [];

    /** An area that can't be written, as on a full disk. */
    public ?string $brokenArea = null;

    /** @var array<string, array<array-key, array<array-key, string>>> content by area, path and name */
    private array $data = [];

    public function read(string $area, StoragePath $path, string $name): ?string
    {
        $this->reads[] = $area . ':' . $path->value . ':' . $name;

        return $this->data[$area][$path->value][$name] ?? null;
    }

    public function readMany(string $area, array $paths, string $name): array
    {
        $this->reads[] = $area . ':' . implode('|', $paths) . ':' . $name;

        $contents = [];
        foreach ($paths as $path) {
            if (isset($this->data[$area][$path->value][$name])) {
                $contents[$path->value] = $this->data[$area][$path->value][$name];
            }
        }

        return $contents;
    }

    public function write(string $area, StoragePath $path, string $name, string $content): void
    {
        if ($area === $this->brokenArea) {
            throw new StorageException('The data can\'t be written.');
        }
        $this->writes[] = $area . ':' . $path->value . ':' . $name;
        $this->data[$area][$path->value][$name] = $content;
    }

    public function delete(string $area, StoragePath $path): void
    {
        foreach (array_keys($this->within($area, $path)) as $value) {
            unset($this->data[$area][$value]);
        }
    }

    public function move(string $area, StoragePath $from, StoragePath $to): void
    {
        $moved = $this->within($area, $from);
        if ($moved === []) {
            return;
        }

        $this->delete($area, $from);
        $this->delete($area, $to);
        $this->put($area, $moved, $from, $to);
    }

    public function copy(string $area, StoragePath $from, StoragePath $to): void
    {
        $this->put($area, $this->within($area, $from), $from, $to);
    }

    /** @return list<string> the paths that have data in this area, sorted */
    public function paths(string $area): array
    {
        $paths = array_map(strval(...), array_keys(array_filter($this->data[$area] ?? [])));
        sort($paths);

        return $paths;
    }

    /** @return array<array-key, array<array-key, string>> what belongs to the path and everything below it */
    private function within(string $area, StoragePath $path): array
    {
        return array_filter(
            $this->data[$area] ?? [],
            static fn (int|string $value): bool => StoragePath::from((string) $value)->isWithin($path),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /** @param array<array-key, array<array-key, string>> $entries */
    private function put(string $area, array $entries, StoragePath $from, StoragePath $to): void
    {
        foreach ($entries as $value => $contents) {
            $target = $to->value . substr((string) $value, strlen($from->value));
            $this->data[$area][$target] = array_replace($this->data[$area][$target] ?? [], $contents);
        }
    }
}
