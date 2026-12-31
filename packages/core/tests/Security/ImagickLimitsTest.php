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

namespace Blockberg\Media\Tests\Security;

use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Image\ImagickDriver;
use Blockberg\Media\Tests\Support\Images;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * ImageMagick does not count against PHP's memory_limit: the driver has to give it a limit that fits the size the
 * file states. The pictures here are sized to be harmless on a machine where that limit was removed.
 */
final class ImagickLimitsTest extends TestCase
{
    private const RESOURCES = [
        'memory' => \Imagick::RESOURCETYPE_MEMORY,
        'map' => \Imagick::RESOURCETYPE_MAP,
        'area' => \Imagick::RESOURCETYPE_AREA,
        'disk' => \Imagick::RESOURCETYPE_DISK,
    ];

    private ImagickDriver $driver;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        if (!ImagickDriver::isAvailable()) {
            self::markTestSkipped('The imagick extension is not installed.');
        }
        $this->driver = new ImagickDriver();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    /**
     * As ImageMagick says them, not cast to int: "no limit" is a float beyond the integers.
     *
     * @return array<string, int|float>
     */
    private static function limits(): array
    {
        return array_map(static fn (int $resource): int|float => \Imagick::getResourceLimit($resource), self::RESOURCES);
    }

    private function file(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bbm-img');
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return $path;
    }

    private function target(): string
    {
        return $this->file('');
    }

    /** A GIF of 10 x 10 by its header, whose one frame is $width x $height. */
    private static function gifWithLargerFrame(int $width, int $height): string
    {
        return 'GIF89a' . pack('vv', 10, 10) . "\xF1\0\0" . str_repeat("\0\0\0\xFF\xFF\xFF", 2)
            . "\x2C" . pack('vvvv', 0, 0, $width, $height) . "\0" . self::lzw($width * $height) . ';';
    }

    /** Runs of growing length, so a small stream fills a large picture. */
    private static function lzw(int $pixels): string
    {
        $clear = 4;
        $end = 5;
        $accumulator = 0;
        $bits = 0;
        $out = '';
        $put = static function (int $code, int $width) use (&$accumulator, &$bits, &$out): void {
            $accumulator |= $code << $bits;
            $bits += $width;
            while ($bits >= 8) {
                $out .= chr($accumulator & 255);
                $accumulator >>= 8;
                $bits -= 8;
            }
        };
        $left = $pixels;
        $width = 3;
        while ($left > 0) {
            $width = 3;
            $put($clear, $width);
            $put(0, $width);
            $left--;
            $next = 6;
            $length = 2;
            while ($left > 0 && $next < 4095) {
                $put($next, $width);
                $left -= $length;
                $length++;
                $next++;
                if ($next === (1 << $width) && $width < 12) {
                    $width++;
                }
            }
        }
        $put($end, $width);
        if ($bits > 0) {
            $out .= chr($accumulator & 255);
        }
        $blocks = '';
        foreach (str_split($out, 255) as $chunk) {
            $blocks .= chr(strlen($chunk)) . $chunk;
        }

        return "\x02" . $blocks . "\0";
    }

    private function animatedWebp(int $frames, int $size): string
    {
        $animation = new \Imagick();
        for ($index = 0; $index < $frames; $index++) {
            $frame = new \Imagick();
            $frame->newImage($size, $size, $index % 2 === 0 ? 'blue' : 'red', 'webp');
            $frame->setImageDelay(10);
            $animation->addImage($frame);
        }
        $animation->setImageFormat('webp');
        $bytes = $animation->getImagesBlob();
        $animation->clear();

        return $bytes;
    }

    private function skipUnlessSupported(string ...$mimes): void
    {
        foreach ($mimes as $mime) {
            if (!$this->driver->supports($mime)) {
                self::markTestSkipped("ImageMagick here cannot handle $mime.");
            }
        }
    }

    public function testRefusesAGifWhoseFrameIsLargerThanItsHeader(): void
    {
        $this->skipUnlessSupported('image/gif', 'image/webp');
        $source = $this->file(self::gifWithLargerFrame(5000, 5000));
        self::assertSame([10, 10], array_slice((array) getimagesize($source), 0, 2), 'The header of the fixture does not say 10 x 10.');
        $target = $this->target();

        try {
            $this->driver->edit($source, 'image/gif', $target, 'image/webp', new ImageEdit(maxWidth: 320, maxHeight: 320));
            self::fail('A frame of 16 million pixels was decoded for a header of 100.');
        } catch (ImageException $error) {
            self::assertInstanceOf(\ImagickException::class, $error->getPrevious());
        }

        self::assertSame(0, filesize($target), 'A result was written.');
    }

    /**
     * ImageMagick 7 decodes every picture of a moving WebP even when the driver asks for the first, so a long one fills
     * its memory. Version 6 decodes only the one asked for: its peak memory stays flat (measured: about 130 MB for 700
     * frames of 128 x 128, 192 x 192 and 256 x 256 alike), so there is nothing to refuse.
     */
    private function readsEveryPictureOfAMovingWebp(): bool
    {
        return \Imagick::getVersion()['versionNumber'] >= 0x700;
    }

    public function testRefusesAMovingWebpWithManyFrames(): void
    {
        $this->skipUnlessSupported('image/webp');
        $readsAll = $this->readsEveryPictureOfAMovingWebp();
        // 700 frames of 192 x 192: 206 MB at 8 bytes a pixel, 413 MB at 16, against a limit of about 65 MB.
        $source = $this->file($this->animatedWebp(700, 192));
        self::assertSame([192, 192], array_slice((array) getimagesize($source), 0, 2), 'The fixture is not a moving WebP of 192 x 192.');
        $target = $this->target();
        $edit = new ImageEdit(maxWidth: 64, maxHeight: 64);

        if ($readsAll) {
            $this->expectException(ImageException::class);
            $this->driver->edit($source, 'image/webp', $target, 'image/webp', $edit);

            return;
        }

        // Nothing to refuse: only the first picture is read, so the memory used does not grow with the frames.
        $this->driver->edit($source, 'image/webp', $target, 'image/webp', $edit);
        self::assertSame([64, 64], array_slice((array) getimagesize($target), 0, 2));
    }

    #[RunInSeparateProcess]
    public function testLimitsAreBackWhereTheyWereAfterAFailure(): void
    {
        $this->skipUnlessSupported('image/gif', 'image/webp');
        $before = self::limits();
        $source = $this->file(self::gifWithLargerFrame(5000, 5000));

        try {
            $this->driver->edit($source, 'image/gif', $this->target(), 'image/webp', new ImageEdit(maxWidth: 320));
            self::fail('The picture was not refused.');
        } catch (ImageException) {
            self::assertSame($before, self::limits());
        }
    }

    #[RunInSeparateProcess]
    public function testLimitsAreBackWhereTheyWereAfterAnEdit(): void
    {
        $this->skipUnlessSupported('image/png');
        $before = self::limits();
        $source = $this->file(Images::png(40, 20));

        $this->driver->edit($source, 'image/png', $this->target(), 'image/png', new ImageEdit(rotate: 90));

        self::assertSame($before, self::limits());
    }

    #[RunInSeparateProcess]
    public function testLimitsAreBackWhereTheyWereWhenTheFileIsNotAPicture(): void
    {
        $this->skipUnlessSupported('image/png');
        $before = self::limits();

        try {
            $this->driver->edit($this->file('not a picture'), 'image/png', $this->target(), 'image/png', new ImageEdit(rotate: 90));
            self::fail('A file that is no picture was accepted.');
        } catch (ImageException) {
            self::assertSame($before, self::limits());
        }
    }

    public function testStillMakesAThumbnailOfAGenuinePicture(): void
    {
        $this->skipUnlessSupported('image/png');
        $source = $this->file(Images::quarters(400, 200));
        $target = $this->target();

        $this->driver->edit($source, 'image/png', $target, 'image/png', new ImageEdit(maxWidth: 100, maxHeight: 100));

        $bytes = (string) file_get_contents($target);
        self::assertSame([100, 50], array_slice((array) getimagesizefromstring($bytes), 0, 2));
        self::assertSame('R', Images::colorAt($bytes, 10, 10));
        self::assertSame('Y', Images::colorAt($bytes, 90, 40));
    }

    public function testStillTurnsAGenuinePicture(): void
    {
        $this->skipUnlessSupported('image/png');
        $source = $this->file(Images::quarters(40, 20));
        $target = $this->target();

        $this->driver->edit($source, 'image/png', $target, 'image/png', new ImageEdit(rotate: 90));

        $bytes = (string) file_get_contents($target);
        self::assertSame([20, 40], array_slice((array) getimagesizefromstring($bytes), 0, 2));
        // Clockwise: the red top left goes to the top right, the blue bottom left to the top left.
        self::assertSame('B', Images::colorAt($bytes, 2, 2));
        self::assertSame('R', Images::colorAt($bytes, 17, 2));
        self::assertSame('Y', Images::colorAt($bytes, 2, 37));
    }

    public function testStillReadsAMovingWebpWithAFewFramesWhenAskedForTheFirst(): void
    {
        $this->skipUnlessSupported('image/webp');
        $source = $this->file($this->animatedWebp(3, 32));
        $target = $this->target();

        $this->driver->edit($source, 'image/webp', $target, 'image/webp', new ImageEdit(maxWidth: 16, maxHeight: 16));

        self::assertSame([16, 16], array_slice((array) getimagesize($target), 0, 2));
    }
}
