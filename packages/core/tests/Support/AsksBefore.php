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

use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\BeforeDelete;
use Blockberg\Media\Floe\BeforeEdit;
use Blockberg\Media\Floe\BeforeMove;
use Blockberg\Media\Floe\BeforeRename;
use Blockberg\Media\Floe\BeforeUpload;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/** A floe that is asked before everything, remembers what it was told, and answers what the test wants. */
final class AsksBefore implements BeforeDelete, BeforeEdit, BeforeMove, BeforeRename, BeforeUpload
{
    /** @var list<array<array-key, mixed>> the name of the hook, then the paths and values it was given */
    public array $asked = [];

    /** @var list<StoredItem> every item it was given */
    public array $items = [];

    /** @var \Closure(string): ?Answer */
    private readonly \Closure $answer;

    /**
     * @param Answer|(\Closure(string): ?Answer)|null $answer the same for every hook, or a function of its name
     */
    public function __construct(Answer|\Closure|null $answer = null)
    {
        $this->answer = $answer instanceof \Closure ? $answer : static fn (): ?Answer => $answer;
    }

    public function beforeDelete(array $items): ?Answer
    {
        return $this->remember($items, 'delete', self::paths($items));
    }

    public function beforeEdit(StoredItem $image): ?Answer
    {
        return $this->remember([$image], 'edit', $image->path->value);
    }

    public function beforeMove(array $items, StoragePath $folder): ?Answer
    {
        return $this->remember($items, 'move', self::paths($items), $folder->value);
    }

    public function beforeRename(StoredItem $item, StoragePath $to): ?Answer
    {
        return $this->remember([$item], 'rename', $item->path->value, $to->value);
    }

    public function beforeUpload(StoragePath $file, string $mime, int $size): ?Answer
    {
        return $this->remember([], 'upload', $file->value, $mime, $size);
    }

    /** @param list<StoredItem> $items */
    private function remember(array $items, string $hook, mixed ...$values): ?Answer
    {
        $this->asked[] = [$hook, ...$values];
        array_push($this->items, ...$items);

        return ($this->answer)($hook);
    }

    /**
     * @param list<StoredItem> $items
     *
     * @return list<string>
     */
    private static function paths(array $items): array
    {
        return array_map(static fn (StoredItem $item): string => $item->path->value, $items);
    }
}
