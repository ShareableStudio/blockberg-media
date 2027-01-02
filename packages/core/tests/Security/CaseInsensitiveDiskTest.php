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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Details\Details;
use Blockberg\Media\Details\JsonDetailsStore;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * On Windows and macOS `Private` opens the folder `private`, but a permission was asked for the path as it was
 * sent. The storage finds a path only when every part is written as it is on the disk.
 *
 * These tests need a disk that ignores case. /tmp of the container does not, the project folder on macOS does: the
 * tests are made there, and skipped on a disk that tells `a` from `A`.
 */
final class CaseInsensitiveDiskTest extends MediaTestCase
{
    private LocalStorage $storage;

    protected function parentFolder(): string
    {
        return dirname(__DIR__, 4) . '/runtime/cache/case-tests';
    }

    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents($this->base . '/Probe', 'x');
        if (!file_exists($this->base . '/pROBE')) {
            self::markTestSkipped('This disk tells upper case from lower case, so there is no spelling to confuse.');
        }
        unlink($this->base . '/Probe');

        $this->put('private/secret.txt', 'top secret');
        $this->put('private/cat.png', Images::png());
        $this->storage = new LocalStorage($this->root);
    }

    /** Access that refuses everything in the folder `private`, as the path is written in the request. */
    private function closedPrivate(): \Closure
    {
        return static fn (Permission $permission, StoragePath $path): bool => !$path->isWithin(StoragePath::from('private'));
    }

    private function useClosed(): void
    {
        $this->useLibrary(['access' => $this->closedPrivate()]);
    }

    private function path(string $value): StoragePath
    {
        return StoragePath::from($value);
    }

    private function names(string $folder = ''): array
    {
        $names = array_map(static fn ($item): string => $item->path->name(), $this->storage->list($this->path($folder)));
        sort($names);

        return $names;
    }

    /** A Docker bind mount of macOS says a rename that only changes the case worked, and leaves the old name. */
    private function skipUnlessACaseOnlyRenameWorks(): void
    {
        file_put_contents($this->base . '/rename-probe', 'x');
        rename($this->base . '/rename-probe', $this->base . '/Rename-Probe');
        $works = in_array('Rename-Probe', scandir($this->base) ?: [], true);
        @unlink($this->base . '/Rename-Probe');
        @unlink($this->base . '/rename-probe');
        if (!$works) {
            self::markTestSkipped('This disk reports a rename of only the case as done, and keeps the old name.');
        }
    }

    private function stream(string $content)
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    // ---- a closed folder asked for in another case

    public function testTheClosedFolderIsRefusedAsWrittenOnDisk(): void
    {
        $this->useClosed();

        $this->assertError($this->send(Requests::get('items', ['folder' => 'private'])), 403, 'access_denied');
        $this->assertError($this->send(Requests::get('download', ['path' => 'private/secret.txt'])), 403, 'access_denied');
    }

    public static function otherSpellings(): iterable
    {
        yield 'first letter' => ['Private'];
        yield 'all capitals' => ['PRIVATE'];
    }

    #[DataProvider('otherSpellings')]
    public function testListingAClosedFolderInAnotherCaseShowsNothing(string $spelling): void
    {
        $this->useClosed();

        $response = $this->send(Requests::get('items', ['folder' => $spelling]));

        $this->assertError($response, 404, 'not_found');
        self::assertStringNotContainsString('secret', (string) $response->getBody());
    }

    #[DataProvider('otherSpellings')]
    public function testDownloadFromAClosedFolderInAnotherCaseGivesNothing(string $spelling): void
    {
        $this->useClosed();

        $response = $this->send(Requests::get('download', ['path' => $spelling . '/secret.txt']));

        $this->assertError($response, 404, 'not_found');
        self::assertStringNotContainsString('top secret', (string) $response->getBody());
    }

    #[DataProvider('otherSpellings')]
    public function testDeleteInAClosedFolderInAnotherCaseDeletesNothing(string $spelling): void
    {
        $this->useClosed();

        $response = $this->send(Requests::post('delete', ['paths' => [$spelling . '/secret.txt']]));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/private/secret.txt');
    }

    #[DataProvider('otherSpellings')]
    public function testCopyFromAClosedFolderInAnotherCaseCopiesNothing(string $spelling): void
    {
        $this->useClosed();

        $response = $this->send(Requests::post('copy', ['paths' => [$spelling . '/secret.txt'], 'target' => '']));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileDoesNotExist($this->root . '/secret.txt');
    }

    #[DataProvider('otherSpellings')]
    public function testThumbnailFromAClosedFolderInAnotherCaseIsNotMade(string $spelling): void
    {
        $this->useClosed();

        $response = $this->send(Requests::get('thumbnail', ['path' => $spelling . '/cat.png', 'size' => '160']));

        $this->assertError($response, 404, 'not_found');
    }

    #[DataProvider('otherSpellings')]
    public function testDetailsOfAFileInAClosedFolderInAnotherCaseAreNotStored(string $spelling): void
    {
        $this->useClosed();

        $response = $this->send(Requests::post('details', ['path' => $spelling . '/cat.png', 'alt' => 'Seen', 'caption' => '']));

        $this->assertError($response, 404, 'not_found');
        self::assertDirectoryDoesNotExist($this->root . '/.blockberg');
    }

    public function testCopyingAFolderIntoItselfWrittenInAnotherCaseDoesNotRun(): void
    {
        $this->put('z/f.txt', 'content');
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('copy', ['paths' => ['z'], 'target' => 'Z']));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($before, $this->snapshot());
    }

    // ---- the storage

    public function testFindsAPathOnlyWrittenAsOnDisk(): void
    {
        self::assertNotNull($this->storage->info($this->path('private/secret.txt')));
        self::assertNull($this->storage->info($this->path('Private/secret.txt')));
        self::assertNull($this->storage->info($this->path('private/Secret.txt')));
        self::assertNull($this->storage->info($this->path('PRIVATE')));
    }

    public function testRenamingOnlyTheCaseOfAFileStillWorks(): void
    {
        $this->skipUnlessACaseOnlyRenameWorks();
        $this->put('cat.jpg', 'cat');

        $this->storage->move($this->path('cat.jpg'), $this->path('Cat.jpg'));

        self::assertContains('Cat.jpg', $this->names());
        self::assertNotContains('cat.jpg', $this->names());
    }

    public function testRenamingOnlyTheCaseOfAFolderThroughTheApiStillWorks(): void
    {
        $this->skipUnlessACaseOnlyRenameWorks();
        $this->put('docs/a.txt', 'a');
        $this->useLibrary();

        $response = $this->send(Requests::post('rename', ['path' => 'docs', 'name' => 'Docs']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['Docs', 'private'], array_values(array_diff($this->namesOnDisk(), ['.htaccess', '.blockberg'])));
        self::assertFileExists($this->root . '/Docs/a.txt');
    }

    public function testTheNamesAreNotStaleAfterARenameInTheSameSecond(): void
    {
        $this->skipUnlessACaseOnlyRenameWorks();
        $this->put('cat.jpg', 'cat');
        self::assertNotNull($this->storage->info($this->path('cat.jpg')));

        $this->storage->move($this->path('cat.jpg'), $this->path('Cat.jpg'));

        self::assertNull($this->storage->info($this->path('cat.jpg')));
        self::assertNotNull($this->storage->info($this->path('Cat.jpg')));
    }

    public function testTheNamesAreNotStaleAfterADeleteAndACreateInTheSameSecond(): void
    {
        $this->put('cat.jpg', 'cat');
        self::assertNotNull($this->storage->info($this->path('cat.jpg')));

        $this->storage->delete($this->path('cat.jpg'));
        $this->storage->write($this->path('Cat.jpg'), $this->stream('new'));

        self::assertNull($this->storage->info($this->path('cat.jpg')));
        self::assertNotNull($this->storage->info($this->path('Cat.jpg')));
    }

    public function testTheNamesAreNotStaleWhenAFileIsMadeBehindTheStoragesBack(): void
    {
        self::assertNull($this->storage->info($this->path('late.txt')));

        $this->put('late.txt', 'x');

        self::assertNotNull($this->storage->info($this->path('late.txt')));
    }

    public function testTheNamesAreNotStaleInTheSameLibraryAfterARename(): void
    {
        $this->skipUnlessACaseOnlyRenameWorks();
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        self::assertSame(200, $this->send(Requests::get('download', ['path' => 'cat.png']))->getStatusCode());

        $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'Cat.png']));

        $this->assertError($this->send(Requests::get('download', ['path' => 'cat.png'])), 404, 'not_found');
        self::assertSame(200, $this->send(Requests::get('download', ['path' => 'Cat.png']))->getStatusCode());
    }

    public function testTheNamesAreNotStaleInTheSameLibraryAfterADelete(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        self::assertSame(200, $this->send(Requests::get('download', ['path' => 'cat.png']))->getStatusCode());

        $this->send(Requests::post('delete', ['paths' => ['cat.png']]));
        $this->put('Cat.png', Images::png());

        $this->assertError($this->send(Requests::get('download', ['path' => 'cat.png'])), 404, 'not_found');
        self::assertSame(200, $this->send(Requests::get('download', ['path' => 'Cat.png']))->getStatusCode());
    }

    public function testListingStillSkipsHiddenFiles(): void
    {
        $this->put('.hidden', 'x');
        $this->put('.htaccess', 'x');
        $this->put('visible.txt', 'x');

        self::assertSame(['private', 'visible.txt'], $this->names());
        self::assertNotNull($this->storage->info($this->path('visible.txt')));
    }

    // ---- isTaken

    public function testASpellingThatTheDiskTreatsAsTheSameIsTaken(): void
    {
        $this->put('Cat.jpg', 'x');
        $this->put('Folder/a.txt', 'x');

        self::assertTrue($this->storage->isTaken($this->path('Cat.jpg')));
        self::assertTrue($this->storage->isTaken($this->path('cat.jpg')));
        self::assertTrue($this->storage->isTaken($this->path('CAT.JPG')));
        self::assertTrue($this->storage->isTaken($this->path('folder')));
        self::assertTrue($this->storage->isTaken($this->path('Folder/A.TXT')));
        self::assertFalse($this->storage->isTaken($this->path('dog.jpg')));
    }

    public function testASymbolicLinkTakesItsNameInAnySpelling(): void
    {
        symlink($this->outside . '/nothing', $this->root . '/Link.png');

        self::assertTrue($this->storage->isTaken($this->path('Link.png')));
        self::assertTrue($this->storage->isTaken($this->path('link.png')));
    }

    public function testUploadingCatBesideCatGetsAFreeName(): void
    {
        $this->put('cat.png', Images::png(4, 4));
        $this->useLibrary();

        $response = $this->send(Requests::upload('', 'Cat.png', Images::png(5, 5)));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('Cat-2.png', $this->decode($response)['name']);
        self::assertSame(Images::png(4, 4), file_get_contents($this->root . '/cat.png'));
        self::assertFileExists($this->root . '/Cat-2.png');
    }

    public function testCopyingCatBesideCatGetsAFreeName(): void
    {
        $this->put('cat.png', Images::png(4, 4));
        $this->put('sub/Cat.png', Images::png(5, 5));
        $this->useLibrary();

        $response = $this->send(Requests::post('copy', ['paths' => ['sub/Cat.png'], 'target' => '']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/Cat-2.png');
        self::assertSame(Images::png(4, 4), file_get_contents($this->root . '/cat.png'));
    }

    public function testMovingOntoAnotherSpellingOfATakenNameIsRefused(): void
    {
        $this->put('cat.png', Images::png(4, 4));
        $this->put('sub/Cat.png', Images::png(5, 5));
        $this->useLibrary();

        $response = $this->send(Requests::post('move', ['paths' => ['sub/Cat.png'], 'target' => '']));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(Images::png(4, 4), file_get_contents($this->root . '/cat.png'));
        self::assertFileExists($this->root . '/sub/Cat.png');
    }

    public function testDecomposedAndComposedLettersAreTheSameName(): void
    {
        $composed = "\u{00E9}.txt";
        $decomposed = "e\u{0301}.txt";
        $this->put($composed, 'x');
        if (!file_exists($this->root . '/' . $decomposed)) {
            self::markTestSkipped('This disk tells composed letters from decomposed ones.');
        }

        self::assertNotNull($this->storage->info($this->path($composed)));
        self::assertNull($this->storage->info($this->path($decomposed)));
        self::assertTrue($this->storage->isTaken($this->path($decomposed)));
    }

    // ---- the texts of the files

    public static function caseOnlyRenames(): iterable
    {
        yield 'plain letters' => ['album', 'Album'];
        yield 'letters with marks' => ['Ảnh', 'ảnh'];
    }

    /** Where both names are one folder, clearing the new name first would clear the texts that are moved. */
    #[DataProvider('caseOnlyRenames')]
    public function testRenamingOnlyTheCaseOfAFolderKeepsTheTextsOfItsFiles(string $from, string $to): void
    {
        $store = new JsonDetailsStore(new PrivateFiles($this->base . '/data'));
        $store->set($this->path($from . '/one.png'), new Details('One'));

        $store->move($this->path($from), $this->path($to));

        self::assertSame('One', $store->get($this->path($to . '/one.png'))->alt);
    }

    public function testRenamingOnlyTheCaseOfAFileWithMarksThroughTheApiKeepsItsTexts(): void
    {
        $this->skipUnlessACaseOnlyRenameWorks();
        $this->put('Ảnh.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'Ảnh.png', 'alt' => 'One', 'caption' => 'On a sofa']));

        $response = $this->send(Requests::post('rename', ['path' => 'Ảnh.png', 'name' => 'ảnh.png']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertContains('ảnh.png', $this->names());
        self::assertNotContains('Ảnh.png', $this->names());
        $file = $this->decode($response);
        self::assertSame(['ảnh.png', 'One', 'On a sofa'], [$file['id'], $file['alt'], $file['caption']]);
    }

    public function testRenamingOnlyTheCaseOfAFolderWithMarksThroughTheApiKeepsTheTextsInIt(): void
    {
        $this->skipUnlessACaseOnlyRenameWorks();
        $this->put('Ảnh/one.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'Ảnh/one.png', 'alt' => 'One', 'caption' => '']));

        $response = $this->send(Requests::post('rename', ['path' => 'Ảnh', 'name' => 'ảnh']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertContains('ảnh', $this->names());
        self::assertNotContains('Ảnh', $this->names());
        $files = $this->decode($this->send(Requests::get('items', ['folder' => 'ảnh'])))['files'];
        self::assertSame([['ảnh/one.png', 'One']], array_map(static fn (array $file): array => [$file['id'], $file['alt']], $files));
    }

    /** @return list<string> */
    private function namesOnDisk(): array
    {
        $names = array_values(array_diff(scandir($this->root) ?: [], ['.', '..']));
        sort($names);

        return $names;
    }
}
