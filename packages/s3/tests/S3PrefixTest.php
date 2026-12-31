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
use Blockberg\Media\S3\S3Storage;
use Blockberg\Media\S3\Tests\Support\S3TestCase;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Tests\Support\DataStorageCases;
use Blockberg\Media\Tests\Support\StorageCases;

/** The same cases in a part of a bucket. What is beside that part has to be there, untouched, after each of them. */
final class S3PrefixTest extends S3TestCase
{
    use StorageCases;
    use DataStorageCases;

    /** With characters that the bucket writes in another way in a list. */
    private const PREFIX = 'my site+1/media/';
    private const NEIGHBOURS = ['a.txt', 'my site+1/media-2/a.txt', 'my site+1/media.txt'];

    /** @var list<string> */
    private array $names;

    private S3Storage $storage;

    private S3DataStorage $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->names = [$this->newBucket(), $this->newBucket()];
        foreach ($this->names as $name) {
            foreach (self::NEIGHBOURS as $key) {
                $this->putObject($name, $key, 'neighbour');
            }
        }
        $this->storage = new S3Storage($this->bucket($this->names[0], self::PREFIX));
        $this->data = new S3DataStorage($this->bucket($this->names[1], self::PREFIX));
    }

    protected function assertPostConditions(): void
    {
        foreach ($this->names as $name) {
            $outside = array_filter($this->objectKeys($name), static fn (string $key): bool => !str_starts_with($key, self::PREFIX));
            self::assertSame(self::NEIGHBOURS, array_values($outside));
        }
    }

    protected function storage(): Storage
    {
        return $this->storage;
    }

    protected function dataStorage(): DataStorage
    {
        return $this->data;
    }

    public function testTheKeysBeginWithThePrefix(): void
    {
        $this->seedFile('docs/a.txt', 'x');
        $this->writeData('docs/a.txt', 'x');

        self::assertContains(self::PREFIX . 'docs/a.txt', $this->objectKeys($this->names[0]));
        self::assertContains(self::PREFIX . 'texts/docs/a.txt/.data.json', $this->objectKeys($this->names[1]));
    }
}
