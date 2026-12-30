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

use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Image\Thumbnails;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;
use Blockberg\Media\Storage\TemporaryFile;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;

final class ThumbnailsTest extends MediaTestCase
{
    private function thumbnails(?ImageDriver $driver): Thumbnails
    {
        return new Thumbnails(new PrivateFiles($this->base . '/data'), $driver);
    }

    private function item(string $path = 'cat.png', int $size = 100, int $modified = 1_700_000_000): StoredItem
    {
        return new StoredItem(StoragePath::from($path), false, $size, $modified);
    }

    /** A driver that supports only the types it is given, and writes nothing. */
    private static function limited(string ...$types): ImageDriver
    {
        return new class ($types) implements ImageDriver {
            public function __construct(private readonly array $types)
            {
            }

            public function supports(string $mime): bool
            {
                return in_array($mime, $this->types, true);
            }

            public function edit(string $source, string $sourceMime, string $target, string $targetMime, ImageEdit $edit): void
            {
                throw new ImageException('Not used.');
            }
        };
    }

    public function testUsesWebpWhenTheDriverCanWriteIt(): void
    {
        $thumbnails = $this->thumbnails(new GdDriver());

        foreach (['image/jpeg', 'image/png', 'image/gif', 'image/webp'] as $mime) {
            self::assertSame('image/webp', $thumbnails->mimeFor($mime), $mime);
        }
    }

    public static function withoutWebp(): iterable
    {
        yield 'jpeg stays jpeg' => ['image/jpeg', 'image/jpeg'];
        yield 'png stays png' => ['image/png', 'image/png'];
        yield 'gif becomes png' => ['image/gif', 'image/png'];
        yield 'webp becomes jpeg' => ['image/webp', 'image/jpeg'];
        yield 'avif becomes jpeg' => ['image/avif', 'image/jpeg'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('withoutWebp')]
    public function testFallsBackToPngOrJpegWhenTheDriverCannotWriteWebp(string $mime, string $expected): void
    {
        self::assertSame($expected, $this->thumbnails(self::limited('image/jpeg', 'image/png'))->mimeFor($mime));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('withoutWebp')]
    public function testFallsBackToPngOrJpegWithoutAnyDriver(string $mime, string $expected): void
    {
        self::assertSame($expected, $this->thumbnails(null)->mimeFor($mime));
    }

    public function testFindsNothingBeforeOneIsMade(): void
    {
        self::assertNull($this->thumbnails(new GdDriver())->find($this->item(), 160));
    }

    public function testMakesAThumbnailNoBiggerThanTheSizeAndKeepsItForNextTime(): void
    {
        $thumbnails = $this->thumbnails(new GdDriver());
        $item = $this->item();

        $made = $thumbnails->make($item, 160, TemporaryFile::fromString(Images::png(400, 200)), 'image/png');

        self::assertSame([160, 80], Images::size($made));
        self::assertSame('image/webp', getimagesizefromstring($made)['mime']);
        self::assertSame($made, $thumbnails->find($item, 160));
    }

    public function testNeverEnlargesASmallPicture(): void
    {
        $made = $this->thumbnails(new GdDriver())->make($this->item(), 640, TemporaryFile::fromString(Images::png(50, 30)), 'image/png');

        self::assertSame([50, 30], Images::size($made));
    }

    public function testMakesTheThumbnailOfATallPictureFitTheSize(): void
    {
        $made = $this->thumbnails(new GdDriver())->make($this->item(), 320, TemporaryFile::fromString(Images::png(100, 1000)), 'image/png');

        self::assertSame([32, 320], Images::size($made));
    }

    public function testKeepsEachSizeApart(): void
    {
        $thumbnails = $this->thumbnails(new GdDriver());
        $item = $this->item();
        $picture = TemporaryFile::fromString(Images::png(800, 800));

        $thumbnails->make($item, 160, $picture, 'image/png');

        self::assertNull($thumbnails->find($item, 320));
        self::assertNotNull($thumbnails->find($item, 160));
    }

    public function testAChangedFileGetsANewThumbnail(): void
    {
        $thumbnails = $this->thumbnails(new GdDriver());
        $thumbnails->make($this->item(modified: 100), 160, TemporaryFile::fromString(Images::png(400, 400)), 'image/png');

        self::assertNull($thumbnails->find($this->item(modified: 101), 160));
        self::assertNull($thumbnails->find($this->item(size: 101, modified: 100), 160));
        self::assertNotNull($thumbnails->find($this->item(modified: 100), 160));
    }

    public function testForgetRemovesTheThumbnailsOfAFile(): void
    {
        $thumbnails = $this->thumbnails(new GdDriver());
        $item = $this->item();
        $other = $this->item('dog.png');
        foreach ([$item, $other] as $each) {
            foreach ([160, 320] as $size) {
                $thumbnails->make($each, $size, TemporaryFile::fromString(Images::png(400, 400)), 'image/png');
            }
        }

        $thumbnails->forget($item->path);

        self::assertNull($thumbnails->find($item, 160));
        self::assertNull($thumbnails->find($item, 320));
        self::assertNotNull($thumbnails->find($other, 160));
    }

    public function testForgetRemovesTheThumbnailsInsideAFolder(): void
    {
        $thumbnails = $this->thumbnails(new GdDriver());
        $inside = $this->item('album/cat.png');
        $thumbnails->make($inside, 160, TemporaryFile::fromString(Images::png(400, 400)), 'image/png');

        $thumbnails->forget(StoragePath::from('album'));

        self::assertNull($thumbnails->find($inside, 160));
    }

    public function testForgetOfSomethingWithoutThumbnailsDoesNothing(): void
    {
        $this->thumbnails(new GdDriver())->forget(StoragePath::from('never.png'));

        $this->addToAssertionCount(1);
    }

    public function testTheThumbnailsStayInTheDataFolder(): void
    {
        $this->thumbnails(new GdDriver())->make($this->item(), 160, TemporaryFile::fromString(Images::png(400, 400)), 'image/png');

        self::assertDirectoryExists($this->base . '/data/thumbnails/cat.png');
        self::assertSame([], glob($this->root . '/*'));
    }
}
