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
use PHPUnit\Framework\Attributes\DataProvider;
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
     * A moving WebP built part by part, so that a test can name the number of frames, and cut or damage the parts: a
     * canvas of 1 x 1, and as many frames as asked, each the same tiny picture.
     *
     * @param string $beforeFrames parts to put between the header of the animation and the frames
     */
    private static function movingWebp(int $frames, string $beforeFrames = ''): string
    {
        $part = static fn (string $name, string $payload): string => $name . pack('V', strlen($payload)) . $payload . (strlen($payload) % 2 === 1 ? "\0" : '');
        // The picture of a frame: the part of a still 1 x 1 WebP that holds the pixels.
        $picture = substr(Images::webp(1, 1), 12);
        $frame = $part('ANMF', "\0\0\0" . "\0\0\0" . "\0\0\0" . "\0\0\0" . "\x0A\0\0" . "\0" . $picture);
        $parts = $part('VP8X', "\x02\0\0\0" . "\0\0\0" . "\0\0\0")
            . $part('ANIM', "\xFF\xFF\xFF\xFF" . "\0\0")
            . $beforeFrames
            . str_repeat($frame, $frames);

        return 'RIFF' . pack('V', 4 + strlen($parts)) . 'WEBP' . $parts;
    }

    /**
     * What the driver lets a moving WebP of a 1 x 1 canvas have: (1 x 1 x 16 x 3 + 64 MB) / (16 bytes + 64 KB).
     * The number follows from the formula in ImagickDriver; if that changes, so does this.
     */
    private const MOST_FRAMES = 1023;

    public static function movingWebpsWithTooManyFrames(): iterable
    {
        yield 'one frame over the most' => [self::MOST_FRAMES + 1, ''];
        yield 'twenty thousand tiny frames' => [20_000, ''];
        yield 'a part of odd length before the frames' => [self::MOST_FRAMES + 1, "JUNK\x03\0\0\0abc\0"];
    }

    #[DataProvider('movingWebpsWithTooManyFrames')]
    public function testRefusesAMovingWebpWithTooManyFramesAndWritesNothing(int $frames, string $before): void
    {
        $this->skipUnlessSupported('image/webp');
        $source = $this->file(self::movingWebp($frames, $before));
        self::assertSame([1, 1], array_slice((array) getimagesize($source), 0, 2), 'The fixture is not a moving WebP of 1 x 1.');
        $target = $this->target();

        $start = hrtime(true);
        try {
            $this->driver->edit($source, 'image/webp', $target, 'image/webp', new ImageEdit(rotate: 90));
            self::fail('A moving picture with ' . $frames . ' pictures was read.');
        } catch (ImageException) {
            self::assertLessThan(2.0, (hrtime(true) - $start) / 1e9, 'The refusal was not quick.');
        }

        self::assertSame(0, filesize($target), 'A result was written.');
    }

    public static function movingWebpsWithFewEnoughFrames(): iterable
    {
        yield 'three frames' => [3, ''];
        yield 'one frame under the most' => [self::MOST_FRAMES - 1, ''];
        yield 'the most' => [self::MOST_FRAMES, ''];
        yield 'a part of odd length before the frames' => [3, "JUNK\x03\0\0\0abc\0"];
    }

    #[DataProvider('movingWebpsWithFewEnoughFrames')]
    public function testStillGivesAPictureOfAMovingWebpWithFewEnoughFrames(int $frames, string $before): void
    {
        $this->skipUnlessSupported('image/webp');
        $source = $this->file(self::movingWebp($frames, $before));
        $target = $this->target();

        $this->driver->edit($source, 'image/webp', $target, 'image/webp', new ImageEdit(rotate: 90));

        self::assertSame([1, 1], array_slice((array) getimagesize($target), 0, 2));
    }

    public static function damagedMovingWebps(): iterable
    {
        $whole = self::movingWebp(5);
        yield 'cut in the middle of a part' => [substr($whole, 0, 100)];
        yield 'cut in the middle of the header of a part' => [substr($whole, 0, 12 + 18 + 14 + 4)];
        yield 'cut after the header of the animation' => [substr($whole, 0, 12 + 18 + 14)];
        yield 'a part whose size says 4 GB' => [substr($whole, 0, 12 + 18 + 14) . 'ANMF' . "\xFF\xFF\xFF\xFF" . substr($whole, 12 + 18 + 14 + 8)];
        yield 'a part whose size says 4 GB, many frames behind it' => [substr($whole, 0, 12 + 18 + 14) . 'JUNK' . "\xFF\xFF\xFF\xFF" . substr(self::movingWebp(3000), 12 + 18 + 14)];
        yield 'a part whose size says zero' => [substr($whole, 0, 12 + 18 + 14) . 'ANMF' . "\0\0\0\0" . substr($whole, 12 + 18 + 14 + 8)];
    }

    #[DataProvider('damagedMovingWebps')]
    public function testADamagedMovingWebpIsRefusedQuicklyWithoutCrashing(string $bytes): void
    {
        $this->skipUnlessSupported('image/webp');
        $source = $this->file($bytes);
        $target = $this->target();

        $start = hrtime(true);
        try {
            $this->driver->edit($source, 'image/webp', $target, 'image/webp', new ImageEdit(rotate: 90));
            self::fail('A damaged file gave a picture.');
        } catch (ImageException) {
            self::assertLessThan(2.0, (hrtime(true) - $start) / 1e9);
        }

        self::assertSame(0, filesize($target), 'A result was written.');
    }

    public function testRefusesALongMovingWebpMadeOfBigFramesToo(): void
    {
        $this->skipUnlessSupported('image/webp');
        // 700 frames of 192 x 192: 206 MB at 8 bytes a pixel, 413 MB at 16, against a limit of about 65 MB.
        $source = $this->file($this->animatedWebp(700, 192));
        self::assertSame([192, 192], array_slice((array) getimagesize($source), 0, 2), 'The fixture is not a moving WebP of 192 x 192.');
        $target = $this->target();

        try {
            $this->driver->edit($source, 'image/webp', $target, 'image/webp', new ImageEdit(maxWidth: 64, maxHeight: 64));
            self::fail('700 pictures of 192 x 192 were read.');
        } catch (ImageException) {
            self::assertSame(0, filesize($target), 'A result was written.');
        }
    }

    #[RunInSeparateProcess]
    public function testLimitsAreBackWhereTheyWereAfterARefusalForTooManyFrames(): void
    {
        $this->skipUnlessSupported('image/webp');
        $before = self::limits();
        $source = $this->file(self::movingWebp(20_000));

        try {
            $this->driver->edit($source, 'image/webp', $this->target(), 'image/webp', new ImageEdit(rotate: 90));
            self::fail('The picture was not refused.');
        } catch (ImageException) {
            self::assertSame($before, self::limits());
        }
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
