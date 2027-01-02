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

use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;

final class UploadRoutesTest extends MediaTestCase
{
    public function testStoresAnUploadedPictureAndAnswersWithTheFile(): void
    {
        $png = Images::png(12, 7);
        $this->useLibrary();

        $response = $this->send(Requests::upload('', 'cat.png', $png));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $file = $this->decode($response);
        self::assertSame(
            ['id', 'url', 'alt', 'width', 'height', 'mime', 'name', 'size', 'caption', 'type', 'modified'],
            array_keys($file),
        );
        self::assertSame(['cat.png', '/uploads/cat.png', 'cat.png', 'image/png', 'image'], [$file['id'], $file['url'], $file['name'], $file['mime'], $file['type']]);
        self::assertSame([12, 7, strlen($png)], [$file['width'], $file['height'], $file['size']]);
        self::assertSame($png, file_get_contents($this->root . '/cat.png'));
    }

    public function testStoresInASubfolder(): void
    {
        mkdir($this->root . '/sub');
        $this->useLibrary();

        $file = $this->decode($this->send(Requests::upload('sub', 'cat.png', Images::png())));

        self::assertSame('sub/cat.png', $file['id']);
        self::assertFileExists($this->root . '/sub/cat.png');
    }

    public function testGivesTheNextFreeNameInsteadOfReplacing(): void
    {
        $this->useLibrary();

        $first = $this->decode($this->send(Requests::upload('', 'cat.png', Images::png(4, 4))));
        $second = $this->decode($this->send(Requests::upload('', 'cat.png', Images::png(5, 5))));
        $third = $this->decode($this->send(Requests::upload('', 'cat.png', Images::png(6, 6))));

        self::assertSame(['cat.png', 'cat-2.png', 'cat-3.png'], [$first['id'], $second['id'], $third['id']]);
        self::assertSame([4, 5, 6], array_map(static fn (string $name): int => getimagesize($name)[0], [
            $this->root . '/cat.png', $this->root . '/cat-2.png', $this->root . '/cat-3.png',
        ]));
    }

    public function testKeepsASpacedVietnameseNameWhenSlugsAreOff(): void
    {
        $this->useLibrary();

        $file = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp 1.JPG', Images::jpeg())));

        self::assertSame('Ảnh Đẹp 1.jpg', $file['id']);
        self::assertFileExists($this->root . '/Ảnh Đẹp 1.jpg');
    }

    public static function awkwardNames(): iterable
    {
        yield 'a path in front' => ['../../etc/cat.png', 'cat.png'];
        yield 'a windows path' => ['C:\\pics\\cat.png', 'cat.png'];
        yield 'a hidden name' => ['.cat.png', 'cat.png'];
        yield 'colons and stars' => ['a:b*c.png', 'a-b-c.png'];
        yield 'no name at all' => ['.png', 'file.png'];
        yield 'upper case extension' => ['CAT.PNG', 'CAT.png'];
        yield 'spaces around' => ['  cat  .png', 'cat.png'];
    }

    #[DataProvider('awkwardNames')]
    public function testCleansTheNameTheBrowserSent(string $sent, string $stored): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::upload('', $sent, Images::png()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($stored, $this->decode($response)['id']);
    }

    public function testUploadsIntoAMissingFolderIsNotFound(): void
    {
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('missing', 'cat.png', Images::png()));

        $this->assertError($response, 404, 'not_found');
        self::assertSame($before, $this->snapshot());
    }

    public function testAFileAsTheFolderIsNotFound(): void
    {
        $this->put('a.txt', 'x');
        $this->useLibrary();

        $this->assertError($this->send(Requests::upload('a.txt', 'cat.png', Images::png())), 404, 'not_found');
    }

    public function testRefusesAFileOverTheLimitAndStoresNothing(): void
    {
        $png = Images::png(30, 30);
        $this->useLibrary(['maxBytes' => strlen($png) - 1]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'cat.png', $png));

        $this->assertError($response, 413, 'too_large');
        self::assertSame($before, $this->snapshot());
    }

    public function testAcceptsAFileExactlyAtTheLimit(): void
    {
        $png = Images::png(30, 30);
        $this->useLibrary(['maxBytes' => strlen($png)]);

        self::assertSame(200, $this->send(Requests::upload('', 'cat.png', $png))->getStatusCode());
    }

    public static function uploadErrors(): iterable
    {
        yield 'bigger than the server accepts' => [UPLOAD_ERR_INI_SIZE, 413, 'too_large'];
        yield 'bigger than the form said' => [UPLOAD_ERR_FORM_SIZE, 413, 'too_large'];
        yield 'only part arrived' => [UPLOAD_ERR_PARTIAL, 422, 'invalid_input'];
        yield 'nothing arrived' => [UPLOAD_ERR_NO_FILE, 422, 'invalid_input'];
        yield 'no temporary folder' => [UPLOAD_ERR_NO_TMP_DIR, 422, 'invalid_input'];
        yield 'could not write' => [UPLOAD_ERR_CANT_WRITE, 422, 'invalid_input'];
    }

    #[DataProvider('uploadErrors')]
    public function testSaysWhatWentWrongWithTheTransfer(int $error, int $status, string $code): void
    {
        $this->useLibrary();
        $before = $this->snapshot();
        $file = new UploadedFile(Stream::create(''), 0, $error, 'cat.png');

        $response = $this->send(Requests::post('upload', ['folder' => ''])->withUploadedFiles(['file' => $file]));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot());
    }

    public function testAnUploadWithoutAClientNameGetsAGenericOne(): void
    {
        $this->useLibrary();
        $file = new UploadedFile(Stream::create(Images::png()), 10, UPLOAD_ERR_OK, null);

        $response = $this->send(Requests::post('upload', ['folder' => ''])->withUploadedFiles(['file' => $file]));

        $this->assertError($response, 415, 'file_type');
    }

    public function testTellsAnOversizedBodyThatPhpThrewAwayFromAMissingFile(): void
    {
        $this->useLibrary();
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));
        self::assertGreaterThan(0, $limit, 'The test needs a post_max_size.');
        $request = new \Nyholm\Psr7\ServerRequest('POST', '/media.php', ['X-CSRF-Token' => \Blockberg\Media\Tests\Support\ArrayCsrf::TOKEN], null, '1.1', ['CONTENT_LENGTH' => (string) ($limit + 1)]);
        $request = $request->withQueryParams(['r' => 'upload'])->withParsedBody([]);

        $this->assertError($this->send($request), 413, 'too_large');
    }

    public function testDispatchesAnEventForAnUpload(): void
    {
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);

        $this->send(Requests::upload('', 'cat.png', Images::png()));

        $uploaded = $events->of(FileUploaded::class);
        self::assertCount(1, $uploaded);
        self::assertSame('cat.png', $uploaded[0]->file->path->value);
    }

    public function testDispatchesNothingForARefusedUpload(): void
    {
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);

        $this->send(Requests::upload('', 'cat.php', '<?php'));

        self::assertSame([], $events->events);
    }

    public function testUploadFromAnAddressIsRefusedForAPrivateAddressWhenItIsOn(): void
    {
        $this->useLibrary(['allowUrl' => true]);
        $before = $this->snapshot();

        foreach (['http://127.0.0.1/a.png', 'http://169.254.169.254/latest/', 'ftp://example.com/a.png', '', 'http://localhost/a.png'] as $url) {
            $response = $this->send(Requests::post('upload-url', ['folder' => '', 'url' => $url]));
            $this->assertError($response, 422, 'url_refused');
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testUploadFromAnAddressNeedsAnExistingFolderWhenTheAddressIsFine(): void
    {
        $this->useLibrary(['allowUrl' => true]);

        $response = $this->send(Requests::post('upload-url', ['folder' => '../outside', 'url' => 'http://127.0.0.1/a.png']));

        $this->assertError($response, 422, 'invalid_path');
    }

    public function testAnUploadDoesNotGetTheTextsOfADeletedFileWithItsName(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('dog.png', Images::png());
        $this->useLibrary();
        foreach (['cat.png' => 'Old cat', 'dog.png' => 'A dog'] as $path => $alt) {
            $this->send(Requests::post('details', ['path' => $path, 'alt' => $alt, 'caption' => 'On a sofa']));
        }
        unlink($this->root . '/cat.png');

        $file = $this->decode($this->send(Requests::upload('', 'cat.png', Images::png(6, 6))));

        self::assertSame(['cat.png', '', ''], [$file['id'], $file['alt'], $file['caption']]);
        $listed = array_column($this->decode($this->send(Requests::get('items', ['folder' => ''])))['files'], null, 'id');
        self::assertSame(['', ''], [$listed['cat.png']['alt'], $listed['cat.png']['caption']]);
        self::assertSame(['A dog', 'On a sofa'], [$listed['dog.png']['alt'], $listed['dog.png']['caption']]);
    }

    public function testAnUploadBesideAFileOfItsNameLeavesTheTextsOfThatFile(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => '']));

        $file = $this->decode($this->send(Requests::upload('', 'cat.png', Images::png(6, 6))));

        self::assertSame(['cat-2.png', ''], [$file['id'], $file['alt']]);
        $listed = array_column($this->decode($this->send(Requests::get('items', ['folder' => ''])))['files'], 'alt', 'id');
        self::assertSame('A cat', $listed['cat.png']);
    }
}
