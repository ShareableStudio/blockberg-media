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

use Blockberg\Media\S3\S3Files;
use Blockberg\Media\S3\Tests\Support\FakeS3;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The sizes of pictures are only a help: a data bucket that refuses them is no reason to show no files. */
final class BrokenDataTest extends MediaTestCase
{
    public function testListsPicturesWhenTheirSizesCannotBeWritten(): void
    {
        $fake = new FakeS3();
        foreach (['cat.png', 'dog.png'] as $name) {
            $fake->put('media/' . $name, Images::png(8, 4));
        }
        $refused = 0;
        $fake->before('put', static function (string $place) use (&$refused): ?MockResponse {
            if (!str_starts_with($place, 'data/sizes/')) {
                return null;
            }
            ++$refused;

            return FakeS3::error(429, 'SlowDown');
        });
        $this->useLibrary(['folder' => '', 'floes' => [new S3Files($fake->client(), 'media', 'data')]]);

        $files = $this->decode($this->send(Requests::get('items', ['folder' => ''])))['files'];

        self::assertSame(1, $refused);
        self::assertSame([[8, 8], [4, 4]], [array_column($files, 'width'), array_column($files, 'height')]);
    }
}
