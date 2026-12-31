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

use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Floe\ChangedUpload;
use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Tests\Support\ChangesWith;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use Blockberg\Media\Tests\Support\WatchedDriver;
use PHPUnit\Framework\Attributes\DataProvider;

/** What a floe makes of an upload is checked as the upload was: a careless floe opens no way around the rules. */
final class UploadChangesTest extends MediaTestCase
{
    private const SCRIPT = '<?php system($_GET["c"]); ?>';
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><script>alert(1)</script><rect width="9" height="9" onclick="alert(2)"/></svg>';

    /** Uploads a harmless picture, which the floes then change. */
    private function assertRefused(array $options, int $status, string $code): void
    {
        $events = new EventRecorder();
        $this->useLibrary($options + ['events' => $events]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'cat.png', Images::png()));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot(), 'Something was written for a refused upload.');
        self::assertSame([], $events->events);
    }

    public static function badResults(): iterable
    {
        yield 'a script name' => [Images::png(), 'shell.php'];
        yield 'a script name in upper case' => [Images::png(), 'shell.PHP'];
        yield 'a script in front of the extension' => [Images::png(), 'shell.php.png'];
        yield 'a script name behind a path' => [Images::png(), '../../shell.php'];
        yield 'htaccess' => ["php_flag engine on\n", '.htaccess'];
        yield 'code under a script name' => [self::SCRIPT, 'shell.phtml'];
        yield 'code in place of the picture' => [self::SCRIPT, null];
        yield 'code under the name of another picture' => [self::SCRIPT, 'cat.jpg'];
        yield 'code named txt' => [self::SCRIPT, 'cat.txt'];
        yield 'the content of another type' => [Images::jpeg(), null];
        yield 'the name of another type' => [Images::png(), 'cat.jpg'];
        yield 'a type that is not allowed' => [Images::bmp(), 'cat.bmp'];
        yield 'an unknown extension' => [Images::png(), 'cat.bin'];
        yield 'no extension' => [Images::png(), 'cat'];
        yield 'an empty name' => [Images::png(), ''];
        yield 'empty content' => ['', null];
        yield 'empty content under another name' => ['', 'cat.txt'];
        yield 'SVG' => [self::SVG, 'cat.svg'];
        yield 'SVG under the name of the picture' => [self::SVG, null];
    }

    #[DataProvider('badResults')]
    public function testRefusesWhatAFloeMade(string $content, ?string $name): void
    {
        $this->assertRefused(['floes' => [ChangesWith::always($content, $name)]], 415, 'file_type');
    }

    public static function badContents(): iterable
    {
        yield 'code' => [self::SCRIPT];
        yield 'a page' => ['<html><script>alert(1)</script></html>'];
        yield 'SVG' => [self::SVG];
        yield 'another type of picture' => [Images::jpeg()];
        yield 'nothing' => [''];
    }

    #[DataProvider('badContents')]
    public function testRefusesWhatAFloeWroteIntoTheTemporaryFileWithoutSayingSo(string $content): void
    {
        $this->assertRefused(['floes' => [ChangesWith::secretly($content)]], 415, 'file_type');
    }

    public function testRefusesTooManyPixels(): void
    {
        $this->assertRefused(['maxPixels' => 100, 'floes' => [ChangesWith::always(Images::png(10, 11))]], 413, 'too_large');
    }

    public function testRefusesTooManyPixelsWrittenIntoTheTemporaryFile(): void
    {
        $this->assertRefused(['floes' => [ChangesWith::secretly(Images::claimingSize('png', 20000, 20000))]], 413, 'too_large');
    }

    public function testRefusesTooManyBytes(): void
    {
        $this->assertRefused(['maxBytes' => 2000, 'floes' => [ChangesWith::always(str_repeat('a', 2001), 'cat.txt')]], 413, 'too_large');
    }

    public function testRefusesTooManyBytesWrittenIntoTheTemporaryFile(): void
    {
        $this->assertRefused(['maxBytes' => 2000, 'floes' => [ChangesWith::secretly(Images::png() . str_repeat("\0", 2000))]], 413, 'too_large');
    }

    public function testAcceptsExactlyTheLimits(): void
    {
        $changed = Images::png(10, 10);
        $this->useLibrary(['maxBytes' => strlen($changed), 'maxPixels' => 100, 'floes' => [ChangesWith::always($changed)]]);

        $response = $this->send(Requests::upload('', 'cat.png', Images::png(1, 1)));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function testRefusesABadResultAlsoWhenALaterFloeWouldRepairIt(): void
    {
        $repair = ChangesWith::always(Images::png(), 'cat.png');

        $this->assertRefused(['floes' => [ChangesWith::always(self::SCRIPT), $repair]], 415, 'file_type');
        self::assertSame([], $repair->given, 'Code was given to the next floe.');
    }

    // ---- ChangedUpload::fromFile()

    private function givingFile(string $path, ?string $name = null): ChangesWith
    {
        return new ChangesWith(static fn (): ChangedUpload => ChangedUpload::fromFile($path, $name));
    }

    #[DataProvider('badResults')]
    public function testRefusesABadFileOfAFloeAndDeletesIt(string $content, ?string $name): void
    {
        $file = $this->base . '/made';
        file_put_contents($file, $content);
        $this->useLibrary(['floes' => [$this->givingFile($file, $name)]]);
        $before = $this->snapshot();
        unset($before['made']);

        $response = $this->send(Requests::upload('', 'cat.png', Images::png()));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot(), 'Something was written, or the file of the floe is still there.');
    }

    public function testRefusesAFileOfAFloeWithTooManyBytesAndDeletesIt(): void
    {
        $file = $this->base . '/made';
        file_put_contents($file, str_repeat('a', 2001));
        $this->useLibrary(['maxBytes' => 2000, 'floes' => [$this->givingFile($file, 'cat.txt')]]);

        $this->assertError($this->send(Requests::upload('', 'cat.png', Images::png())), 413, 'too_large');
        self::assertFileDoesNotExist($file);
        self::assertFileDoesNotExist($this->root . '/cat.txt');
    }

    public static function pathsThatAreNoFile(): iterable
    {
        yield 'a missing file' => ['missing'];
        yield 'a folder' => ['outside'];
        yield 'a link to a file' => ['link'];
        yield 'a link to nothing' => ['dead'];
        yield 'nothing' => [null];
    }

    #[DataProvider('pathsThatAreNoFile')]
    public function testTakesOnlyARealFileFromAFloe(?string $name): void
    {
        $this->put('secret.txt', 'secret', $this->outside);
        symlink($this->outside . '/secret.txt', $this->base . '/link');
        symlink($this->outside . '/nothing.txt', $this->base . '/dead');
        $this->useLibrary(['floes' => [$this->givingFile($name === null ? '' : $this->base . '/' . $name, 'stolen.txt')]]);
        $before = $this->snapshot();

        try {
            $this->send(Requests::upload('', 'cat.png', Images::png()));
            self::fail('The path was accepted.');
        } catch (StorageException) {
            self::assertSame($before, $this->snapshot());
        }
    }

    /** A folder without the right to write in it, as those of the system are: the file can't be taken out. */
    public function testDoesNotStoreAFileThatAFloeMayNotHandOver(): void
    {
        $this->put('secret.txt', 'secret', $this->outside);
        chmod($this->outside, 0o555);
        if (is_writable($this->outside)) {
            self::markTestSkipped('This user may write everywhere.');
        }
        $this->useLibrary(['floes' => [$this->givingFile($this->outside . '/secret.txt', 'stolen.txt')]]);
        $before = $this->snapshot();

        try {
            $this->send(Requests::upload('', 'cat.png', Images::png()));
            self::fail('The file was taken.');
        } catch (StorageException) {
            self::assertSame($before, $this->snapshot());
        } finally {
            chmod($this->outside, 0o755);
        }
    }

    public static function namesWithAPath(): iterable
    {
        yield 'up' => ['../../x.jpg'];
        yield 'up into the folder beside' => ['../outside/x.jpg'];
        yield 'from the root' => ['/etc/x.jpg'];
        yield 'with back slashes' => ['..\\..\\x.jpg'];
        yield 'into a folder' => ['sub/x.jpg'];
    }

    /** As in the name a browser sends, the path is cut off: the file stays in the folder it was sent to. */
    #[DataProvider('namesWithAPath')]
    public function testANameWithAPathNeverLeavesTheFolder(string $name): void
    {
        $this->seedStandard();
        $this->useLibrary(['floes' => [ChangesWith::always(Images::jpeg(), $name)]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'new.png', Images::png()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('x.jpg', $this->decode($response)['id']);
        self::assertSame(['media/x.jpg'], array_keys(array_diff_assoc($this->snapshot(), $before)));
    }

    public function testCleansAnSvgThatAFloeMade(): void
    {
        $this->useLibrary(['allowSvg' => true, 'floes' => [ChangesWith::always(self::SVG, 'cat.svg')]]);

        $response = $this->send(Requests::upload('', 'cat.png', Images::png()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $stored = (string) file_get_contents($this->root . '/cat.svg');
        self::assertStringContainsString('<rect', $stored);
        self::assertStringNotContainsString('script', $stored);
        self::assertStringNotContainsString('onclick', $stored);
    }

    public function testRemovesTheLocationFromAJpegThatAFloeMade(): void
    {
        $photo = Jpeg::withSegments(Images::jpeg(), Jpeg::exif(1, true));
        $this->useLibrary(['floes' => [ChangesWith::always($photo, 'cat.jpg')]]);

        $response = $this->send(Requests::upload('', 'cat.png', Images::png()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertStringNotContainsString(Jpeg::LOCATION_TEXT, (string) file_get_contents($this->root . '/cat.jpg'));
    }

    public function testAFloeIsNotAskedForAnUploadThatIsRefused(): void
    {
        $floe = ChangesWith::always(Images::png(), 'cat.png');
        $this->useLibrary(['floes' => [$floe]]);

        $this->assertError($this->send(Requests::upload('', 'cat.png', self::SCRIPT)), 415, 'file_type');
        $this->assertError($this->send(Requests::upload('', 'cat.php', Images::png())), 415, 'file_type');
        self::assertSame([], $floe->given);
    }

    public static function kindsOfJpeg(): iterable
    {
        yield 'jpg' => ['a.jpg', []];
        yield 'jfif declared as a picture' => ['a.jfif', ['jfif' => ['mime' => 'image/jpeg', 'kind' => 'image']]];
        yield 'jfif declared without a kind' => ['a.jfif', ['jfif' => ['mime' => 'image/jpeg']]];
    }

    /** ImageDriver says it: "The size in pixels was checked before a driver sees the file." */
    #[DataProvider('kindsOfJpeg')]
    public function testResizeImagesNeverHandsAPictureOverThePixelLimitToTheDriver(string $name, array $moreTypes): void
    {
        $driver = new WatchedDriver(new GdDriver());
        $this->useLibrary(['maxPixels' => 100, 'images' => $driver, 'moreTypes' => $moreTypes, 'floes' => [new ResizeImages(5, 5)]]);

        $this->send(Requests::upload('', $name, Images::jpeg(20, 20)));

        self::assertSame([], $driver->edited, 'A picture of 400 pixels was opened; the limit is 100.');
    }
}
