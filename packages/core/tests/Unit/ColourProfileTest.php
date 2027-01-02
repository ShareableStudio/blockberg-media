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

use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Floe\Upload;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Tests\Support\Icc;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** GD leaves the colour profile out; the library puts it back. */
final class ColourProfileTest extends MediaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!GdDriver::isAvailable()) {
            self::markTestSkipped('The gd extension is not installed.');
        }
    }

    private function edit(string $content, string $mime, ?string $target = null): string
    {
        file_put_contents($this->base . '/in', $content);
        (new GdDriver())->edit($this->base . '/in', $mime, $this->base . '/out', $target ?? $mime, new ImageEdit(rotate: 90));

        return (string) file_get_contents($this->base . '/out');
    }

    private function resize(string $content, string $mime): string
    {
        file_put_contents($this->base . '/in', $content);
        $changed = (new ResizeImages(40, 40))->changeUpload(new Upload('cat', $mime, $this->base . '/in'), new GdDriver());
        self::assertNotNull($changed, 'The picture was not made smaller.');

        return $changed->content;
    }

    public static function jpegProfiles(): iterable
    {
        yield 'in one segment' => [Icc::profile(), 1];
        yield 'in three segments' => [Icc::profile(bytes: 9000), 3];
        yield 'larger than a segment can be' => [Icc::profile(bytes: 150_000), 3];
    }

    #[DataProvider('jpegProfiles')]
    public function testAnEditedJpegKeepsItsProfile(string $profile, int $pieces): void
    {
        $result = $this->edit(Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Icc::jpegSegments($profile, $pieces)), 'image/jpeg');

        self::assertSame($profile, Icc::ofJpeg($result));
        self::assertSame($pieces, substr_count($result, "ICC_PROFILE\0"));
        self::assertSame([40, 80], Images::size($result));
        self::assertSame('BR/YG', Images::layout($result));
    }

    #[DataProvider('jpegProfiles')]
    public function testAJpegMadeSmallerOnUploadKeepsItsProfile(string $profile, int $pieces): void
    {
        $result = $this->resize(Images::heavy(Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Icc::jpegSegments($profile, $pieces))), 'image/jpeg');

        self::assertSame($profile, Icc::ofJpeg($result));
        self::assertSame([40, 20], Images::size($result));
        self::assertSame('RG/BY', Images::layout($result));
    }

    public function testAnEditedPngKeepsItsProfile(): void
    {
        $profile = Icc::profile(bytes: 3000);

        $result = $this->edit(Icc::inPng(Images::quarters(80, 40), $profile), 'image/png');

        self::assertSame($profile, Icc::ofPng($result));
        self::assertSame([40, 80], Images::size($result));
        self::assertSame('BR/YG', Images::layout($result));
    }

    public function testAPngMadeSmallerOnUploadKeepsItsProfile(): void
    {
        $profile = Icc::profile(bytes: 3000);

        $result = $this->resize(Images::heavy(Icc::inPng(Images::quarters(80, 40), $profile)), 'image/png');

        self::assertSame($profile, Icc::ofPng($result));
        self::assertSame([40, 20], Images::size($result));
        self::assertSame('RG/BY', Images::layout($result));
    }

    public static function otherColors(): iterable
    {
        yield 'for print' => ['CMYK'];
        yield 'grey' => ['GRAY'];
    }

    /** What GD writes is RGB: with such a profile a browser would show wrong colours. */
    #[DataProvider('otherColors')]
    public function testAnEditedJpegLosesAProfileThatIsNotForRgb(string $colors): void
    {
        $result = $this->edit(Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Icc::jpegSegments(Icc::profile($colors, 9000), 2)), 'image/jpeg');

        self::assertStringNotContainsString('ICC_PROFILE', $result);
        self::assertSame('BR/YG', Images::layout($result));
    }

    public function testAnEditedGreyPngLosesItsProfile(): void
    {
        $result = $this->edit(Icc::inPng($this->greyPng(), Icc::profile('GRAY')), 'image/png');

        self::assertStringNotContainsString('iCCP', $result);
        self::assertSame([4, 8], Images::size($result));
    }

    public static function picturesWithoutAProfile(): iterable
    {
        yield 'jpeg' => [Images::jpeg(), 'image/jpeg'];
        yield 'png' => [Images::png(), 'image/png'];
    }

    #[DataProvider('picturesWithoutAProfile')]
    public function testAddsNoProfileToAPictureWithoutOne(string $content, string $mime): void
    {
        $result = $this->edit($content, $mime);

        self::assertStringNotContainsString('ICC_PROFILE', $result);
        self::assertStringNotContainsString('iCCP', $result);
    }

    public function testAProfileIsNotPutIntoAFileOfAnotherType(): void
    {
        $jpeg = Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Icc::jpegSegments(Icc::profile()));

        $result = $this->edit($jpeg, 'image/jpeg', 'image/png');

        self::assertStringNotContainsString('ICC_PROFILE', $result);
        self::assertSame('BR/YG', Images::layout($result));
    }

    public static function damagedJpegs(): iterable
    {
        $profile = Icc::jpegSegments(Icc::profile());
        $photo = Images::quarters(80, 40, 'jpeg');
        yield 'rubbish behind the profile' => [Jpeg::withSegments($photo, $profile, "\0\0\0")];
        yield 'rubbish in front of the profile' => [Jpeg::withSegments($photo, "\0\0\0", $profile)];
        yield 'a profile that ends in its header' => [Jpeg::withSegments($photo, Jpeg::segment(0xE2, "ICC_PROFILE\0\x01\x01short"))];
        yield 'cut off in the pixels' => [substr(Jpeg::withSegments($photo, $profile), 0, -20)];
    }

    #[DataProvider('damagedJpegs')]
    public function testADamagedJpegThatGdCanReadIsStillEdited(string $jpeg): void
    {
        $result = $this->edit($jpeg, 'image/jpeg');

        self::assertSame([40, 80], Images::size($result));
        self::assertSame('R', Images::colorAt($result, 30, 10));
    }

    private function greyPng(): string
    {
        $pixels = (string) gzcompress(str_repeat("\0" . str_repeat("\x80", 8), 4));
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNC5', 8, 4, 8, 0, 0, 0, 0)) . $chunk('IDAT', $pixels) . $chunk('IEND', '');
    }
}
