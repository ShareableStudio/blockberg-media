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

use Blockberg\Media\Floe\StoresFiles;
use Blockberg\Media\Storage\Storage;

/** Stores the files only, and counts how often it was asked for the storage. */
final class FilesFloe implements StoresFiles
{
    public int $asked = 0;

    public function __construct(private readonly Storage $storage = new MemoryStorage())
    {
    }

    public function storage(): Storage
    {
        ++$this->asked;

        return $this->storage;
    }
}
