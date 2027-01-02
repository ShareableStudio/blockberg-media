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

use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Event\ItemMoved;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class ItemRoutesTest extends MediaTestCase
{
    private function details(string $path, string $alt, string $caption = ''): void
    {
        $response = $this->send(Requests::post('details', ['path' => $path, 'alt' => $alt, 'caption' => $caption]));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    private function alt(string $folder, string $name): string
    {
        $files = $this->decode($this->send(Requests::get('items', ['folder' => $folder])))['files'];
        foreach ($files as $file) {
            if ($file['name'] === $name) {
                return $file['alt'];
            }
        }
        self::fail($name . ' is not in ' . $folder);
    }

    // ---- folder/create

    public function testCreatesAFolder(): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Tài liệu']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $folder = $this->decode($response);
        self::assertSame(['id', 'name', 'modified'], array_keys($folder));
        self::assertSame(['Tài liệu', 'Tài liệu'], [$folder['id'], $folder['name']]);
        self::assertDirectoryExists($this->root . '/Tài liệu');
    }

    public function testCreatesAFolderInsideAFolder(): void
    {
        mkdir($this->root . '/a');
        $this->useLibrary();

        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => 'a', 'name' => 'b'])));

        self::assertSame('a/b', $folder['id']);
    }

    public function testDoesNotCreateAFolderOverSomethingThatExists(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'sub'])), 409, 'conflict');
        $this->assertError($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'cat.png'])), 409, 'conflict');
        self::assertSame($before, $this->snapshot());
    }

    public function testFolderCreateNeedsAnExistingParentAndAName(): void
    {
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('folder/create', ['folder' => 'missing', 'name' => 'x'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('folder/create', ['folder' => '', 'name' => ''])), 422, 'invalid_path');
        $this->assertError($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'a/b'])), 422, 'invalid_path');
        $this->assertError($this->send(Requests::post('folder/create', ['folder' => '', 'name' => '..'])), 422, 'invalid_path');
    }

    // ---- rename

    public function testRenamesAFile(): void
    {
        $png = Images::png(9, 5);
        $this->put('cat.png', $png);
        $this->useLibrary();

        $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'Mèo con.png']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $file = $this->decode($response);
        self::assertSame(['Mèo con.png', '/uploads/M%C3%A8o%20con.png', 'Mèo con.png'], [$file['id'], $file['url'], $file['name']]);
        self::assertSame($png, file_get_contents($this->root . '/Mèo con.png'));
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    public function testRenamesAFolderWithItsContents(): void
    {
        $this->put('old/deep/cat.png', Images::png());
        $this->useLibrary();

        $response = $this->send(Requests::post('rename', ['path' => 'old', 'name' => 'new']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['id' => 'new', 'name' => 'new'], array_intersect_key($this->decode($response), ['id' => 1, 'name' => 1]));
        self::assertFileExists($this->root . '/new/deep/cat.png');
    }

    public function testRenameKeepsTheFolderOfAFile(): void
    {
        $this->put('a/cat.png', Images::png());
        $this->useLibrary();

        $file = $this->decode($this->send(Requests::post('rename', ['path' => 'a/cat.png', 'name' => 'dog.png'])));

        self::assertSame('a/dog.png', $file['id']);
    }

    public function testRenameRefusesToReplace(): void
    {
        $this->put('cat.png', Images::png(4, 4));
        $this->put('dog.png', Images::png(5, 5));
        mkdir($this->root . '/one');
        mkdir($this->root . '/two');
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png'])), 409, 'conflict');
        $this->assertError($this->send(Requests::post('rename', ['path' => 'one', 'name' => 'two'])), 409, 'conflict');
        self::assertSame($before, $this->snapshot());
    }

    public function testRenameToTheSameNameChangesNothing(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot($this->root);

        $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'cat.png']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        // Reading the details makes the closed data folder; the files are what must stay as they were.
        $after = $this->snapshot($this->root);
        unset($after['.blockberg'], $after['.blockberg/.htaccess']);
        self::assertSame($before, $after);
    }

    public function testRenameCanChangeOnlyTheCase(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();

        $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'Cat.png']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertContains('Cat.png', scandir($this->root));
    }

    public static function namesInTwoCases(): iterable
    {
        yield 'plain letters' => ['Cat.png', 'cat.png'];
        yield 'letters with marks' => ['Ảnh.png', 'ảnh.png'];
    }

    #[DataProvider('namesInTwoCases')]
    public function testRenameNeverReplacesAnotherFileWhoseNameDiffersOnlyInCase(string $name, string $other): void
    {
        $this->put($name, Images::png(4, 4));
        if (file_exists($this->root . '/' . $other)) {
            self::markTestSkipped('This disk takes upper case and lower case for the same.');
        }
        $this->put($other, Images::png(5, 5));
        $this->useLibrary();

        $response = $this->send(Requests::post('rename', ['path' => $name, 'name' => $other]));

        $this->assertError($response, 409, 'conflict');
        self::assertSame(Images::png(4, 4), file_get_contents($this->root . '/' . $name));
        self::assertSame(Images::png(5, 5), file_get_contents($this->root . '/' . $other));
    }

    public function testRenameErrors(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('rename', ['path' => 'missing.png', 'name' => 'x.png'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'a/b.png'])), 422, 'invalid_path');
        $this->assertError($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => '.hidden.png'])), 422, 'invalid_path');
        $this->assertError($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => ''])), 422, 'invalid_path');
        $this->assertError($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'x.png.'])), 422, 'invalid_path');
    }

    public function testRenameKeepsTheAltTextAndCaption(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $this->details('cat.png', 'A cat', 'On a sofa');

        $file = $this->decode($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png'])));

        self::assertSame(['A cat', 'On a sofa'], [$file['alt'], $file['caption']]);
        self::assertSame('A cat', $this->alt('', 'dog.png'));
    }

    public function testRenamingAFolderKeepsTheDetailsOfItsFiles(): void
    {
        $this->put('old/cat.png', Images::png());
        $this->useLibrary();
        $this->details('old/cat.png', 'A cat');

        $this->send(Requests::post('rename', ['path' => 'old', 'name' => 'new']));

        self::assertSame('A cat', $this->alt('new', 'cat.png'));
    }

    // ---- move

    public function testMovesFilesAndFolders(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('dog.png', Images::png());
        $this->put('docs/a.txt', 'x');
        mkdir($this->root . '/target');
        $this->useLibrary();

        $response = $this->send(Requests::post('move', ['paths' => ['cat.png', 'docs'], 'target' => 'target']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(
            ['moved' => [['from' => 'cat.png', 'to' => 'target/cat.png'], ['from' => 'docs', 'to' => 'target/docs']]],
            $this->decode($response),
        );
        self::assertFileExists($this->root . '/target/cat.png');
        self::assertFileExists($this->root . '/target/docs/a.txt');
        self::assertFileExists($this->root . '/dog.png');
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    public function testMovesToTheMediaFolder(): void
    {
        $this->put('sub/cat.png', Images::png());
        $this->useLibrary();

        $response = $this->send(Requests::post('move', ['paths' => ['sub/cat.png'], 'target' => '']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/cat.png');
    }

    public function testAClashMovesNothingNotEvenTheFilesBeforeIt(): void
    {
        $this->put('a.png', Images::png());
        $this->put('b.png', Images::png());
        $this->put('target/b.png', Images::png(3, 3));
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('move', ['paths' => ['a.png', 'b.png'], 'target' => 'target']));

        $this->assertError($response, 409, 'conflict');
        self::assertSame($before, $this->snapshot());
    }

    public function testTwoPathsWithTheSameNameCannotBothMoveIntoOneFolder(): void
    {
        $this->put('x/same.png', Images::png());
        $this->put('y/same.png', Images::png());
        mkdir($this->root . '/target');
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('move', ['paths' => ['x/same.png', 'y/same.png'], 'target' => 'target']));

        $this->assertError($response, 409, 'conflict');
        self::assertSame($before, $this->snapshot());
    }

    public function testMoveNeverMovesAFolderIntoItselfOrItsChildren(): void
    {
        $this->put('docs/inner/a.txt', 'x');
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('move', ['paths' => ['docs'], 'target' => 'docs'])), 422, 'invalid_path');
        $this->assertError($this->send(Requests::post('move', ['paths' => ['docs'], 'target' => 'docs/inner'])), 422, 'invalid_path');
        self::assertSame($before, $this->snapshot());
    }

    public function testMoveErrors(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('move', ['paths' => ['missing.png'], 'target' => 'sub'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('move', ['paths' => ['cat.png'], 'target' => 'nowhere'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('move', ['paths' => ['cat.png'], 'target' => 'cat.png'])), 404, 'not_found');
        self::assertSame($before, $this->snapshot());
    }

    public function testMoveKeepsTheDetails(): void
    {
        $this->put('cat.png', Images::png());
        mkdir($this->root . '/sub');
        $this->useLibrary();
        $this->details('cat.png', 'A cat', 'cap');

        $this->send(Requests::post('move', ['paths' => ['cat.png'], 'target' => 'sub']));

        self::assertSame('A cat', $this->alt('sub', 'cat.png'));
        self::assertSame([], $this->decode($this->send(Requests::get('items', ['folder' => ''])))['files']);
    }

    public function testMovingAFolderKeepsTheDetailsOfItsFiles(): void
    {
        $this->put('album/cat.png', Images::png());
        mkdir($this->root . '/target');
        $this->useLibrary();
        $this->details('album/cat.png', 'A cat');

        $this->send(Requests::post('move', ['paths' => ['album'], 'target' => 'target']));

        self::assertSame('A cat', $this->alt('target/album', 'cat.png'));
    }

    public function testDispatchesAnEventForEveryMove(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('docs/a.txt', 'x');
        mkdir($this->root . '/target');
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);

        $this->send(Requests::post('move', ['paths' => ['cat.png', 'docs'], 'target' => 'target']));
        $this->send(Requests::post('rename', ['path' => 'target/cat.png', 'name' => 'dog.png']));

        $moved = $events->of(ItemMoved::class);
        self::assertCount(3, $moved);
        self::assertSame(['cat.png', 'target/cat.png', false], [$moved[0]->from->value, $moved[0]->to->value, $moved[0]->isFolder]);
        self::assertSame(['docs', 'target/docs', true], [$moved[1]->from->value, $moved[1]->to->value, $moved[1]->isFolder]);
        self::assertSame(['target/cat.png', 'target/dog.png', false], [$moved[2]->from->value, $moved[2]->to->value, $moved[2]->isFolder]);
    }

    public function testDispatchesNothingWhenAMoveIsRefused(): void
    {
        $this->put('a.png', Images::png());
        $this->put('target/a.png', Images::png());
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);

        $this->send(Requests::post('move', ['paths' => ['a.png'], 'target' => 'target']));
        $this->send(Requests::post('rename', ['path' => 'a.png', 'name' => 'target']));

        self::assertSame([], $events->events);
    }

    // ---- copy

    public function testCopiesToAFreeName(): void
    {
        $this->put('cat.png', Images::png(6, 6));
        mkdir($this->root . '/sub');
        $this->put('sub/cat.png', Images::png(3, 3));
        $this->useLibrary();

        $response = $this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => 'sub']));
        $again = $this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => 'sub']));

        self::assertSame(['copied' => [['from' => 'cat.png', 'to' => 'sub/cat-2.png']]], $this->decode($response));
        self::assertSame(['copied' => [['from' => 'cat.png', 'to' => 'sub/cat-3.png']]], $this->decode($again));
        self::assertSame(3, getimagesize($this->root . '/sub/cat.png')[0]);
        self::assertSame(6, getimagesize($this->root . '/sub/cat-2.png')[0]);
        self::assertFileExists($this->root . '/cat.png');
    }

    public function testCopiesIntoTheSameFolder(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();

        $copied = $this->decode($this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => ''])));

        self::assertSame('cat-2.png', $copied['copied'][0]['to']);
    }

    public function testCopiesAFolderWithItsFiles(): void
    {
        $this->put('album/a.png', Images::png());
        $this->put('album/deep/b.txt', 'x');
        mkdir($this->root . '/target');
        $this->useLibrary();

        $response = $this->send(Requests::post('copy', ['paths' => ['album'], 'target' => 'target']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/target/album/a.png');
        self::assertFileExists($this->root . '/target/album/deep/b.txt');
        self::assertFileExists($this->root . '/album/a.png');
    }

    public function testCopyNeverCopiesAFolderIntoItself(): void
    {
        $this->put('docs/a.txt', 'x');
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('copy', ['paths' => ['docs'], 'target' => 'docs'])), 422, 'invalid_path');
        self::assertSame($before, $this->snapshot());
    }

    public function testCopyErrors(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('copy', ['paths' => ['missing.png'], 'target' => 'sub'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => 'nowhere'])), 404, 'not_found');
    }

    public function testCopyKeepsTheDetailsOfTheOriginalAndOfTheCopy(): void
    {
        $this->put('cat.png', Images::png());
        mkdir($this->root . '/sub');
        $this->useLibrary();
        $this->details('cat.png', 'A cat', 'cap');

        $this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => 'sub']));

        self::assertSame('A cat', $this->alt('', 'cat.png'));
        self::assertSame('A cat', $this->alt('sub', 'cat.png'));
    }

    // ---- delete

    public function testDeletesFilesAndFolders(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('dog.png', Images::png());
        $this->put('docs/deep/a.txt', 'x');
        $this->useLibrary();

        $response = $this->send(Requests::post('delete', ['paths' => ['cat.png', 'docs']]));

        self::assertSame(['deleted' => ['cat.png', 'docs']], $this->decode($response));
        self::assertFileDoesNotExist($this->root . '/cat.png');
        self::assertDirectoryDoesNotExist($this->root . '/docs');
        self::assertFileExists($this->root . '/dog.png');
    }

    public function testDeletesOnlyTheChosenFolderWhenItsContentsAreChosenToo(): void
    {
        $this->put('docs/a.txt', 'x');
        $this->useLibrary();

        $response = $this->send(Requests::post('delete', ['paths' => ['docs/a.txt', 'docs', 'docs']]));

        self::assertSame(['deleted' => ['docs']], $this->decode($response));
    }

    public function testDeleteOfAMissingPathDeletesNothingAtAll(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('delete', ['paths' => ['cat.png', 'missing.png']])), 404, 'not_found');
        self::assertSame($before, $this->snapshot());
    }

    public function testAcceptsFiveHundredPathsAndRefusesMore(): void
    {
        $this->useLibrary();
        $paths = array_map(static fn (int $number): string => 'f' . $number . '.png', range(1, 501));

        $this->assertError($this->send(Requests::post('delete', ['paths' => $paths])), 422, 'invalid_input');
        $this->assertError($this->send(Requests::post('delete', ['paths' => array_slice($paths, 0, 500)])), 404, 'not_found');
    }

    public function testDeleteRemovesTheDetailsAndThumbnailsToo(): void
    {
        $this->put('cat.png', Images::png(400, 400));
        $this->useLibrary();
        $this->details('cat.png', 'A cat');
        $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));

        $this->send(Requests::post('delete', ['paths' => ['cat.png']]));
        $this->put('cat.png', Images::png(400, 400));

        self::assertSame('', $this->alt('', 'cat.png'));
        self::assertDirectoryDoesNotExist($this->root . '/.blockberg/thumbnails/cat.png');
    }

    public function testDispatchesAnEventForEveryDeletedItem(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('docs/a.txt', 'x');
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);

        $this->send(Requests::post('delete', ['paths' => ['cat.png', 'docs']]));

        $deleted = $events->of(ItemDeleted::class);
        self::assertCount(2, $deleted);
        self::assertSame(['cat.png', false], [$deleted[0]->path->value, $deleted[0]->isFolder]);
        self::assertSame(['docs', true], [$deleted[1]->path->value, $deleted[1]->isFolder]);
    }

    public static function hiddenOrScriptPaths(): iterable
    {
        yield 'a script that was put in the folder' => ['evil.php'];
        yield 'a file of a type that is not allowed' => ['tool.exe'];
    }

    #[DataProvider('hiddenOrScriptPaths')]
    public function testCannotDeleteOrRenameWhatTheLibraryDoesNotShow(string $name): void
    {
        $this->put($name, 'x');
        $this->useLibrary();
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('delete', ['paths' => [$name]])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('rename', ['path' => $name, 'name' => 'ok.png'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('move', ['paths' => [$name], 'target' => ''])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('copy', ['paths' => [$name], 'target' => ''])), 404, 'not_found');
        self::assertSame($before, $this->snapshot());
    }
}
