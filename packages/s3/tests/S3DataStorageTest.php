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

namespace Blockberg\Media\S3\Tests;

use Blockberg\Media\S3\S3DataStorage;
use Blockberg\Media\S3\Tests\Support\S3TestCase;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Tests\Support\DataStorageCases;

final class S3DataStorageTest extends S3TestCase
{
    use DataStorageCases;

    private string $name;

    private S3DataStorage $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = $this->newBucket();
        $this->data = new S3DataStorage($this->bucket($this->name));
    }

    protected function dataStorage(): DataStorage
    {
        return $this->data;
    }

    /** Most files have no texts, and asking for each of them would be slow. */
    public function testAsksOnlyForTheDataThatIsThere(): void
    {
        $this->writeData('album/7.jpg', 'seven');
        $this->http->requests = [];

        $found = $this->readManyData(array_map(static fn (int $number): string => 'album/' . $number . '.jpg', range(1, 40)));

        self::assertSame(['album/7.jpg' => 'seven'], $found);
        self::assertCount(2, $this->http->requests, 'One list, and one object.');
    }

    public function testReadsTheDataOfManyFilesThatAllHaveSome(): void
    {
        $paths = array_map(static fn (int $number): string => sprintf('album/%02d.jpg', $number), range(1, 60));
        foreach ($paths as $path) {
            $this->writeData($path, 'of ' . $path);
        }

        self::assertSame(array_combine($paths, array_map(static fn (string $path): string => 'of ' . $path, $paths)), $this->readManyData($paths));
    }
}
