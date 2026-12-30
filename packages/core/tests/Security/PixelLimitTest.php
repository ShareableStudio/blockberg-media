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

use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class PixelLimitTest extends MediaTestCase
{
    public static function hugePictures(): iterable
    {
        yield 'png' => ['png', 20000, 20000];
        yield 'gif' => ['gif', 65535, 65535];
        yield 'jpeg' => ['jpeg', 30000, 30000];
        yield 'png that is wide and low' => ['png', 2_000_000, 30];
    }

    /** The picture has no pixel data at all: refusing it with "too large" shows that only the header was read. */
    #[DataProvider('hugePictures')]
    public function testRefusesAPictureOverTheLimitBeforeDecodingIt(string $format, int $width, int $height): void
    {
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'big.' . ($format === 'jpeg' ? 'jpg' : $format), Images::claimingSize($format, $width, $height)));

        $this->assertError($response, 413, 'too_large');
        self::assertSame($before, $this->snapshot());
    }

    public function testRefusesToEditAHugePictureThatWasPutInTheFolderDirectly(): void
    {
        $big = Images::claimingSize('png', 20000, 20000);
        $this->put('big.png', $big);
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('image/edit', ['path' => 'big.png', 'rotate' => '90']));

        $this->assertError($response, 413, 'too_large');
        self::assertSame($before, $this->snapshot());
        self::assertSame($big, file_get_contents($this->root . '/big.png'));
    }

    public function testRefusesAThumbnailOfAHugePictureThatWasPutInTheFolderDirectly(): void
    {
        $this->put('big.jpg', Images::claimingSize('jpeg', 30000, 30000));
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::get('thumbnail', ['path' => 'big.jpg', 'size' => '160']));

        $this->assertError($response, 413, 'too_large');
        // Looking for a cached thumbnail makes the closed data folder; nothing else may appear.
        $new = array_diff_key($this->snapshot(), $before);
        unset($new['media/.blockberg'], $new['media/.blockberg/.htaccess']);
        self::assertSame([], $new, 'A thumbnail or a data file was written.');
    }

    public function testStillListsTheHugePictureWithoutOpeningIt(): void
    {
        $this->put('big.gif', Images::claimingSize('gif', 65535, 65535));
        $this->useLibrary();

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));

        self::assertSame(['big.gif'], array_column($items['files'], 'name'));
        self::assertSame(65535, $items['files'][0]['width']);
    }

    public function testAllowsAPictureExactlyAtTheLimitAndRefusesOnePixelMore(): void
    {
        $this->useLibrary(['maxPixels' => 100]);

        $atLimit = $this->send(Requests::upload('', 'ten.png', Images::png(10, 10)));
        $over = $this->send(Requests::upload('', 'eleven.png', Images::png(10, 11)));

        self::assertSame(200, $atLimit->getStatusCode(), (string) $atLimit->getBody());
        $this->assertError($over, 413, 'too_large');
        self::assertFileDoesNotExist($this->root . '/eleven.png');
    }

    public function testTheLimitAlsoAppliesToAFileEditedAfterTheLimitWasLowered(): void
    {
        $this->put('cat.png', Images::png(20, 20));
        $this->useLibrary(['maxPixels' => 100]);

        $edit = $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));
        $thumbnail = $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));

        $this->assertError($edit, 413, 'too_large');
        $this->assertError($thumbnail, 413, 'too_large');
    }

    public function testRefusesAPictureWhoseHeaderCannotBeRead(): void
    {
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'broken.png', "\x89PNG\r\n\x1a\n" . str_repeat("\x00", 40)));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }
}
