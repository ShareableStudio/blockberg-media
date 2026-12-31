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
use Blockberg\Media\Image\JpegMetadata;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PHP reads a length after every marker and skips that much; a program that draws the picture knows that some markers
 * have no length, and goes on right behind them. A length can hide a second, larger picture from the size check.
 */
final class JpegHiddenPictureTest extends MediaTestCase
{
    /** The small picture that PHP sees, behind a marker whose "length" covers a larger one. */
    private static function hiding(int $marker): string
    {
        $hidden = substr(Images::jpeg(64, 64), 2);
        $visible = substr(Images::jpeg(8, 8), 2);

        return "\xFF\xD8\xFF" . chr($marker) . pack('n', strlen($hidden) + 2) . $hidden . $visible;
    }

    public static function markersWithoutLength(): iterable
    {
        yield 'TEM (01)' => [0x01];
        yield 'reserved (02)' => [0x02];
        yield 'reserved (BF)' => [0xBF];
        foreach (range(0xD0, 0xD7) as $restart) {
            yield sprintf('restart %X', $restart) => [$restart];
        }
        yield 'start of image again (D8)' => [0xD8];
    }

    public function testTheFixtureShowsPhpOnlyTheSmallPicture(): void
    {
        $jpeg = self::hiding(0xD0);

        $size = getimagesizefromstring($jpeg);

        self::assertIsArray($size, 'PHP does not read the fixture, so the tests below would prove nothing.');
        self::assertSame([8, 8], [$size[0], $size[1]]);
    }

    #[DataProvider('markersWithoutLength')]
    public function testCleanRefusesAMarkerWithoutLengthThatHidesAPicture(int $marker): void
    {
        $this->expectException(ImageException::class);

        JpegMetadata::clean(self::hiding($marker));
    }

    #[DataProvider('markersWithoutLength')]
    public function testAnUploadIsRefusedAndNothingIsStored(int $marker): void
    {
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'trick.jpg', self::hiding($marker)));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
        self::assertFileDoesNotExist($this->root . '/trick.jpg');
    }

    public function testAnOrdinaryJpegStillPasses(): void
    {
        $jpeg = Images::jpeg(32, 16);

        $clean = JpegMetadata::clean($jpeg);

        self::assertSame([32, 16], array_slice((array) getimagesizefromstring($clean), 0, 2));
    }

    public function testAJpegWithRestartMarkersInsideThePixelsPassesUnchangedInThePixels(): void
    {
        $jpeg = $this->withRestartMarkers();
        $scan = substr($jpeg, (int) strpos($jpeg, "\xFF\xDA"));

        $clean = JpegMetadata::clean($jpeg);

        self::assertSame([64, 64], array_slice((array) getimagesizefromstring($clean), 0, 2));
        self::assertStringContainsString($scan, $clean, 'The pixels were changed.');
        self::assertStringContainsString("\xFF\xD0", $clean);
    }

    public function testAnUploadOfAJpegWithRestartMarkersIsStoredWithThem(): void
    {
        $jpeg = $this->withRestartMarkers();
        $this->useLibrary();

        $response = $this->send(Requests::upload('', 'restart.jpg', $jpeg));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $stored = (string) file_get_contents($this->root . '/restart.jpg');
        self::assertSame([64, 64], array_slice((array) getimagesizefromstring($stored), 0, 2));
        self::assertStringContainsString("\xFF\xD0", $stored);
        self::assertNotFalse(imagecreatefromstring($stored), 'The stored picture cannot be drawn.');
    }

    /** A real picture that was written with a restart marker after every block of pixels. */
    private function withRestartMarkers(): string
    {
        if (!class_exists(\Imagick::class)) {
            self::markTestSkipped('The imagick extension is needed to write a JPEG with restart markers.');
        }

        $image = new \Imagick();
        $image->newPseudoImage(64, 64, 'gradient:red-blue');
        $image->setImageFormat('jpeg');
        $image->setOption('jpeg:restart-interval', '1');
        $jpeg = $image->getImageBlob();
        $image->clear();

        self::assertStringContainsString("\xFF\xDD", $jpeg, 'The fixture has no restart interval.');
        self::assertStringContainsString("\xFF\xD0", $jpeg, 'The fixture has no restart marker.');

        return $jpeg;
    }
}
