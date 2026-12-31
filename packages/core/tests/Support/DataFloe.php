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
use Blockberg\Media\Storage\DataStorage;

/** Stores the data of the library only, or leaves it in `dataFolder` when it is given null. */
final class DataFloe implements StoresData
{
    public int $asked = 0;

    public function __construct(private readonly ?DataStorage $data = new MemoryDataStorage())
    {
    }

    public function dataStorage(): ?DataStorage
    {
        ++$this->asked;

        return $this->data;
    }
}
