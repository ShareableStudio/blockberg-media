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

use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Moving;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class BrowseRoutesTest extends MediaTestCase
{
    private function items(array $query = []): array
    {
        $response = $this->send(Requests::get('items', $query + ['folder' => '']));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->decode($response);
    }

    private function names(array $answer): array
    {
        return array_column($answer['files'], 'name');
    }

    // ---- config

    public function testConfigGivesTheTypesTheLimitsAndTheToken(): void
    {
        $this->useLibrary();

        $config = $this->decode($this->send(Requests::get('config')));

        $keys = array_keys($config);
        sort($keys);
        self::assertSame(['csrfToken', 'editable', 'maxBytes', 'slugNames', 'types', 'uploadFromUrl'], $keys);
        self::assertSame(['jpg', 'jpeg'], array_slice($config['types']['image'], 0, 2));
        self::assertContains('pdf', $config['types']['document']);
        self::assertContains('mp4', $config['types']['video']);
        self::assertContains('mp3', $config['types']['audio']);
        self::assertNotContains('svg', $config['types']['image']);
        self::assertFalse($config['uploadFromUrl']);
        self::assertFalse($config['slugNames']);
        self::assertContains('image/jpeg', $config['editable']);
        self::assertContains('image/png', $config['editable']);
        self::assertNotContains('image/svg+xml', $config['editable']);
    }

    public function testConfigShowsSvgOnlyWhenItIsAllowed(): void
    {
        $this->useLibrary(['allowSvg' => true]);

        $config = $this->decode($this->send(Requests::get('config')));

        self::assertContains('svg', $config['types']['image']);
        self::assertNotContains('image/svg+xml', $config['editable']);
    }

    public function testConfigListsOnlyTheTypesThatWereChosen(): void
    {
        $this->useLibrary(['extensions' => ['png', 'pdf']]);

        $config = $this->decode($this->send(Requests::get('config')));

        self::assertSame(['image' => ['png'], 'document' => ['pdf']], $config['types']);
        self::assertSame(['image/png'], $config['editable']);
    }

    public function testConfigShowsTheSettingsThatWereTurnedOn(): void
    {
        $this->useLibrary(['allowUrl' => true, 'slugNames' => true]);

        $config = $this->decode($this->send(Requests::get('config')));

        self::assertTrue($config['uploadFromUrl']);
        self::assertTrue($config['slugNames']);
    }

    public function testConfigGivesTheSmallerOfTheLimitAndWhatPhpAccepts(): void
    {
        $this->useLibrary(['maxBytes' => 1234]);

        self::assertSame(1234, $this->decode($this->send(Requests::get('config')))['maxBytes']);
    }

    public function testConfigNeverPromisesMoreThanPhpAccepts(): void
    {
        $this->useLibrary(['maxBytes' => PHP_INT_MAX]);
        $limits = array_filter([
            ini_parse_quantity((string) ini_get('upload_max_filesize')),
            ini_parse_quantity((string) ini_get('post_max_size')),
        ], static fn (int $limit): bool => $limit > 0);

        $maxBytes = $this->decode($this->send(Requests::get('config')))['maxBytes'];

        self::assertSame($limits === [] ? PHP_INT_MAX : min($limits), $maxBytes);
    }

    // ---- items

    public function testListsFilesWithTheShapeOfTheDocs(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $this->put('notes.txt', 'hello');
        mkdir($this->root . '/sub');
        $this->useLibrary();

        $answer = $this->items();

        self::assertSame(['folder', 'can', 'folders', 'files', 'total', 'page', 'pages'], array_keys($answer));
        self::assertSame('', $answer['folder']);
        self::assertSame(1, $answer['page']);
        self::assertSame(1, $answer['pages']);
        self::assertSame(2, $answer['total']);
        self::assertSame(['sub'], array_column($answer['folders'], 'name'));
        self::assertSame(['id', 'name', 'modified'], array_keys($answer['folders'][0]));
        $cat = $answer['files'][0];
        self::assertSame(['id', 'url', 'alt', 'width', 'height', 'mime', 'name', 'size', 'caption', 'type', 'modified'], array_keys($cat));
        self::assertSame('cat.png', $cat['id']);
        self::assertSame('/uploads/cat.png', $cat['url']);
        self::assertSame([8, 4], [$cat['width'], $cat['height']]);
        self::assertSame('image/png', $cat['mime']);
        self::assertSame('image', $cat['type']);
        self::assertSame(strlen(Images::png(8, 4)), $cat['size']);
        self::assertIsInt($cat['modified']);
        $notes = $answer['files'][1];
        self::assertNull($notes['width']);
        self::assertNull($notes['height']);
        self::assertSame(['text/plain', 'document'], [$notes['mime'], $notes['type']]);
    }

    public function testTheUrlIsEncodedPerPartAndUsesTheConfiguredAddress(): void
    {
        $this->put('Tiếng Việt/ảnh đẹp #1.png', Images::png());
        $this->useLibrary(['url' => 'https://cdn.example.com/media/']);

        $file = $this->items(['folder' => 'Tiếng Việt'])['files'][0];

        self::assertSame('Tiếng Việt/ảnh đẹp #1.png', $file['id']);
        self::assertSame('https://cdn.example.com/media/Ti%E1%BA%BFng%20Vi%E1%BB%87t/%E1%BA%A3nh%20%C4%91%E1%BA%B9p%20%231.png', $file['url']);
    }

    public function testReportsThePermissionsOfTheFolder(): void
    {
        $this->useLibrary(['access' => static fn (\Blockberg\Media\Access\Permission $permission): bool => in_array($permission->name, ['View', 'Upload'], true)]);

        self::assertSame(['View', 'Upload'], $this->items()['can']);
    }

    public function testReportsTheSizeOfAPictureAsItIsShown(): void
    {
        $this->put('turned.jpg', Jpeg::withSegments(Images::jpeg(16, 8), Jpeg::exif(6)));
        $this->useLibrary();

        $file = $this->items()['files'][0];

        self::assertSame([8, 16], [$file['width'], $file['height']]);
    }

    public static function picturesWithExif(): iterable
    {
        yield 'png, turned by browsers' => ['a.png', Moving::turnedPng(80, 40, Jpeg::tiff(6)), [40, 80], 'BR/YG'];
        yield 'png that says so behind the pixels' => ['a.png', Moving::turnedPng(80, 40, Jpeg::tiff(6), true), [80, 40], 'RG/BY'];
        yield 'webp' => ['a.webp', Moving::turnedWebp(80, 40, Jpeg::tiff(6)), [80, 40], 'RG/BY'];
    }

    #[DataProvider('picturesWithExif')]
    public function testTheSizeAndTheThumbnailAreThoseThatBrowsersShow(string $name, string $content, array $size, string $layout): void
    {
        $this->put($name, $content);
        $this->useLibrary();

        $file = $this->items()['files'][0];
        $thumbnail = (string) $this->send(Requests::get('thumbnail', ['path' => $name, 'size' => '160']))->getBody();

        self::assertSame($size, [$file['width'], $file['height']]);
        self::assertSame($size, Images::size($thumbnail));
        self::assertSame($layout, Images::layout($thumbnail));
    }

    public function testAMissingFolderIsNotFoundAndAFileIsNotAFolder(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $this->assertError($this->send(Requests::get('items', ['folder' => 'missing'])), 404, 'not_found');
        $this->assertError($this->send(Requests::get('items', ['folder' => 'cat.png'])), 404, 'not_found');
        $this->assertError($this->send(Requests::get('folders', ['folder' => 'missing'])), 404, 'not_found');
    }

    public function testSortsNamesNaturallyAndIgnoringCase(): void
    {
        foreach (['b.txt', 'A10.txt', 'a2.txt', 'a1.txt', 'B.txt'] as $name) {
            $this->put($name, 'x');
        }
        $this->useLibrary();

        self::assertSame(['a1.txt', 'a2.txt', 'A10.txt', 'B.txt', 'b.txt'], $this->names($this->items()));
        self::assertSame(['b.txt', 'B.txt', 'A10.txt', 'a2.txt', 'a1.txt'], $this->names($this->items(['descending' => '1'])));
    }

    public function testSortsBySizeAndByModifiedTime(): void
    {
        $this->put('big.txt', str_repeat('x', 300));
        $this->put('small.txt', 'x');
        $this->put('middle.txt', str_repeat('x', 30));
        touch($this->root . '/big.txt', 1_000);
        touch($this->root . '/small.txt', 3_000);
        touch($this->root . '/middle.txt', 2_000);
        $this->useLibrary();

        self::assertSame(['small.txt', 'middle.txt', 'big.txt'], $this->names($this->items(['sort' => 'size'])));
        self::assertSame(['big.txt', 'middle.txt', 'small.txt'], $this->names($this->items(['sort' => 'size', 'descending' => 'true'])));
        self::assertSame(['big.txt', 'middle.txt', 'small.txt'], $this->names($this->items(['sort' => 'modified'])));
        self::assertSame(['small.txt', 'middle.txt', 'big.txt'], $this->names($this->items(['sort' => 'modified', 'descending' => '1'])));
    }

    public function testEqualSizesFallBackToTheName(): void
    {
        foreach (['c.txt', 'a.txt', 'b.txt'] as $name) {
            $this->put($name, 'same');
        }
        $this->useLibrary();

        self::assertSame(['a.txt', 'b.txt', 'c.txt'], $this->names($this->items(['sort' => 'size'])));
    }

    public function testPagesTheFiles(): void
    {
        foreach (range(1, 5) as $number) {
            $this->put('f' . $number . '.txt', 'x');
        }
        $this->useLibrary();

        $first = $this->items(['perPage' => '2']);
        $third = $this->items(['perPage' => '2', 'page' => '3']);
        $beyond = $this->items(['perPage' => '2', 'page' => '9']);

        self::assertSame(['f1.txt', 'f2.txt'], $this->names($first));
        self::assertSame([5, 3, 1], [$first['total'], $first['pages'], $first['page']]);
        self::assertSame(['f5.txt'], $this->names($third));
        self::assertSame([], $this->names($beyond));
        self::assertSame([5, 3, 9], [$beyond['total'], $beyond['pages'], $beyond['page']]);
    }

    public function testAnEmptyFolderHasOnePage(): void
    {
        $this->useLibrary();

        $answer = $this->items();

        self::assertSame([[], [], 0, 1], [$answer['files'], $answer['folders'], $answer['total'], $answer['pages']]);
    }

    public static function pagesThatDoNotExist(): iterable
    {
        yield 'zero' => ['0'];
        yield 'one more than the most' => ['1000001'];
        yield 'ten million' => ['10000000'];
        yield 'the largest integer' => [(string) PHP_INT_MAX];
        yield 'beyond the largest integer' => ['9223372036854775808'];
    }

    #[DataProvider('pagesThatDoNotExist')]
    public function testAPageNumberThatIsOutOfReachIsInvalidInput(string $page): void
    {
        $this->put('a.txt', 'x');
        $this->useLibrary();

        $response = $this->send(Requests::get('items', ['folder' => '', 'page' => $page]));

        $this->assertError($response, 422, 'invalid_input');
    }

    public function testTheHighestPageIsStillAnswered(): void
    {
        $this->put('a.txt', 'x');
        $this->useLibrary();

        $answer = $this->items(['page' => '1000000', 'perPage' => '200']);

        self::assertSame([], $this->names($answer));
        self::assertSame(1000000, $answer['page']);
    }

    public function testAllowsTwoHundredPerPage(): void
    {
        $this->useLibrary();

        self::assertSame(200, $this->send(Requests::get('items', ['folder' => '', 'perPage' => '200']))->getStatusCode());
    }

    public function testFoldersAreNotPaged(): void
    {
        foreach (range(1, 5) as $number) {
            mkdir($this->root . '/folder' . $number);
        }
        $this->useLibrary();

        $answer = $this->items(['perPage' => '1', 'page' => '2']);

        self::assertCount(5, $answer['folders']);
        self::assertSame([], $answer['files']);
    }

    public function testSearchesCaseInsensitivelyAlsoInTheFoldersBelow(): void
    {
        $this->put('Holiday.png', Images::png());
        $this->put('trips/holiday-2.png', Images::png());
        $this->put('trips/deep/HOLIDAY-3.png', Images::png());
        $this->put('trips/work.png', Images::png());
        $this->put('holidays/readme.txt', 'x');
        $this->useLibrary();

        $answer = $this->items(['search' => 'holiday']);

        self::assertEqualsCanonicalizing(['Holiday.png', 'holiday-2.png', 'HOLIDAY-3.png'], $this->names($answer));
        self::assertEqualsCanonicalizing(['trips/holiday-2.png', 'trips/deep/HOLIDAY-3.png', 'Holiday.png'], array_column($answer['files'], 'id'));
        self::assertSame(['holidays'], array_column($answer['folders'], 'name'));
        self::assertSame(3, $answer['total']);
    }

    public function testSearchesVietnameseNames(): void
    {
        $this->put('Ảnh đẹp.png', Images::png());
        $this->put('other.png', Images::png());
        $this->useLibrary();

        self::assertSame(['Ảnh đẹp.png'], $this->names($this->items(['search' => 'ẢNH'])));
    }

    public static function spellings(): iterable
    {
        // The same letters: as one character each, and as a letter with its marks behind it.
        $composed = "\u{1EA3}nh";
        $decomposed = "a\u{0309}nh";
        yield 'composed, for a decomposed name' => [$composed, $decomposed];
        yield 'decomposed, for a composed name' => [$decomposed, $composed];
        yield 'composed capitals, for a decomposed name' => ["\u{1EA2}NH", $decomposed];
        yield 'decomposed capitals, for a composed name' => ["A\u{0309}NH", $composed];
        yield 'composed, for decomposed capitals' => [$composed, "A\u{0309}NH"];
        yield 'two marks on a letter' => ["\u{1EAD}p", "a\u{0323}\u{0302}p"];
        yield 'two marks in another order' => ["a\u{0302}\u{0323}p", "\u{1EAD}p"];
    }

    #[DataProvider('spellings')]
    public function testFindsANameWhoseLettersAreWrittenInAnotherWay(string $search, string $name): void
    {
        $this->put($name . ' 1.png', Images::png());
        $this->put('sub/' . $name . ' 2.png', Images::png());
        $this->put('sub/' . $name . '/other.txt', 'x');
        $this->useLibrary();

        $answer = $this->items(['search' => $search]);

        self::assertEqualsCanonicalizing([$name . ' 1.png', $name . ' 2.png'], $this->names($answer));
        self::assertSame([$name], array_column($answer['folders'], 'name'));
    }

    public function testDoesNotFindANameWithOtherMarks(): void
    {
        foreach (['anh', "a\u{0301}nh", "\u{1EA1}nh", "a\u{0303}nh"] as $name) {
            $this->put($name . '.png', Images::png());
            $this->put($name . '/x.txt', 'x');
        }
        $this->useLibrary();

        $answer = $this->items(['search' => "\u{1EA3}nh"]);

        self::assertSame([], $this->names($answer));
        self::assertSame([], $answer['folders']);
    }

    public function testASearchIsNotAPattern(): void
    {
        $this->put('a.b.png', Images::png());
        $this->put('axb.png', Images::png());
        $this->put('100%.txt', 'x');
        $this->useLibrary();

        self::assertSame(['a.b.png'], $this->names($this->items(['search' => 'a.b'])));
        self::assertSame(['100%.txt'], $this->names($this->items(['search' => '%'])));
        self::assertSame([], $this->names($this->items(['search' => '.*'])));
    }

    public function testWithoutASearchOnlyTheFolderItselfIsListed(): void
    {
        $this->put('top.png', Images::png());
        $this->put('sub/deep.png', Images::png());
        $this->useLibrary();

        self::assertSame(['top.png'], $this->names($this->items()));
    }

    public static function typeFilters(): iterable
    {
        yield 'a kind' => ['image', ['pic.png', 'photo.jpg']];
        yield 'documents' => ['document', ['notes.txt', 'paper.pdf']];
        yield 'a mime type' => ['image/png', ['pic.png']];
        yield 'several kinds' => ['image,document', ['notes.txt', 'paper.pdf', 'photo.jpg', 'pic.png']];
        yield 'a kind and a mime type' => ['image/jpeg,document', ['notes.txt', 'paper.pdf', 'photo.jpg']];
        yield 'a kind nobody has' => ['video', []];
        yield 'an unknown word' => ['nonsense', []];
        yield 'empty parts' => [',image,,', ['pic.png', 'photo.jpg']];
        yield 'other case is not a kind' => ['IMAGE', []];
    }

    #[DataProvider('typeFilters')]
    public function testFiltersByType(string $type, array $expected): void
    {
        $this->put('pic.png', Images::png());
        $this->put('photo.jpg', Images::jpeg());
        $this->put('notes.txt', 'x');
        $this->put('paper.pdf', '%PDF-1.4');
        $this->useLibrary();

        $names = $this->names($this->items(['type' => $type, 'sort' => 'name']));
        sort($names);
        sort($expected);

        self::assertSame($expected, $names);
    }

    public function testFiltersByAListOfTypes(): void
    {
        $this->put('pic.png', Images::png());
        $this->put('notes.txt', 'x');
        $this->useLibrary();

        self::assertSame(['notes.txt'], $this->names($this->items(['type' => ['document']])));
    }

    public function testLeavesOutFilesOfATypeThatIsNotAllowed(): void
    {
        $this->put('ok.png', Images::png());
        $this->put('tool.exe', 'MZ');
        $this->put('run.sh', 'echo');
        $this->put('logo.svg', '<svg/>');
        $this->useLibrary();

        self::assertSame(['ok.png'], $this->names($this->items()));
    }

    // ---- folders

    public function testListsFoldersByName(): void
    {
        foreach (['b', 'A', 'a10', 'a2'] as $name) {
            mkdir($this->root . '/' . $name);
        }
        $this->put('file.txt', 'x');
        $this->put('a2/inner/x.txt', 'x');
        $this->useLibrary();

        $answer = $this->decode($this->send(Requests::get('folders', ['folder' => ''])));
        $inner = $this->decode($this->send(Requests::get('folders', ['folder' => 'a2'])));

        self::assertSame(['folders'], array_keys($answer));
        self::assertSame(['A', 'a2', 'a10', 'b'], array_column($answer['folders'], 'name'));
        self::assertSame(['a2/inner'], array_column($inner['folders'], 'id'));
    }

    // ---- thumbnails

    public static function sizes(): iterable
    {
        yield '160' => [160];
        yield '320' => [320];
        yield '640' => [640];
    }

    #[DataProvider('sizes')]
    public function testMakesAThumbnailNoBiggerThanTheSize(int $size): void
    {
        $this->put('wide.png', Images::png(1000, 500));
        $this->useLibrary();

        $response = $this->send(Requests::get('thumbnail', ['path' => 'wide.png', 'size' => (string) $size]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = (string) $response->getBody();
        self::assertSame([$size, $size / 2], Images::size($body));
        self::assertSame(getimagesizefromstring($body)['mime'], $response->getHeaderLine('Content-Type'));
        self::assertSame((string) strlen($body), $response->getHeaderLine('Content-Length'));
        self::assertSame('private, max-age=86400', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
    }

    public function testTheDefaultThumbnailSizeIs320(): void
    {
        $this->put('wide.png', Images::png(1000, 500));
        $this->useLibrary();

        $response = $this->send(Requests::get('thumbnail', ['path' => 'wide.png']));

        self::assertSame([320, 160], Images::size((string) $response->getBody()));
    }

    public function testDoesNotEnlargeAThumbnail(): void
    {
        $this->put('small.png', Images::png(30, 20));
        $this->useLibrary();

        $response = $this->send(Requests::get('thumbnail', ['path' => 'small.png', 'size' => '640']));

        self::assertSame([30, 20], Images::size((string) $response->getBody()));
    }

    public function testKeepsAThumbnailForNextTimeInTheDataFolder(): void
    {
        $this->put('wide.png', Images::png(1000, 500));
        $this->useLibrary();

        $first = (string) $this->send(Requests::get('thumbnail', ['path' => 'wide.png', 'size' => '160']))->getBody();
        $second = (string) $this->send(Requests::get('thumbnail', ['path' => 'wide.png', 'size' => '160']))->getBody();

        self::assertSame($first, $second);
        self::assertCount(1, glob($this->root . '/.blockberg/thumbnails/wide.png/.*-*-*'));
        self::assertSame(['.blockberg', '.htaccess', 'wide.png'], array_values(array_diff(scandir($this->root), ['.', '..'])));
    }

    public function testAnEditedPictureGetsANewThumbnail(): void
    {
        $this->put('wide.png', Images::png(1000, 500));
        $this->useLibrary();
        $before = (string) $this->send(Requests::get('thumbnail', ['path' => 'wide.png', 'size' => '160']))->getBody();

        $this->send(Requests::post('image/edit', ['path' => 'wide.png', 'rotate' => '90']));
        $after = (string) $this->send(Requests::get('thumbnail', ['path' => 'wide.png', 'size' => '160']))->getBody();

        self::assertSame([160, 80], Images::size($before));
        self::assertSame([80, 160], Images::size($after));
    }

    public function testAThumbnailOfAJpegIsShownUpright(): void
    {
        $this->put('turned.jpg', Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Jpeg::exif(6)));
        $this->useLibrary();

        $body = (string) $this->send(Requests::get('thumbnail', ['path' => 'turned.jpg', 'size' => '160']))->getBody();

        self::assertSame([40, 80], Images::size($body));
        self::assertSame('BR/YG', Images::layout($body));
    }

    public function testThereIsNoThumbnailOfSomethingThatIsNotAPicture(): void
    {
        $this->put('notes.txt', 'x');
        mkdir($this->root . '/sub');
        $this->useLibrary();

        $this->assertError($this->send(Requests::get('thumbnail', ['path' => 'notes.txt'])), 422, 'image');
        $this->assertError($this->send(Requests::get('thumbnail', ['path' => 'sub'])), 404, 'not_found');
        $this->assertError($this->send(Requests::get('thumbnail', ['path' => 'missing.png'])), 404, 'not_found');
    }

    public function testAThumbnailOfAPictureThatCannotBeReadIsAnImageError(): void
    {
        $this->put('broken.png', 'not a picture');
        $this->useLibrary();

        $this->assertError($this->send(Requests::get('thumbnail', ['path' => 'broken.png'])), 422, 'image');
    }

    // ---- download

    public function testDownloadsTheFileAsItIsStored(): void
    {
        $png = Images::png(5, 5);
        $this->put('cat.png', $png);
        $this->useLibrary();

        $response = $this->send(Requests::get('download', ['path' => 'cat.png']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($png, (string) $response->getBody());
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame((string) strlen($png), $response->getHeaderLine('Content-Length'));
        self::assertSame("attachment; filename*=UTF-8''cat.png", $response->getHeaderLine('Content-Disposition'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString("default-src 'none'", $response->getHeaderLine('Content-Security-Policy'));
    }

    public function testDownloadNamesAVietnameseFileSafelyInTheHeader(): void
    {
        $this->put('Ảnh đẹp (1).txt', 'x');
        $this->useLibrary();

        $response = $this->send(Requests::get('download', ['path' => 'Ảnh đẹp (1).txt']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $header = $response->getHeaderLine('Content-Disposition');
        self::assertSame("attachment; filename*=UTF-8''%E1%BA%A2nh%20%C4%91%E1%BA%B9p%20%281%29.txt", $header);
        self::assertSame(1, preg_match('/^[\x20-\x7E]+$/', $header));
    }

    public function testDownloadOfAFolderOrAMissingFileIsNotFound(): void
    {
        mkdir($this->root . '/sub');
        $this->useLibrary();

        $this->assertError($this->send(Requests::get('download', ['path' => 'sub'])), 404, 'not_found');
        $this->assertError($this->send(Requests::get('download', ['path' => 'missing.png'])), 404, 'not_found');
    }

    public function testDownloadsAFileInAFolderWithSpacesAndVietnameseLetters(): void
    {
        $this->put('Thư mục/tệp số 1.txt', 'nội dung');
        $this->useLibrary();

        $response = $this->send(Requests::get('download', ['path' => 'Thư mục/tệp số 1.txt']));

        self::assertSame('nội dung', (string) $response->getBody());
    }
}
