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

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Exception\MediaException;
use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Floe\Upload;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\WatchedDriver;
use PHPUnit\Framework\Attributes\DataProvider;

final class ResizeImagesTest extends MediaTestCase
{
    private function upload(): Upload
    {
        file_put_contents($this->base . '/upload', Images::png(80, 40));

        return new Upload('cat.png', 'image/png', $this->base . '/upload');
    }

    public static function badSizes(): iterable
    {
        yield 'no width' => [0, 30];
        yield 'no height' => [40, 0];
        yield 'neither' => [0, 0];
        yield 'a negative width' => [-1, 30];
        yield 'a negative height' => [40, -1];
    }

    #[DataProvider('badSizes')]
    public function testRefusesABoxWithoutASize(int $width, int $height): void
    {
        $this->expectException(ConfigException::class);

        new ResizeImages($width, $height);
    }

    public function testABoxOfOnePixelIsTheSmallest(): void
    {
        $changed = (new ResizeImages(1, 1))->changeUpload($this->upload(), new GdDriver());

        self::assertNotNull($changed);
        self::assertSame([1, 1], Images::size($changed->content));
    }

    public function testChangesNothingWithoutADriver(): void
    {
        self::assertNull((new ResizeImages(40, 30))->changeUpload($this->upload(), null));
    }

    public static function failures(): iterable
    {
        yield 'a picture it can\'t read' => [new ImageException('damaged')];
        yield 'too little memory' => [new FileTooLargeException('memory')];
    }

    #[DataProvider('failures')]
    public function testLeavesThePictureAsItIsWhenTheDriverFails(MediaException $failure): void
    {
        $driver = new WatchedDriver(new GdDriver(), $failure);

        self::assertNull((new ResizeImages(40, 30))->changeUpload($this->upload(), $driver));
        self::assertSame(['image/png'], $driver->edited);
    }
}
