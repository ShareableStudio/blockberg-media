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

namespace Blockberg\Media\Tests\Http;

use Blockberg\Media\Access\CallbackAccess;
use Blockberg\Media\Action\Upload\UploadFromUrl;
use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Exception\ImageException;
use Blockberg\Media\Floe\ChangedUpload;
use Blockberg\Media\Floe\ChangesUploads;
use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Floe\SlugNames;
use Blockberg\Media\Floe\Upload;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\ChangesWith;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Files;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Moving;
use Blockberg\Media\Tests\Support\NamesWith;
use Blockberg\Media\Tests\Support\PhotosAsWebp;
use Blockberg\Media\Tests\Support\Requests;
use Blockberg\Media\Tests\Support\WatchedDriver;
use PHPUnit\Framework\Attributes\DataProvider;

/** Floes that change an upload before it is stored, seen through the API. */
final class UploadChangesTest extends MediaTestCase
{
    /** Sends an upload that has to work, and gives back the answer. */
    private function store(string $name, string $content): array
    {
        $response = $this->send(Requests::upload('', $name, $content));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->decode($response);
    }

    private function stored(string $name): string
    {
        return (string) file_get_contents($this->root . '/' . $name);
    }

    // ---- ChangesUploads

    public function testStoresWhatTheFloeMadeUnderItsName(): void
    {
        $changed = Images::jpeg(6, 5);
        $this->useLibrary(['floes' => [ChangesWith::always($changed, 'dog.jpg')]]);

        $file = $this->store('cat.png', Images::png());

        self::assertSame(['dog.jpg', 'image/jpeg', 6, 5], [$file['id'], $file['mime'], $file['width'], $file['height']]);
        self::assertSame([6, 5], Images::size($this->stored('dog.jpg')));
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    public function testTakesOverAFileThatTheFloeMade(): void
    {
        $file = $this->base . '/made';
        file_put_contents($file, 'from a file');
        $this->useLibrary(['floes' => [new ChangesWith(static fn (): ChangedUpload => ChangedUpload::fromFile($file, 'dog.txt'))]]);

        self::assertSame('dog.txt', $this->store('cat.png', Images::png())['id']);
        self::assertSame('from a file', $this->stored('dog.txt'));
        self::assertFileDoesNotExist($file);
    }

    public function testAFloeMayGiveBackTheTemporaryFileOfTheUploadItself(): void
    {
        $this->useLibrary(['floes' => [new ChangesWith(static fn (Upload $upload): ChangedUpload => ChangedUpload::fromFile($upload->path, 'dog.txt'))]]);

        self::assertSame('dog.txt', $this->store('cat.txt', 'hello')['id']);
        self::assertSame('hello', $this->stored('dog.txt'));
    }

    public function testTheNextFloeGetsTheFileThatTheOneBeforeItMade(): void
    {
        $file = $this->base . '/made';
        file_put_contents($file, 'from a file');
        $next = new ChangesWith(static fn (): ?ChangedUpload => null);
        $this->useLibrary(['floes' => [new ChangesWith(static fn (): ChangedUpload => ChangedUpload::fromFile($file)), $next]]);

        $this->store('cat.txt', 'hello');

        self::assertSame([['name' => 'cat.txt', 'mime' => 'text/plain', 'content' => 'from a file']], $next->given);
    }

    /** Two sizes are compared, because PHP itself needs some memory to look at a file: up to 14 MB, whatever its size. */
    public function testTheMemoryDoesNotGrowWithTheFileOfAFloe(): void
    {
        $this->memoryForAFilmOf(25);
        $small = $this->memoryForAFilmOf(25);
        $large = $this->memoryForAFilmOf(50);

        self::assertLessThan(2 * 1024 * 1024, $large - $small, 'The memory grew with the file.');
    }

    /** The most memory that storing a film of so many megabytes took. */
    private function memoryForAFilmOf(int $megabytes): int
    {
        $bytes = $megabytes * 1024 * 1024;
        $file = $this->base . '/made';
        file_put_contents($file, Files::movie('isom'));
        $handle = fopen($file, 'r+b');
        ftruncate($handle, $bytes);
        fclose($handle);
        $this->useLibrary(['maxBytes' => $bytes, 'floes' => [new ChangesWith(static fn (): ChangedUpload => ChangedUpload::fromFile($file, 'film.mp4'))]]);
        $request = Requests::upload('', 'cat.txt', 'hello');
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $response = $this->send($request);

        $used = memory_get_peak_usage() - $before;
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $stored = $this->root . '/' . $this->decode($response)['id'];
        self::assertSame($bytes, filesize($stored));
        unlink($stored);

        return $used;
    }

    public static function animations(): iterable
    {
        yield 'moving gif' => ['a.gif', Moving::gif(8, 8), true];
        yield 'moving webp' => ['a.webp', Moving::webp(8, 8), true];
        yield 'moving png' => ['a.png', Moving::png(8, 8), true];
        yield 'still gif' => ['a.gif', Moving::stillGif(8, 8), false];
        yield 'still webp' => ['a.webp', Moving::stillWebp(8, 8), false];
        yield 'still png' => ['a.png', Images::png(), false];
        yield 'jpeg' => ['a.jpg', Images::jpeg(), false];
        yield 'text' => ['a.txt', 'hello', false];
    }

    #[DataProvider('animations')]
    public function testTellsAFloeWhetherThePictureMoves(string $name, string $content, bool $moves): void
    {
        $told = null;
        $this->useLibrary(['floes' => [new ChangesWith(static function (Upload $upload) use (&$told): ?ChangedUpload {
            $told = $upload->isAnimated();

            return null;
        })]]);

        $this->store($name, $content);

        self::assertSame($moves, $told);
    }

    public function testKeepsTheNameWhenTheFloeGivesNone(): void
    {
        $changed = Images::png(6, 5);
        $this->useLibrary(['floes' => [ChangesWith::always($changed)]]);

        self::assertSame('cat.png', $this->store('cat.png', Images::png())['id']);
        self::assertSame($changed, $this->stored('cat.png'));
    }

    public static function namesOfOtherFloes(): iterable
    {
        yield 'upper case' => ['Photo.PNG'];
        yield 'as in the shop' => ['50%-off.png'];
        yield 'longer than a cleaned name' => [str_repeat('a', 130) . '.png'];
        yield 'with a percent sign' => ['100%.png'];
    }

    /** "null to keep the name": the name another floe wrote must not depend on whether the content was changed. */
    #[DataProvider('namesOfOtherFloes')]
    public function testKeepsTheNameThatAFloeForNamesWrote(string $name): void
    {
        $names = new NamesWith(static fn (): string => $name);
        $this->useLibrary(['floes' => [$names]]);
        self::assertSame($name, $this->store('cat.png', Images::png())['id']);
        unlink($this->root . '/' . $name);

        $this->useLibrary(['floes' => [$names, ChangesWith::always(Images::png(6, 5))]]);

        self::assertSame($name, $this->store('cat.png', Images::png())['id']);
    }

    public function testStoresTheUploadAsItIsWhenTheFloeGivesNull(): void
    {
        $png = Images::png();
        $floe = new ChangesWith(static fn (): ?ChangedUpload => null);
        $this->useLibrary(['floes' => [$floe]]);

        $this->store('cat.png', $png);

        self::assertSame($png, $this->stored('cat.png'));
        self::assertSame([['name' => 'cat.png', 'mime' => 'image/png', 'content' => $png]], $floe->given);
    }

    public function testSeveralFloesRunInOrderAndEachGetsWhatTheOneBeforeItMade(): void
    {
        $first = ChangesWith::always('one', 'b.txt');
        $second = new ChangesWith(static fn (Upload $upload): ChangedUpload => new ChangedUpload(file_get_contents($upload->path) . ' two', 'c.csv'));
        $third = new ChangesWith(static fn (Upload $upload): ChangedUpload => new ChangedUpload(file_get_contents($upload->path) . ' three'));
        $this->useLibrary(['floes' => [$first, new NamesWith(static fn (string $name): string => $name), $second, $third]]);

        $file = $this->store('a.txt', 'zero');

        self::assertSame(['name' => 'a.txt', 'mime' => 'text/plain', 'content' => 'zero'], $first->given[0]);
        self::assertSame(['name' => 'b.txt', 'mime' => 'text/plain', 'content' => 'one'], $second->given[0]);
        self::assertSame(['name' => 'c.csv', 'mime' => 'text/csv', 'content' => 'one two'], $third->given[0]);
        self::assertSame('c.csv', $file['id']);
        self::assertSame('one two three', $this->stored('c.csv'));
    }

    public function testTheFloesForNamesHaveRunAlready(): void
    {
        $floe = new ChangesWith(static fn (): ?ChangedUpload => null);
        $this->useLibrary(['floes' => [$floe, new SlugNames()]]);

        $this->store('Ảnh Đẹp.PNG', Images::png());

        self::assertSame('anh-dep.png', $floe->given[0]['name']);
    }

    public function testGivesTheNextFreeNameWhenTheNewOneIsTaken(): void
    {
        $this->put('dog.txt', 'old');
        $this->useLibrary(['floes' => [ChangesWith::always('new', 'dog.txt')]]);

        $file = $this->store('cat.png', Images::png());

        self::assertSame('dog-2.txt', $file['id']);
        self::assertSame(['old', 'new'], [$this->stored('dog.txt'), $this->stored('dog-2.txt')]);
    }

    public function testTheOldNameMayBeTakenWhenTheNewOneIsFree(): void
    {
        $this->put('cat.png', Images::png(3, 3));
        $this->useLibrary(['floes' => [ChangesWith::always('new', 'cat.txt')]]);

        self::assertSame('cat.txt', $this->store('cat.png', Images::png())['id']);
    }

    public function testTheEventCarriesTheFileThatWasStored(): void
    {
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events, 'floes' => [new PhotosAsWebp(), new ResizeImages(40, 30)]]);

        $this->store('cat.jpg', Images::jpeg(80, 40));

        $uploaded = $events->of(FileUploaded::class);
        self::assertCount(1, $uploaded);
        $file = $uploaded[0]->file;
        self::assertSame(['cat.webp', 'image/webp', 40, 20], [$file->path->value, $file->mime, $file->width, $file->height]);
        self::assertSame(strlen($this->stored('cat.webp')), $file->size);
    }

    public function testTheExampleOfTheDocsStoresPhotosAsWebp(): void
    {
        $this->useLibrary(['floes' => [new PhotosAsWebp()]]);

        $photo = $this->store('cat.jpg', Images::quarters(80, 40, 'jpeg'));
        $drawing = $this->store('dog.png', Images::png());

        self::assertSame(['cat.webp', 'dog.png'], [$photo['id'], $drawing['id']]);
        self::assertSame('RG/BY', Images::layout($this->stored('cat.webp')));
    }

    public function testAnExceptionOfTheDriverThatAFloeLetsThroughRefusesTheUpload(): void
    {
        $this->useLibrary(['images' => new WatchedDriver(new GdDriver(), new ImageException('damaged')), 'floes' => [new PhotosAsWebp()]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'cat.jpg', Images::jpeg()));

        $this->assertError($response, 422, 'image');
        self::assertSame($before, $this->snapshot());
    }

    // ---- ResizeImages

    public function testMakesAnUploadSmaller(): void
    {
        $this->useLibrary(['floes' => [new ResizeImages(40, 30)]]);

        $file = $this->store('cat.png', Images::quarters(80, 40));

        self::assertSame(['cat.png', 40, 20], [$file['id'], $file['width'], $file['height']]);
        self::assertSame([40, 20], Images::size($this->stored('cat.png')));
        self::assertSame('RG/BY', Images::layout($this->stored('cat.png')));
    }

    public function testMakesAPictureFromAnAddressSmaller(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png(80, 40)]]);
        $services = $this->services(['allowUrl' => true, 'floes' => [new ResizeImages(40, 30)]], $fetcher, new UrlGuard(static fn (): array => ['93.184.216.34']));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        $file = $runner->run(new UploadFromUrl(StoragePath::root(), 'http://example.com/cat.png'));

        self::assertSame(['cat.png', 40, 20], [$file->path->value, $file->width, $file->height]);
        self::assertSame([40, 20], Images::size($this->stored('cat.png')));
    }

    public function testDoesNotApplyWhenAPictureIsEdited(): void
    {
        $this->put('cat.png', Images::png(80, 40));
        $this->useLibrary(['floes' => [new ResizeImages(40, 30)]]);

        $response = $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([40, 80], Images::size($this->stored('cat.png')));
    }

    public function testLeavesTheFilesThatAreThereAlone(): void
    {
        $large = Images::png(80, 40);
        $this->put('cat.png', $large);
        mkdir($this->root . '/sub');
        $this->useLibrary(['floes' => [new ResizeImages(40, 30)]]);

        $this->send(Requests::get('items', ['folder' => '']));
        $copy = $this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => 'sub']));
        $rename = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));

        self::assertSame([200, 200], [$copy->getStatusCode(), $rename->getStatusCode()]);
        self::assertSame([$large, $large], [$this->stored('dog.png'), $this->stored('sub/cat.png')]);
    }

    public static function unchanged(): iterable
    {
        yield 'moving gif' => ['a.gif', Moving::gif(80, 40)];
        yield 'moving webp' => ['a.webp', Moving::webp(80, 40)];
        yield 'moving webp with a colour profile' => ['a.webp', Moving::webp(80, 40, 5001)];
        yield 'moving png' => ['a.png', Moving::png(80, 40)];
        yield 'bmp' => ['a.bmp', Images::bmp(80, 40)];
        yield 'png that fits' => ['a.png', Images::png(40, 30)];
        yield 'text' => ['a.txt', 'hello'];
    }

    #[DataProvider('unchanged')]
    public function testStoresTheVeryBytesOfWhatItDoesNotChange(string $name, string $content): void
    {
        $this->useLibrary(['moreTypes' => ['bmp'], 'floes' => [new ResizeImages(40, 30)]]);

        $this->store($name, $content);

        self::assertSame($content, $this->stored($name));
    }

    public function testStoresTheVeryBytesOfAnAvifFile(): void
    {
        if (!function_exists('imageavif')) {
            self::markTestSkipped('GD without AVIF is needed to make the file.');
        }
        $avif = Images::avif(80, 40);
        $this->useLibrary(['floes' => [new ResizeImages(40, 30)]]);

        $this->store('a.avif', $avif);

        self::assertSame($avif, $this->stored('a.avif'));
    }

    public function testStoresAnSvgAsWithoutTheFloe(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"><rect width="900" height="900"/></svg>';
        $this->useLibrary(['allowSvg' => true]);
        $this->store('without.svg', $svg);

        $this->useLibrary(['allowSvg' => true, 'floes' => [new ResizeImages(40, 30)]]);
        $this->store('with.svg', $svg);

        self::assertSame($this->stored('without.svg'), $this->stored('with.svg'));
    }

    public function testStoresThePictureAsItIsWhenTheDriverFails(): void
    {
        $png = Images::png(80, 40);
        $driver = new WatchedDriver(new GdDriver(), new ImageException('damaged'));
        $this->useLibrary(['images' => $driver, 'floes' => [new ResizeImages(40, 30)]]);

        $this->store('cat.png', $png);

        self::assertSame(['image/png'], $driver->edited);
        self::assertSame($png, $this->stored('cat.png'));
    }

    /** `maxBytes` counts for the file that is sent. A picture of few colours has more bytes when it is made smaller. */
    public function testDoesNotRefuseAnUploadBecauseItsSmallerPictureHasMoreBytes(): void
    {
        $png = Images::dots(200, 200);
        $this->useLibrary(['maxBytes' => strlen($png), 'floes' => [new ResizeImages(190, 190)]]);

        $response = $this->send(Requests::upload('', 'dots.png', $png));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($png, $this->stored('dots.png'));
    }

    public function testAFloeGetsTheDriverOfTheSettings(): void
    {
        $driver = new WatchedDriver(new GdDriver());
        $seen = null;
        $this->useLibrary(['images' => $driver, 'floes' => [new class ($seen) implements ChangesUploads {
            public function __construct(private mixed &$seen)
            {
            }

            public function changeUpload(Upload $upload, ?ImageDriver $images): ?ChangedUpload
            {
                $this->seen = $images;

                return null;
            }
        }]]);

        $this->store('cat.png', Images::png());

        self::assertSame($driver, $seen);
    }

    // ---- moving pictures and the editor

    public static function movingFiles(): iterable
    {
        yield 'gif' => ['a.gif', Moving::gif(8, 8)];
        yield 'webp' => ['a.webp', Moving::webp(8, 8)];
        yield 'webp with a colour profile' => ['a.webp', Moving::webp(8, 8, 3000)];
        yield 'png' => ['a.png', Moving::png(8, 8)];
    }

    #[DataProvider('movingFiles')]
    public function testRefusesToEditAMovingPicture(string $name, string $content): void
    {
        $this->put($name, $content);
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('image/edit', ['path' => $name, 'rotate' => '90']));

        $this->assertError($response, 422, 'image');
        self::assertStringContainsString('moving', $this->decode($response)['error']);
        self::assertSame($before, $this->snapshot());
    }
}
