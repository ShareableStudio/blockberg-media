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
use Blockberg\Media\Image\Box;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Image\ImageInfo;
use Blockberg\Media\Image\JpegMetadata;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Moving;
use PHPUnit\Framework\Attributes\DataProvider;

/** The same cases for every driver: the pictures that come out must be the same whichever one a server has. */
abstract class ImageDriverCases extends MediaTestCase
{
    abstract protected function driver(): ImageDriver;

    /** Runs an edit and gives back the bytes of the result. */
    private function edit(string $source, string $sourceMime, ImageEdit $edit, string $targetMime = 'image/png'): string
    {
        $in = $this->base . '/in';
        $out = $this->base . '/out';
        file_put_contents($in, $source);
        $this->driver()->edit($in, $sourceMime, $out, $targetMime, $edit);

        return (string) file_get_contents($out);
    }

    private function quarters(string $format = 'png'): string
    {
        return Images::quarters(80, 40, $format);
    }

    public function testSupportsTheCommonPictureTypesOnly(): void
    {
        foreach (['image/jpeg', 'image/png', 'image/gif', 'image/webp'] as $mime) {
            self::assertTrue($this->driver()->supports($mime), $mime);
        }
        foreach (['text/html', 'image/svg+xml', 'application/pdf', '', 'image/bmp'] as $mime) {
            self::assertFalse($this->driver()->supports($mime), $mime);
        }
    }

    public function testDoesNotSupportAvif(): void
    {
        self::assertFalse($this->driver()->supports('image/avif'));
    }

    public function testRefusesToReadOrWriteAvif(): void
    {
        if (!function_exists('imageavif')) {
            self::markTestSkipped('GD without AVIF is needed to make the file.');
        }
        file_put_contents($this->base . '/in.avif', Images::avif());

        try {
            $this->driver()->edit($this->base . '/in.avif', 'image/avif', $this->base . '/out.png', 'image/png', new ImageEdit(rotate: 90));
            self::fail('An AVIF file was read.');
        } catch (ImageException) {
            self::assertFileDoesNotExist($this->base . '/out.png');
        }

        file_put_contents($this->base . '/in.png', Images::png());
        $this->expectException(ImageException::class);
        $this->driver()->edit($this->base . '/in.png', 'image/png', $this->base . '/out.avif', 'image/avif', new ImageEdit(rotate: 90));
    }

    public static function orientations(): iterable
    {
        yield 'upright' => [1, 'RG/BY', 80, 40];
        yield 'mirrored' => [2, 'GR/YB', 80, 40];
        yield 'upside down' => [3, 'YB/GR', 80, 40];
        yield 'mirrored upside down' => [4, 'BY/RG', 80, 40];
        yield 'transposed' => [5, 'RB/GY', 40, 80];
        yield 'turned a quarter clockwise' => [6, 'BR/YG', 40, 80];
        yield 'transversed' => [7, 'YG/BR', 40, 80];
        yield 'turned a quarter anticlockwise' => [8, 'GY/RB', 40, 80];
    }

    #[DataProvider('orientations')]
    public function testShowsAJpegUprightAccordingToItsExifOrientation(int $orientation, string $layout, int $width, int $height): void
    {
        $source = Jpeg::withSegments($this->quarters('jpeg'), Jpeg::exif($orientation));

        $result = $this->edit($source, 'image/jpeg', new ImageEdit());

        self::assertSame([$width, $height], Images::size($result));
        self::assertSame($layout, Images::layout($result));
    }

    #[DataProvider('orientations')]
    public function testTheEditedJpegHasNoOrientationLeftToApplyAgain(int $orientation): void
    {
        $source = Jpeg::withSegments($this->quarters('jpeg'), Jpeg::exif($orientation));

        $result = $this->edit($source, 'image/jpeg', new ImageEdit(), 'image/jpeg');

        self::assertSame(1, JpegMetadata::orientation($result));
    }

    #[DataProvider('orientations')]
    public function testShowsAPngUprightThatSaysHowItIsTurnedBeforeThePixels(int $orientation, string $layout, int $width, int $height): void
    {
        $result = $this->edit(Moving::turnedPng(80, 40, Jpeg::tiff($orientation)), 'image/png', new ImageEdit());

        self::assertSame([$width, $height], Images::size($result));
        self::assertSame($layout, Images::layout($result));
        self::assertSame(1, ImageInfo::orientation($result, 'image/png'), 'It would be turned once more.');
    }

    public function testTurnsSuchAPngUprightBeforeTheEdit(): void
    {
        // Upright it is BR/YG, 40 wide and 80 high; the box is the quarter at the top right.
        $result = $this->edit(Moving::turnedPng(80, 40, Jpeg::tiff(6)), 'image/png', new ImageEdit(crop: new Box(20, 0, 20, 40)));

        self::assertSame([20, 40], Images::size($result));
        self::assertSame('R', Images::colorAt($result, 10, 20));
    }

    public static function notTurnedByBrowsers(): iterable
    {
        yield 'png that says so behind the pixels' => [Moving::turnedPng(80, 40, Jpeg::tiff(6), true), 'image/png'];
        yield 'webp' => [Moving::turnedWebp(80, 40, Jpeg::tiff(6)), 'image/webp'];
    }

    #[DataProvider('notTurnedByBrowsers')]
    public function testDoesNotTurnAPictureThatBrowsersShowAsItIs(string $content, string $mime): void
    {
        $result = $this->edit($content, $mime, new ImageEdit());

        self::assertSame([80, 40], Images::size($result));
        self::assertSame('RG/BY', Images::layout($result));
    }

    public static function rotations(): iterable
    {
        yield 'a quarter clockwise' => [90, 'BR/YG', 40, 80];
        yield 'half a turn' => [180, 'YB/GR', 80, 40];
        yield 'a quarter anticlockwise' => [270, 'GY/RB', 40, 80];
        yield 'no turn' => [0, 'RG/BY', 80, 40];
    }

    #[DataProvider('rotations')]
    public function testRotatesClockwise(int $degrees, string $layout, int $width, int $height): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(rotate: $degrees));

        self::assertSame([$width, $height], Images::size($result));
        self::assertSame($layout, Images::layout($result));
    }

    public static function flips(): iterable
    {
        yield 'left to right' => [true, false, 'GR/YB'];
        yield 'top to bottom' => [false, true, 'BY/RG'];
        yield 'both' => [true, true, 'YB/GR'];
    }

    #[DataProvider('flips')]
    public function testFlips(bool $horizontal, bool $vertical, string $layout): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(flipHorizontal: $horizontal, flipVertical: $vertical));

        self::assertSame($layout, Images::layout($result));
        self::assertSame([80, 40], Images::size($result));
    }

    public function testTurnsBeforeItMirrors(): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(rotate: 90, flipHorizontal: true));

        // Turned: BR/YG. Mirrored after that: RB/GY.
        self::assertSame('RB/GY', Images::layout($result));
    }

    public function testCropsTheTurnedPicture(): void
    {
        // After a quarter turn the picture is 40 wide and 80 high with red at the top right.
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(rotate: 90, crop: new Box(20, 0, 20, 40)));

        self::assertSame([20, 40], Images::size($result));
        self::assertSame('R', Images::colorAt($result, 10, 20));
        self::assertSame('R', Images::colorAt($result, 2, 2));
        self::assertSame('R', Images::colorAt($result, 17, 37));
    }

    public function testCropsAPartOfThePicture(): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(crop: new Box(40, 20, 40, 20)));

        self::assertSame([40, 20], Images::size($result));
        self::assertSame('Y', Images::colorAt($result, 20, 10));
        self::assertSame('Y', Images::colorAt($result, 1, 1));
    }

    public static function outsideBoxes(): iterable
    {
        yield 'too wide' => [new Box(0, 0, 81, 40)];
        yield 'too high' => [new Box(0, 0, 80, 41)];
        yield 'starts too far right' => [new Box(41, 0, 40, 10)];
        yield 'starts too far down' => [new Box(0, 31, 10, 10)];
    }

    #[DataProvider('outsideBoxes')]
    public function testRefusesAPartOutsideThePicture(Box $box): void
    {
        $this->expectException(ImageException::class);

        $this->edit($this->quarters(), 'image/png', new ImageEdit(crop: $box));
    }

    public function testKeepsThePartExactlyAtTheEdge(): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(crop: new Box(79, 39, 1, 1)));

        self::assertSame([1, 1], Images::size($result));
    }

    public static function fits(): iterable
    {
        yield 'by width' => [new ImageEdit(maxWidth: 40), 40, 20];
        yield 'by height' => [new ImageEdit(maxHeight: 10), 20, 10];
        yield 'by the stricter of both' => [new ImageEdit(maxWidth: 40, maxHeight: 40), 40, 20];
        yield 'by the stricter of both, the other way' => [new ImageEdit(maxWidth: 70, maxHeight: 10), 20, 10];
        yield 'never enlarged by width' => [new ImageEdit(maxWidth: 400), 80, 40];
        yield 'never enlarged by height' => [new ImageEdit(maxHeight: 400), 80, 40];
        yield 'never enlarged by both' => [new ImageEdit(maxWidth: 800, maxHeight: 800), 80, 40];
        yield 'exactly the size' => [new ImageEdit(maxWidth: 80, maxHeight: 40), 80, 40];
        yield 'at least one pixel' => [new ImageEdit(maxWidth: 1), 1, 1];
    }

    #[DataProvider('fits')]
    public function testMakesThePictureSmallerKeepingTheProportions(ImageEdit $edit, int $width, int $height): void
    {
        $result = $this->edit($this->quarters(), 'image/png', $edit);

        self::assertSame([$width, $height], Images::size($result));
    }

    public function testMakesTheCroppedPartSmaller(): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(crop: new Box(0, 0, 40, 20), maxWidth: 20));

        self::assertSame([20, 10], Images::size($result));
        self::assertSame('R', Images::colorAt($result, 10, 5));
    }

    public function testSmallerKeepsTheColoursOfTheQuarters(): void
    {
        $result = $this->edit($this->quarters(), 'image/png', new ImageEdit(maxWidth: 20));

        self::assertSame('RG/BY', Images::layout($result));
    }

    public function testKeepsTransparencyInAPng(): void
    {
        $result = $this->edit(Images::halfTransparentPng(), 'image/png', new ImageEdit(flipVertical: true));

        $clear = Images::pixel($result, 2, 5);
        $solid = Images::pixel($result, 17, 5);
        self::assertGreaterThanOrEqual(120, $clear[3]);
        self::assertSame([0, 255, 0, 0], $solid);
    }

    public function testKeepsTransparencyWhenMakingAPngSmallerAndTurningIt(): void
    {
        $result = $this->edit(Images::halfTransparentPng(40, 20), 'image/png', new ImageEdit(rotate: 90, maxWidth: 10));

        // Turned a quarter clockwise, the clear left half is at the top.
        self::assertSame([10, 20], Images::size($result));
        self::assertGreaterThanOrEqual(100, Images::pixel($result, 5, 2)[3]);
        self::assertSame(0, Images::pixel($result, 5, 17)[3]);
    }

    public function testPutsATransparentPictureOnWhiteWhenItBecomesAJpeg(): void
    {
        $result = $this->edit(Images::halfTransparentPng(), 'image/png', new ImageEdit(flipVertical: true), 'image/jpeg');

        [$red, $green, $blue] = Images::pixel($result, 2, 5);
        self::assertGreaterThanOrEqual(240, min($red, $green, $blue));
    }

    public function testPutsEveryClearPixelOnWhiteAndLeavesTheOthersWhenItBecomesAJpeg(): void
    {
        $result = $this->edit(Images::halfTransparentPng(80, 40), 'image/png', new ImageEdit(), 'image/jpeg');

        foreach ([[0, 0], [30, 0], [0, 39], [30, 39], [15, 20]] as [$x, $y]) {
            self::assertGreaterThanOrEqual(250, min(array_slice(Images::pixel($result, $x, $y), 0, 3)), "The pixel $x, $y is not white.");
        }
        self::assertSame('G', Images::colorAt($result, 79, 0));
        self::assertSame('G', Images::colorAt($result, 60, 39));
    }

    public function testKeepsAGifAsAGifAndAWebpAsAWebp(): void
    {
        $gif = $this->edit(Images::gif(8, 4), 'image/gif', new ImageEdit(flipHorizontal: true), 'image/gif');
        $webp = $this->edit(Images::webp(8, 4), 'image/webp', new ImageEdit(rotate: 90), 'image/webp');

        self::assertSame('image/gif', getimagesizefromstring($gif)['mime']);
        self::assertSame('image/webp', getimagesizefromstring($webp)['mime']);
        self::assertSame([4, 8], Images::size($webp));
    }

    public static function gifColors(): iterable
    {
        yield 'green' => [Images::GREEN];
        yield 'black, the colour GD gives to clear pixels' => [[0, 0, 0]];
        yield 'white' => [[255, 255, 255]];
    }

    #[DataProvider('gifColors')]
    public function testKeepsTransparencyInAGif(array $color): void
    {
        $result = $this->edit(Images::halfTransparentGif(20, 10, $color), 'image/gif', new ImageEdit(flipHorizontal: true), 'image/gif');

        self::assertSame([20, 10], Images::size($result));
        $this->assertClear($result, 15, 5);
        $this->assertOpaque($color, $result, 4, 5);
    }

    public static function gifEdits(): iterable
    {
        // The left half of 80 x 40 is clear. Then: the size, a point that was clear, a point that was not.
        yield 'made smaller' => [new ImageEdit(maxWidth: 40), [40, 20], [5, 10], [35, 10]];
        yield 'turned by 90' => [new ImageEdit(rotate: 90), [40, 80], [20, 10], [20, 70]];
        yield 'turned by 180' => [new ImageEdit(rotate: 180), [80, 40], [70, 20], [10, 20]];
        yield 'cropped' => [new ImageEdit(crop: new Box(30, 10, 20, 20)), [20, 20], [3, 10], [16, 10]];
        yield 'cropped, turned and made smaller' => [new ImageEdit(rotate: 90, crop: new Box(10, 30, 20, 20), maxWidth: 10), [10, 10], [5, 1], [5, 8]];
    }

    /**
     * @param array{int, int} $size
     * @param array{int, int} $clear
     * @param array{int, int} $opaque
     */
    #[DataProvider('gifEdits')]
    public function testEditsATransparentGif(ImageEdit $edit, array $size, array $clear, array $opaque): void
    {
        $result = $this->edit(Images::halfTransparentGif(80, 40), 'image/gif', $edit, 'image/gif');

        self::assertSame($size, Images::size($result));
        $this->assertClear($result, ...$clear);
        $this->assertOpaque(Images::GREEN, $result, ...$opaque);
    }

    /**
     * @param array{int, int} $size
     * @param array{int, int} $clear
     * @param array{int, int} $opaque
     */
    #[DataProvider('gifEdits')]
    public function testAnOpaqueGifStaysOpaque(ImageEdit $edit, array $size, array $clear, array $opaque): void
    {
        $result = $this->edit(Images::gif(80, 40), 'image/gif', $edit, 'image/gif');

        self::assertSame($size, Images::size($result));
        $this->assertOpaque(Images::BLUE, $result, ...$clear);
        $this->assertOpaque(Images::BLUE, $result, ...$opaque);
    }

    /** A pixel of a GIF is clear or not: what is more than half transparent is clear, the rest is not. */
    public function testHalfTransparentEdgesOfAGifAreClearOrOpaque(): void
    {
        $image = imagecreatetruecolor(40, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        foreach ([127, 100, 30, 0] as $index => $alpha) {
            imagefilledrectangle($image, $index * 10, 0, $index * 10 + 9, 9, (int) imagecolorallocatealpha($image, 0, 255, 0, $alpha));
        }
        ob_start();
        imagepng($image);
        $source = (string) ob_get_clean();

        $result = $this->edit($source, 'image/png', new ImageEdit(flipVertical: true), 'image/gif');

        $this->assertClear($result, 5, 5);
        $this->assertClear($result, 15, 5);
        self::assertSame(0, Images::pixel($result, 25, 5)[3], 'What is mostly opaque is clear now.');
        $this->assertOpaque(Images::GREEN, $result, 35, 5);
    }

    private function assertClear(string $image, int $x, int $y): void
    {
        self::assertSame(127, Images::pixel($image, $x, $y)[3], 'The clear part has a colour now.');
    }

    private function assertOpaque(array $color, string $image, int $x, int $y): void
    {
        [$red, $green, $blue, $alpha] = Images::pixel($image, $x, $y);
        self::assertSame(0, $alpha, 'The opaque part is clear now.');
        self::assertEqualsWithDelta($color, [$red, $green, $blue], 8);
    }

    public function testRemovesTheLocationFromAnEditedJpeg(): void
    {
        $source = Jpeg::withSegments(Images::jpeg(16, 16), Jpeg::exif(1, true), Jpeg::comment('SECRET-COMMENT'));

        $result = $this->edit($source, 'image/jpeg', new ImageEdit(rotate: 90), 'image/jpeg');

        self::assertStringNotContainsString('SecretCam', $result);
        self::assertStringNotContainsString('SECRET-COMMENT', $result);
        self::assertSame([16, 16], Images::size($result));
    }

    public function testRefusesATypeItCannotWork(): void
    {
        $this->expectException(ImageException::class);

        $this->edit('<html></html>', 'text/html', new ImageEdit());
    }

    public function testRefusesToWriteATypeItCannotWork(): void
    {
        $this->expectException(ImageException::class);

        $this->edit(Images::png(), 'image/png', new ImageEdit(), 'image/svg+xml');
    }

    public function testRefusesAFileThatIsNotThePictureItSays(): void
    {
        $this->expectException(ImageException::class);

        $this->edit('this is plain text', 'image/png', new ImageEdit(rotate: 90));
    }

    public function testRefusesAJpegThatIsReallyAPng(): void
    {
        $this->expectException(ImageException::class);

        $this->edit(Images::png(), 'image/jpeg', new ImageEdit(rotate: 90));
    }
}
