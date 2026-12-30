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
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;

final class JpegPrivacyTest extends MediaTestCase
{
    private const PROFILE = 'FAKE-COLOUR-PROFILE-0123456789';

    private function stored(string $jpeg, string $name = 'photo.jpg'): string
    {
        $this->useLibrary();
        $response = $this->send(Requests::upload('', $name, $jpeg));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return (string) file_get_contents($this->root . '/' . $name);
    }

    private function exif(string $jpeg): array
    {
        return (array) @exif_read_data('data://image/jpeg;base64,' . base64_encode($jpeg), null, true);
    }

    public function testTheFixtureReallyCarriesALocation(): void
    {
        $jpeg = Jpeg::withSegments(Images::jpeg(), Jpeg::exif(6, true));

        $exif = $this->exif($jpeg);

        self::assertArrayHasKey('GPS', $exif, 'The test file carries no GPS data, so the tests below would prove nothing.');
        self::assertSame('N', $exif['GPS']['GPSLatitudeRef']);
        self::assertSame(6, $exif['IFD0']['Orientation']);
    }

    public function testRemovesTheLocationFromAnUploadedJpeg(): void
    {
        $stored = $this->stored(Jpeg::withSegments(Images::jpeg(), Jpeg::exif(1, true)));

        self::assertStringNotContainsString('GPS', implode(',', array_keys($this->exif($stored))));
        self::assertStringNotContainsString('SecretCam', $stored);
        self::assertStringNotContainsString('10.762622', $stored);
        self::assertStringNotContainsString('Exif', $stored);
    }

    public function testRemovesXmpIptcAndComments(): void
    {
        $stored = $this->stored(Jpeg::withSegments(
            Images::jpeg(),
            Jpeg::xmp('<gps>10.76,106.66</gps><photographer>Jane Roe</photographer>'),
            Jpeg::iptc('Jane Roe, Ho Chi Minh City'),
            Jpeg::comment('shot at my home address'),
        ));

        self::assertStringNotContainsString('xmpmeta', $stored);
        self::assertStringNotContainsString('adobe', $stored);
        self::assertStringNotContainsString('Jane Roe', $stored);
        self::assertStringNotContainsString('Photoshop', $stored);
        self::assertStringNotContainsString('home address', $stored);
    }

    public function testKeepsTheOrientationWhenItRemovesTheLocation(): void
    {
        $stored = $this->stored(Jpeg::withSegments(Images::jpeg(16, 8), Jpeg::exif(6, true)));

        $exif = $this->exif($stored);

        self::assertSame(6, $exif['IFD0']['Orientation']);
        self::assertArrayNotHasKey('GPS', $exif);
        self::assertArrayNotHasKey('ImageDescription', $exif['IFD0']);
        self::assertSame(6, \Blockberg\Media\Image\JpegMetadata::orientation($stored));
    }

    public function testKeepsTheColourProfile(): void
    {
        $stored = $this->stored(Jpeg::withSegments(Images::jpeg(), Jpeg::icc(self::PROFILE), Jpeg::comment('drop me')));

        self::assertStringContainsString("ICC_PROFILE\0", $stored);
        self::assertStringContainsString(self::PROFILE, $stored);
        self::assertStringNotContainsString('drop me', $stored);
    }

    public function testWritesNoExifWhenThereWasNoOrientation(): void
    {
        $stored = $this->stored(Jpeg::withSegments(Images::jpeg(), Jpeg::exif(1, true)));

        self::assertStringNotContainsString("Exif\0\0", $stored);
        self::assertSame(1, \Blockberg\Media\Image\JpegMetadata::orientation($stored));
    }

    public function testTheCleanedPictureStillDecodesWithTheSameSize(): void
    {
        $original = Images::quarters(48, 32, 'jpeg');
        $stored = $this->stored(Jpeg::withSegments($original, Jpeg::exif(3, true), Jpeg::xmp('x'), Jpeg::icc(self::PROFILE)));

        self::assertSame([48, 32], Images::size($stored));
        self::assertSame('RG/BY', Images::layout($stored));
        self::assertSame(Images::layout($original), Images::layout($stored));
    }

    public function testRemovesDataAfterTheEndOfThePicture(): void
    {
        $stored = $this->stored(Images::jpeg() . '<?php system($_GET["c"]); ?>' . str_repeat('SECRET', 50));

        self::assertStringEndsWith("\xFF\xD9", $stored);
        self::assertStringNotContainsString('<?php', $stored);
        self::assertStringNotContainsString('SECRET', $stored);
        self::assertSame([8, 8], Images::size($stored));
    }

    public function testRemovesAnArchiveAppendedToAJpeg(): void
    {
        $archive = "PK\x03\x04" . str_repeat('Z', 200);

        $stored = $this->stored(Images::jpeg() . $archive);

        self::assertStringNotContainsString('PK', $stored);
    }

    public function testRemovesTheLocationFromAnUpperCaseJpegExtensionToo(): void
    {
        $this->useLibrary();
        $jpeg = Jpeg::withSegments(Images::jpeg(), Jpeg::exif(1, true));

        $response = $this->send(Requests::upload('', 'UPPER.JPEG', $jpeg));

        $name = $this->decode($response)['id'];
        self::assertSame('UPPER.jpeg', $name);
        self::assertStringNotContainsString('SecretCam', (string) file_get_contents($this->root . '/' . $name));
    }

    public function testRefusesAJpegWhoseSegmentsAreDamagedInsteadOfKeepingTheLocation(): void
    {
        $jpeg = Images::jpeg();
        $damaged = substr($jpeg, 0, 20) . "\xFF\xE1\xFF\xF0" . 'Exif-SecretCam' . substr($jpeg, 20);
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'damaged.jpg', $damaged));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        self::assertLessThan(500, $response->getStatusCode());
        self::assertSame($before, $this->snapshot(), 'A file that could not be cleaned was stored.');
    }
}
