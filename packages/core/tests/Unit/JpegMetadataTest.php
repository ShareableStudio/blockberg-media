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
use Blockberg\Media\Image\JpegMetadata;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JpegMetadataTest extends TestCase
{
    public static function orientations(): iterable
    {
        foreach (range(1, 8) as $value) {
            yield 'orientation ' . $value => [$value];
        }
    }

    #[DataProvider('orientations')]
    public function testReadsTheOrientationOfABigEndianExif(int $value): void
    {
        $jpeg = Jpeg::withSegments(Images::jpeg(), Jpeg::exif($value, true));

        self::assertSame($value, JpegMetadata::orientation($jpeg));
    }

    #[DataProvider('orientations')]
    public function testReadsTheOrientationOfALittleEndianExif(int $value): void
    {
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $value, 0) . pack('V', 0);
        $jpeg = Jpeg::withSegments(Images::jpeg(), Jpeg::segment(0xE1, "Exif\0\0" . $tiff));

        self::assertSame($value, JpegMetadata::orientation($jpeg));
    }

    public function testOrientationIsOneWithoutExif(): void
    {
        self::assertSame(1, JpegMetadata::orientation(Images::jpeg()));
    }

    public function testOrientationIsOneForAValueOutsideOneToEight(): void
    {
        foreach ([0, 9, 255] as $value) {
            self::assertSame(1, JpegMetadata::orientation(Jpeg::withSegments(Images::jpeg(), Jpeg::exif($value))));
        }
    }

    public function testOrientationIsOneForSomethingThatIsNotAJpegOrIsDamaged(): void
    {
        self::assertSame(1, JpegMetadata::orientation('not a picture'));
        self::assertSame(1, JpegMetadata::orientation(Images::png()));
        self::assertSame(1, JpegMetadata::orientation(''));
        self::assertSame(1, JpegMetadata::orientation("\xFF\xD8\xFF\xE1\xFF\xFF" . 'Exif'));
    }

    public function testOrientationIsOneWhenTheExifIsCutShort(): void
    {
        $exif = Jpeg::exif(6, true);

        foreach ([12, 16, 20, 30] as $length) {
            $short = "\xFF\xD8" . substr($exif, 0, $length);
            self::assertSame(1, JpegMetadata::orientation($short), (string) $length);
        }
    }

    public function testCleanRemovesExifXmpIptcAndCommentsButKeepsThePicture(): void
    {
        $jpeg = Jpeg::withSegments(
            Images::jpeg(16, 16),
            Jpeg::exif(1, true),
            Jpeg::xmp('secret'),
            Jpeg::iptc('secret'),
            Jpeg::comment('secret'),
            Jpeg::segment(0xE5, 'vendor secret'),
        );

        $clean = JpegMetadata::clean($jpeg);

        self::assertStringNotContainsString('secret', $clean);
        self::assertStringNotContainsString('SecretCam', $clean);
        self::assertStringStartsWith("\xFF\xD8\xFF\xE0", $clean);
        self::assertStringEndsWith("\xFF\xD9", $clean);
        self::assertSame([16, 16], Images::size($clean));
        self::assertSame(Images::pixel($jpeg, 5, 5), Images::pixel($clean, 5, 5));
    }

    public function testCleanKeepsOnlyTheOrientationOfTheExif(): void
    {
        $clean = JpegMetadata::clean(Jpeg::withSegments(Images::jpeg(), Jpeg::exif(8, true)));

        self::assertSame(8, JpegMetadata::orientation($clean));
        self::assertStringNotContainsString('SecretCam', $clean);
        self::assertSame(1, substr_count($clean, "Exif\0\0"));
    }

    public function testCleanKeepsTheColourProfileAndTheColourTransform(): void
    {
        $adobe = Jpeg::segment(0xEE, "Adobe\0\x64\x00\x00\x00\x00\x01");
        $clean = JpegMetadata::clean(Jpeg::withSegments(Images::jpeg(), Jpeg::icc('PROFILE-BYTES'), $adobe, Jpeg::segment(0xE2, "MPF\0other")));

        self::assertStringContainsString("ICC_PROFILE\0\x01\x01PROFILE-BYTES", $clean);
        self::assertStringContainsString("Adobe\0", $clean);
        self::assertStringNotContainsString("MPF\0", $clean);
    }

    public function testCleanDropsWhatFollowsTheEndOfThePicture(): void
    {
        $clean = JpegMetadata::clean(Images::jpeg() . '<?php evil(); ?>');

        self::assertStringEndsWith("\xFF\xD9", $clean);
        self::assertStringNotContainsString('evil', $clean);
    }

    public function testCleanDoesNotChangeAFileThatHasNothingToRemove(): void
    {
        // GD writes a comment of its own, so start from a file that was cleaned once.
        $jpeg = JpegMetadata::clean(Images::jpeg(24, 24));

        self::assertSame($jpeg, JpegMetadata::clean($jpeg));
    }

    public function testCleanTwiceGivesTheSameAsOnce(): void
    {
        $once = JpegMetadata::clean(Jpeg::withSegments(Images::jpeg(), Jpeg::exif(6, true), Jpeg::comment('x')));

        self::assertSame($once, JpegMetadata::clean($once));
    }

    public function testCleanKeepsAPictureThatIsCutOffInTheMiddleOfThePixels(): void
    {
        $jpeg = Images::jpeg(64, 64);

        $clean = JpegMetadata::clean(substr($jpeg, 0, -40));

        self::assertStringEndsWith("\xFF\xD9", $clean);
        self::assertGreaterThan(200, strlen($clean));
    }

    public static function notJpegs(): iterable
    {
        yield 'text' => ['hello'];
        yield 'empty' => [''];
        yield 'a png' => [Images::png()];
        yield 'only the start' => ["\xFF\xD8"];
    }

    #[DataProvider('notJpegs')]
    public function testCleanRefusesWhatIsNotAJpeg(string $content): void
    {
        $this->expectException(ImageException::class);

        JpegMetadata::clean($content);
    }

    public function testCleanRefusesASegmentThatRunsPastTheEndOfTheFile(): void
    {
        $this->expectException(ImageException::class);

        JpegMetadata::clean("\xFF\xD8\xFF\xE1\x7F\xFF" . 'short');
    }

    public function testCleanRefusesASegmentWithALengthBelowTwo(): void
    {
        $this->expectException(ImageException::class);

        JpegMetadata::clean("\xFF\xD8\xFF\xFE\x00\x01" . str_repeat('x', 10));
    }

    public function testCleanToleratesPaddingBytesBeforeAMarker(): void
    {
        $jpeg = Images::jpeg();
        $padded = substr($jpeg, 0, 2) . "\xFF\xFF\xFF" . substr($jpeg, 2);

        $clean = JpegMetadata::clean($padded);

        self::assertSame([8, 8], Images::size($clean));
    }
}
