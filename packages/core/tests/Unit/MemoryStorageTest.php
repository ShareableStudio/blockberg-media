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

namespace Blockberg\Media\Tests\Unit;

use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Tests\Support\MemoryStorage;
use Blockberg\Media\Tests\Support\StorageCases;
use PHPUnit\Framework\TestCase;

/** The storage the other tests use has to behave like a real one. */
final class MemoryStorageTest extends TestCase
{
    use StorageCases;

    private ?MemoryStorage $storage = null;

    protected function storage(): Storage
    {
        return $this->storage ??= new MemoryStorage();
    }
}
