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

use Blockberg\Media\Floe\StoresData;
use Blockberg\Media\Floe\StoresFiles;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\Storage;

/** One floe for both places, as a floe for a cloud storage would be. */
final class FilesAndDataFloe implements StoresFiles, StoresData
{
    public int $asked = 0;

    public function __construct(
        public readonly MemoryStorage $files = new MemoryStorage(),
        public readonly MemoryDataStorage $data = new MemoryDataStorage(),
    ) {
    }

    public function storage(): Storage
    {
        ++$this->asked;

        return $this->files;
    }

    public function dataStorage(): ?DataStorage
    {
        ++$this->asked;

        return $this->data;
    }
}
