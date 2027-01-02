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

use Blockberg\Media\Exception\FileTooLargeException;
use Blockberg\Media\Image\Box;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\GdMemory;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** What an edit with GD needs in memory. A wrong number is a fatal error, or a picture refused for nothing. */
final class GdMemoryTest extends MediaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!GdDriver::isAvailable()) {
            self::markTestSkipped('The gd extension is not installed.');
        }
    }

    public static function edits(): iterable
    {
        $edits = [
            'unchanged' => new ImageEdit(),
            'turned by 90' => new ImageEdit(rotate: 90),
            'flipped' => new ImageEdit(flipHorizontal: true, flipVertical: true),
            'cropped' => new ImageEdit(crop: new Box(50, 20, 500, 400)),
            'made smaller' => new ImageEdit(maxWidth: 300),
            'turned, cropped and made smaller' => new ImageEdit(rotate: 90, crop: new Box(20, 50, 400, 500), maxWidth: 300),
        ];
        foreach (['jpeg', 'png', 'webp', 'gif'] as $format) {
            foreach ($edits as $name => $edit) {
                yield $format . ' ' . $name => [$format, $edit];
            }
        }
    }

    #[DataProvider('edits')]
    public function testAnEditNeedsNoMoreThanExpected(string $format, ImageEdit $edit): void
    {
        $this->assertNeedsNoMoreThanExpected($format, 'image/' . $format, $edit);
    }

    public static function thumbnailTypes(): iterable
    {
        yield 'jpeg as webp' => ['jpeg', 'image/webp'];
        yield 'png as webp' => ['png', 'image/webp'];
        yield 'gif as webp' => ['gif', 'image/webp'];
        yield 'png as jpeg' => ['png', 'image/jpeg'];
    }

    #[DataProvider('thumbnailTypes')]
    public function testAnEditThatChangesTheTypeNeedsNoMoreThanExpected(string $format, string $target): void
    {
        $this->assertNeedsNoMoreThanExpected($format, $target, new ImageEdit());
        $this->assertNeedsNoMoreThanExpected($format, $target, new ImageEdit(maxWidth: 320));
    }

    public function testAPhotoOnItsSideNeedsNoMoreThanExpected(): void
    {
        $this->assertNeedsNoMoreThanExpected('jpeg', 'image/jpeg', new ImageEdit(maxWidth: 500), 6);
        $this->assertNeedsNoMoreThanExpected('jpeg', 'image/jpeg', new ImageEdit(rotate: 90), 6);
    }

    private function assertNeedsNoMoreThanExpected(string $format, string $target, ImageEdit $edit, int $orientation = 1): void
    {
        if (GD_BUNDLED !== 1) {
            self::markTestSkipped('This GD uses the libgd of the system, whose memory PHP does not count, so there is nothing to measure.');
        }

        $this->seed($format, 1030, 700, $orientation);
        $driver = new GdDriver();
        $source = 'image/' . $format;
        $expected = GdMemory::needed(1030, 700, $orientation, $source, $target, $edit);
        // Loads the classes, which are not what is measured.
        $driver->edit($this->base . '/in', $source, $this->base . '/out', $target, $edit);

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $driver->edit($this->base . '/in', $source, $this->base . '/out', $target, $edit);
        $used = memory_get_peak_usage() - $before;

        self::assertGreaterThan(1030 * 700 * 4, $used, 'GD takes its memory elsewhere, so nothing was measured.');
        self::assertLessThanOrEqual($expected, $used);
    }

    public function testAThumbnailOfAPhotoNeedsLittleMoreThanThePhoto(): void
    {
        // 24 million pixels, 4 bytes for each.
        $needed = GdMemory::needed(6000, 4000, 1, 'image/jpeg', 'image/webp', new ImageEdit(maxWidth: 640, maxHeight: 640));

        self::assertGreaterThan(6000 * 4000 * 4, $needed);
        self::assertLessThan(6000 * 4000 * 5, $needed);
    }

    public static function editsAtTheLimit(): iterable
    {
        yield 'a thumbnail of a jpeg' => ['jpeg', 'image/webp', new ImageEdit(maxWidth: 320, maxHeight: 320)];
        yield 'a jpeg made smaller' => ['jpeg', 'image/jpeg', new ImageEdit(maxWidth: 320)];
        yield 'a jpeg turned' => ['jpeg', 'image/jpeg', new ImageEdit(rotate: 90)];
        yield 'a png turned' => ['png', 'image/png', new ImageEdit(rotate: 90)];
        yield 'a webp turned' => ['webp', 'image/webp', new ImageEdit(rotate: 90)];
        yield 'a clear gif turned' => ['gif', 'image/gif', new ImageEdit(rotate: 90)];
    }

    /** In a process of its own: without the check it ends in a fatal error, which would end the whole run. */
    #[RunInSeparateProcess]
    #[DataProvider('editsAtTheLimit')]
    public function testRefusesAnEditThatDoesNotFitTheMemory(string $format, string $target, ImageEdit $edit): void
    {
        $this->seed($format, 2048, 1500);
        $this->limitMemory(intdiv(GdMemory::needed(2048, 1500, 1, 'image/' . $format, $target, $edit), 2));

        try {
            (new GdDriver())->edit($this->base . '/in', 'image/' . $format, $this->base . '/out', $target, $edit);
            self::fail('The edit was started.');
        } catch (FileTooLargeException) {
            self::assertFileDoesNotExist($this->base . '/out');
        }
    }

    #[RunInSeparateProcess]
    #[DataProvider('editsAtTheLimit')]
    public function testAnEditThatJustFitsTheMemoryWorks(string $format, string $target, ImageEdit $edit): void
    {
        $this->seed($format, 2048, 1500);
        // PHP takes memory in pieces of 2 MB: one for the classes that are not loaded yet.
        $this->limitMemory(GdMemory::needed(2048, 1500, 1, 'image/' . $format, $target, $edit) + 2 * 1024 * 1024);

        (new GdDriver())->edit($this->base . '/in', 'image/' . $format, $this->base . '/out', $target, $edit);

        self::assertSame($target, getimagesize($this->base . '/out')['mime'] ?? null);
    }

    private function seed(string $format, int $width, int $height, int $orientation = 1): void
    {
        $picture = $format === 'gif' ? Images::halfTransparentGif($width, $height) : Images::quarters($width, $height, $format);
        file_put_contents($this->base . '/in', $orientation === 1 ? $picture : Jpeg::withSegments($picture, Jpeg::exif($orientation)));
    }

    /** So many bytes on top of what the process has now. */
    private function limitMemory(int $bytes): void
    {
        gc_mem_caches();
        self::assertNotFalse(ini_set('memory_limit', (string) (memory_get_usage(true) + $bytes)));
    }
}
