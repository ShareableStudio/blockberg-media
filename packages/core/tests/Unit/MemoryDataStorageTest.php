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

use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Tests\Support\DataStorageCases;
use Blockberg\Media\Tests\Support\MemoryDataStorage;
use PHPUnit\Framework\TestCase;

final class MemoryDataStorageTest extends TestCase
{
    use DataStorageCases;

    private ?MemoryDataStorage $data = null;

    protected function dataStorage(): DataStorage
    {
        return $this->data ??= new MemoryDataStorage();
    }
}
