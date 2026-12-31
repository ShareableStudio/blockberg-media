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

use Blockberg\Media\S3\Bucket;
use Blockberg\Media\S3\S3DataStorage;
use Blockberg\Media\S3\S3Storage;
use Blockberg\Media\S3\Tests\Support\FakeS3;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Tests\Support\DataStorageCases;
use Blockberg\Media\Tests\Support\StorageCases;
use PHPUnit\Framework\TestCase;

/** The fake network the tests of failures use has to behave like a real bucket when nothing fails. */
final class FakeS3Test extends TestCase
{
    use StorageCases;
    use DataStorageCases;

    private FakeS3 $fake;

    protected function setUp(): void
    {
        $this->fake = new FakeS3();
    }

    protected function storage(): Storage
    {
        return new S3Storage(new Bucket($this->fake->client(), 'media'));
    }

    protected function dataStorage(): DataStorage
    {
        return new S3DataStorage(new Bucket($this->fake->client(), 'data'));
    }
}
