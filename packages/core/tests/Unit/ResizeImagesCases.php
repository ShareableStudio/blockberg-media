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

use Blockberg\Media\Floe\ChangedUpload;
use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Floe\Upload;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Moving;
use Blockberg\Media\Tests\Support\WatchedDriver;
use PHPUnit\Framework\Attributes\DataProvider;

/** The same cases for every driver. The box is 40 wide and 30 high unless a case says otherwise. */
abstract class ResizeImagesCases extends MediaTestCase
{
    abstract protected function driver(): ImageDriver;

    private function change(string $content, string $mime, int $width = 40, int $height = 30, ?ImageDriver $driver = null): ?ChangedUpload
    {
        $file = $this->base . '/upload';
        file_put_contents($file, $content);
        $changed = (new ResizeImages($width, $height))->changeUpload(new Upload('cat', $mime, $file), $driver ?? $this->driver());
        self::assertSame($content, file_get_contents($file), 'The upload itself was changed.');

        return $changed;
    }

    public static function sizes(): iterable
    {
        yield 'wide' => [80, 20, [40, 10]];
        yield 'tall' => [20, 60, [10, 30]];
        yield 'larger in both, limited by the width' => [160, 60, [40, 15]];
        yield 'larger in both, limited by the height' => [80, 120, [20, 30]];
        yield 'the shape of the box' => [80, 60, [40, 30]];
        yield 'one pixel too wide' => [41, 1, [40, 1]];
        yield 'one pixel too high' => [1, 31, [1, 30]];
        yield 'so thin that a side would vanish' => [400, 2, [40, 1]];
        yield 'exactly the box' => [40, 30, null];
        yield 'as wide as the box' => [40, 10, null];
        yield 'as high as the box' => [10, 30, null];
        yield 'smaller' => [8, 6, null];
    }

    #[DataProvider('sizes')]
    public function testFitsAPictureIntoTheBox(int $width, int $height, ?array $expected): void
    {
        $changed = $this->change(Images::heavy(Images::png($width, $height)), 'image/png');

        self::assertSame($expected, $changed === null ? null : Images::size($changed->content));
        self::assertNull($changed?->name);
    }

    public static function formats(): iterable
    {
        yield 'jpeg' => ['jpeg', 'image/jpeg'];
        yield 'png' => ['png', 'image/png'];
        yield 'gif' => ['gif', 'image/gif'];
        yield 'webp' => ['webp', 'image/webp'];
    }

    #[DataProvider('formats')]
    public function testKeepsTheTypeAndThePictureOfEachFormat(string $format, string $mime): void
    {
        $changed = $this->change(Images::heavy(Images::quarters(80, 40, $format)), $mime);

        self::assertNotNull($changed);
        self::assertSame($mime, getimagesizefromstring($changed->content)['mime']);
        self::assertSame([40, 20], Images::size($changed->content));
        self::assertSame('RG/BY', Images::layout($changed->content));
    }

    public static function photos(): iterable
    {
        // The file is 80 x 40; turned by a quarter, people see 40 x 80.
        yield 'upright, fits as it is' => [1, 80, 40, null];
        yield 'upright, would fit only when turned' => [1, 40, 80, [40, 20]];
        yield 'upside down, fits as it is' => [3, 80, 40, null];
        yield 'upside down, would fit only when turned' => [3, 40, 80, [40, 20]];
        yield 'orientation 6, fits only when turned' => [6, 40, 80, null];
        yield 'orientation 6, fits only when not turned' => [6, 80, 40, [20, 40]];
        yield 'orientation 8, fits only when turned' => [8, 40, 80, null];
        yield 'orientation 8, fits only when not turned' => [8, 80, 40, [20, 40]];
        yield 'orientation 5, fits only when not turned' => [5, 80, 40, [20, 40]];
        yield 'orientation 7, fits only when turned' => [7, 40, 80, null];
    }

    #[DataProvider('photos')]
    public function testMeasuresAPhotoAsPeopleSeeIt(int $orientation, int $width, int $height, ?array $expected): void
    {
        $photo = Images::heavy(Jpeg::withSegments(Images::jpeg(80, 40), Jpeg::exif($orientation)));

        $changed = $this->change($photo, 'image/jpeg', $width, $height);

        self::assertSame($expected, $changed === null ? null : Images::size($changed->content));
    }

    public static function turned(): iterable
    {
        yield 'orientation 6' => [6, 'BR/YG'];
        yield 'orientation 8' => [8, 'GY/RB'];
    }

    #[DataProvider('turned')]
    public function testASmallerPhotoStandsUprightByItself(int $orientation, string $layout): void
    {
        $photo = Images::heavy(Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Jpeg::exif($orientation)));

        $changed = $this->change($photo, 'image/jpeg', 80, 40);

        self::assertNotNull($changed);
        self::assertSame($layout, Images::layout($changed->content));
        self::assertStringNotContainsString('Exif', $changed->content, 'It would be turned once more.');
    }

    #[DataProvider('photos')]
    public function testMeasuresATurnedPngAsPeopleSeeIt(int $orientation, int $width, int $height, ?array $expected): void
    {
        $changed = $this->change(Images::heavy(Moving::turnedPng(80, 40, Jpeg::tiff($orientation))), 'image/png', $width, $height);

        self::assertSame($expected, $changed === null ? null : Images::size($changed->content));
    }

    #[DataProvider('turned')]
    public function testASmallerPngStandsUprightByItself(int $orientation, string $layout): void
    {
        $changed = $this->change(Images::heavy(Moving::turnedPng(80, 40, Jpeg::tiff($orientation))), 'image/png', 80, 40);

        self::assertNotNull($changed);
        self::assertSame([20, 40], Images::size($changed->content));
        self::assertSame($layout, Images::layout($changed->content));
        self::assertStringNotContainsString('eXIf', $changed->content, 'It would be turned once more.');
    }

    public static function movingPictures(): iterable
    {
        yield 'gif' => [Moving::gif(80, 40), 'image/gif'];
        yield 'gif with comments' => [Moving::gifWithComments(80, 40), 'image/gif'];
        yield 'gif whose first picture has no control block' => [Moving::gifWhoseFirstPictureHasNoControlBlock(80, 40), 'image/gif'];
        yield 'gif without any control block' => [Moving::gif(80, 40, ['', '']), 'image/gif'];
        yield 'webp' => [Moving::webp(80, 40), 'image/webp'];
        yield 'webp with a small colour profile' => [Moving::webp(80, 40, 21), 'image/webp'];
        yield 'webp with a large colour profile' => [Moving::webp(80, 40, 100_000), 'image/webp'];
        yield 'png' => [Moving::png(80, 40), 'image/png'];
        yield 'png with a text that names the pixels' => [Moving::png(80, 40, 'IDAT'), 'image/png'];
    }

    #[DataProvider('movingPictures')]
    public function testLeavesAMovingPictureAlone(string $content, string $mime): void
    {
        self::assertSame([80, 40], Images::size($content), 'The picture made for this test can\'t be read.');
        $driver = new WatchedDriver($this->driver());

        self::assertNull($this->change($content, $mime, driver: $driver));
        self::assertSame([], $driver->edited);
    }

    public static function stillTwins(): iterable
    {
        yield 'gif' => [Moving::stillGif(80, 40), 'image/gif'];
        yield 'webp' => [Moving::stillWebp(80, 40), 'image/webp'];
        yield 'png' => [Moving::stillPng(80, 40), 'image/png'];
    }

    /** Built in the same way as the moving ones, so it is not the way they were made that kept them unchanged. */
    #[DataProvider('stillTwins')]
    public function testMakesTheStillTwinOfAMovingPictureSmaller(string $content, string $mime): void
    {
        $changed = $this->change(Images::heavy($content), $mime);

        self::assertNotNull($changed);
        self::assertSame([40, 20], Images::size($changed->content));
    }

    public static function turnedPictures(): iterable
    {
        yield 'png that says so behind the pixels' => [Moving::turnedPng(80, 40, Jpeg::tiff(6), true), 'image/png'];
        yield 'webp' => [Moving::turnedWebp(80, 40, Jpeg::tiff(6)), 'image/webp'];
    }

    /** Some programs turn it, browsers and the drivers don't. Made smaller it would lose its EXIF, and look different there. */
    #[DataProvider('turnedPictures')]
    public function testLeavesAPictureAloneThatOnlySomeProgramsTurn(string $content, string $mime): void
    {
        $driver = new WatchedDriver($this->driver());

        self::assertNull($this->change(Images::heavy($content), $mime, driver: $driver));
        self::assertSame([], $driver->edited);
    }

    public function testMakesAPngSmallerWhoseExifSaysThatItIsUpright(): void
    {
        $changed = $this->change(Images::heavy(Moving::turnedPng(80, 40, Jpeg::tiff(1))), 'image/png');

        self::assertSame([40, 20], Images::size($changed->content ?? Images::png(1, 1)));
    }

    public function testKeepsAPictureThatWouldHaveMoreBytes(): void
    {
        self::assertNull($this->change(Images::dots(200, 200), 'image/png', 190, 190));
    }

    public function testATransparentGifStaysTransparentOrIsLeftAlone(): void
    {
        $gif = Images::heavy(Images::halfTransparentGif(80, 40));
        self::assertSame(127, Images::pixel($gif, 10, 20)[3], 'The picture made for this test is not transparent.');

        $result = $this->change($gif, 'image/gif')?->content ?? $gif;

        [$width, $height] = Images::size($result);
        self::assertSame(127, Images::pixel($result, intdiv($width, 8), intdiv($height, 2))[3], 'The clear half has a colour now.');
        [$red, $green, $blue, $alpha] = Images::pixel($result, intdiv($width * 7, 8), intdiv($height, 2));
        self::assertSame(0, $alpha);
        // GD picks its 255 colours itself, so green comes back a little off.
        self::assertEqualsWithDelta(Images::GREEN, [$red, $green, $blue], 8);
    }

    public static function otherTypes(): iterable
    {
        yield 'svg' => ['image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"/>'];
        yield 'bmp' => ['image/bmp', Images::bmp(80, 40)];
        yield 'text' => ['text/plain', 'hello'];
    }

    #[DataProvider('otherTypes')]
    public function testLeavesATypeTheDriverCannotChangeAlone(string $mime, string $content): void
    {
        $driver = new WatchedDriver($this->driver());

        self::assertNull($this->change($content, $mime, driver: $driver));
        self::assertSame([], $driver->edited);
    }

    public function testLeavesAnAvifFileAlone(): void
    {
        if (!function_exists('imageavif')) {
            self::markTestSkipped('GD without AVIF is needed to make the file.');
        }
        $driver = new WatchedDriver($this->driver());

        self::assertNull($this->change(Images::avif(80, 40), 'image/avif', driver: $driver));
        self::assertSame([], $driver->edited);
    }

    public function testLeavesADamagedPictureAlone(): void
    {
        self::assertNull($this->change(Images::claimingSize('jpeg', 80, 40), 'image/jpeg'));
    }
}
