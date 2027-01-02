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

use Blockberg\Media\Image\ImageInfo;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\Moving;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageInfoTest extends TestCase
{
    public static function moving(): iterable
    {
        yield 'gif' => [Moving::gif(8, 8), 'image/gif'];
        yield 'gif with comments' => [Moving::gifWithComments(8, 8), 'image/gif'];
        yield 'gif whose first picture has no control block' => [Moving::gifWhoseFirstPictureHasNoControlBlock(8, 8), 'image/gif'];
        yield 'gif without any control block' => [Moving::gif(8, 8, ['', '']), 'image/gif'];
        yield 'webp' => [Moving::webp(8, 8), 'image/webp'];
        yield 'webp with a colour profile' => [Moving::webp(8, 8, 3000), 'image/webp'];
        yield 'png' => [Moving::png(8, 8), 'image/png'];
        yield 'png with a text in front' => [Moving::png(8, 8, 'hello'), 'image/png'];
        yield 'png with a text that names the pixels' => [Moving::png(8, 8, 'IDAT'), 'image/png'];
    }

    #[DataProvider('moving')]
    public function testSeesThatAPictureMoves(string $content, string $mime): void
    {
        self::assertTrue(ImageInfo::isAnimated($content, $mime));
    }

    public static function still(): iterable
    {
        yield 'gif' => [Images::gif(), 'image/gif'];
        yield 'gif with one control block' => [Moving::stillGif(8, 8), 'image/gif'];
        yield 'gif without a control block' => [Moving::gif(8, 8, ['']), 'image/gif'];
        yield 'gif with the bytes of control blocks in a comment' => [Moving::gif(8, 8, ["\x21\xFE\x12" . str_repeat("\x21\xF9\x04\0\0\0\0\0\x2C", 2) . "\0"]), 'image/gif'];
        yield 'webp' => [Images::webp(), 'image/webp'];
        yield 'webp with the header of a moving one' => [Moving::stillWebp(8, 8), 'image/webp'];
        yield 'webp with a colour profile' => [Moving::stillWebp(8, 8, 3000), 'image/webp'];
        yield 'png' => [Images::png(), 'image/png'];
        yield 'png with the mark of a moving one behind the pixels' => [Images::png() . 'acTL', 'image/png'];
        yield 'jpeg' => [Images::jpeg(), 'image/jpeg'];
        yield 'a webp that ends in its header' => ['RIFF    WEBPVP8X', 'image/webp'];
        yield 'nothing' => ['', 'image/png'];
    }

    #[DataProvider('still')]
    public function testSeesThatAPictureStandsStill(string $content, string $mime): void
    {
        self::assertFalse(ImageInfo::isAnimated($content, $mime));
    }

    /** Cut at each byte, and with each byte wrong: the answer may be either, but there has to be one. */
    public function testABrokenGifNeitherHangsNorFails(): void
    {
        $gif = Moving::gifWithComments(3, 3);

        for ($at = 0; $at < strlen($gif); $at++) {
            ImageInfo::isAnimated(substr($gif, 0, $at), 'image/gif');
            foreach (["\0", "\x21", "\x2C", "\x3B", "\xFF"] as $byte) {
                ImageInfo::isAnimated(substr_replace($gif, $byte, $at, 1), 'image/gif');
            }
        }

        // PHPUnit turns a warning into a failure of the run.
        $this->addToAssertionCount(1);
    }

    public static function longGifs(): iterable
    {
        $header = "GIF89a\x01\0\x01\0\0\0\0";
        yield 'zeros' => [$header, "\0"];
        yield 'the start of a picture again and again' => [$header, "\x2C"];
        yield 'the start of an extension again and again' => [$header, "\x21"];
        yield 'extensions with nothing in them' => [$header, "\x21\xFE\0"];
        yield 'one comment that never ends' => [$header . "\x21\xFE", "\x01a"];
        yield 'control blocks without a picture' => [$header, "\x21\xF9\x04\0\0\0\0\0"];
    }

    #[DataProvider('longGifs')]
    public function testALongBrokenGifIsReadInAMoment(string $start, string $repeated): void
    {
        $gif = $start . str_repeat($repeated, intdiv(8_000_000, strlen($repeated)));
        $began = hrtime(true);

        ImageInfo::isAnimated($gif, 'image/gif');

        self::assertLessThan(5.0, (hrtime(true) - $began) / 1e9, 'Eight megabytes took more than five seconds.');
    }

    public static function turnedPictures(): iterable
    {
        yield 'jpeg' => [Jpeg::withSegments(Images::jpeg(8, 4), Jpeg::exif(6)), 'image/jpeg', 6];
        yield 'png' => [Moving::turnedPng(8, 4, Jpeg::tiff(6)), 'image/png', 6];
        yield 'webp' => [Moving::turnedWebp(8, 4, Jpeg::tiff(8)), 'image/webp', 8];
        yield 'webp with the mark that belongs to jpeg' => [Moving::turnedWebp(8, 4, "Exif\0\0" . Jpeg::tiff(8)), 'image/webp', 8];
        yield 'png that is upright' => [Moving::turnedPng(8, 4, Jpeg::tiff(1)), 'image/png', 1];
        yield 'png without exif' => [Images::png(), 'image/png', 1];
        yield 'webp without exif' => [Images::webp(), 'image/webp', 1];
        yield 'png with broken exif' => [Moving::turnedPng(8, 4, 'MM'), 'image/png', 1];
        yield 'png with an orientation that does not exist' => [Moving::turnedPng(8, 4, Jpeg::tiff(9)), 'image/png', 1];
        yield 'gif' => [Images::gif(), 'image/gif', 1];
    }

    #[DataProvider('turnedPictures')]
    public function testReadsHowAPictureIsTurned(string $content, string $mime, int $orientation): void
    {
        self::assertSame($orientation, ImageInfo::orientation($content, $mime));
    }

    public static function shownPictures(): iterable
    {
        yield 'jpeg' => [Jpeg::withSegments(Images::jpeg(8, 4), Jpeg::exif(6)), 'image/jpeg', 6];
        yield 'png' => [Moving::turnedPng(8, 4, Jpeg::tiff(6)), 'image/png', 6];
        yield 'png that says so behind the pixels' => [Moving::turnedPng(8, 4, Jpeg::tiff(6), true), 'image/png', 1];
        yield 'png without exif' => [Images::png(), 'image/png', 1];
        yield 'webp' => [Moving::turnedWebp(8, 4, Jpeg::tiff(6)), 'image/webp', 1];
        yield 'gif' => [Images::gif(), 'image/gif', 1];
    }

    #[DataProvider('shownPictures')]
    public function testKnowsHowBrowsersTurnAPicture(string $content, string $mime, int $orientation): void
    {
        self::assertSame($orientation, ImageInfo::shownOrientation($content, $mime));
    }

    public static function chunkedPictures(): iterable
    {
        yield 'png' => [Moving::png(3, 3, 'hello'), 'image/png'];
        yield 'webp' => [Moving::turnedWebp(3, 3, Jpeg::tiff(6)), 'image/webp'];
    }

    #[DataProvider('chunkedPictures')]
    public function testABrokenPngOrWebpNeitherHangsNorFails(string $content, string $mime): void
    {
        for ($at = 0; $at < strlen($content); $at++) {
            foreach ([substr($content, 0, $at), substr_replace($content, "\xFF", $at, 1), substr_replace($content, "\0", $at, 1)] as $broken) {
                ImageInfo::isAnimated($broken, $mime);
                self::assertContains(ImageInfo::orientation($broken, $mime), range(1, 8));
            }
        }
    }

    public static function orientations(): iterable
    {
        foreach ([1, 2, 3, 4] as $orientation) {
            yield 'orientation ' . $orientation => [$orientation, [8, 4]];
        }
        foreach ([5, 6, 7, 8] as $orientation) {
            yield 'orientation ' . $orientation => [$orientation, [4, 8]];
        }
    }

    #[DataProvider('orientations')]
    public function testUprightTurnsTheSizeOfAPictureOnItsSide(int $orientation, array $size): void
    {
        $info = ImageInfo::fromString(Images::jpeg(8, 4))?->upright($orientation);

        self::assertSame($size, [$info?->width, $info?->height]);
    }
}
