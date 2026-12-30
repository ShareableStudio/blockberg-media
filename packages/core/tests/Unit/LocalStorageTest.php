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

use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\MediaTestCase;

final class LocalStorageTest extends MediaTestCase
{
    private LocalStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = new LocalStorage($this->root);
    }

    /** @return resource */
    private function stream(string $content)
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    private function path(string $value): StoragePath
    {
        return StoragePath::from($value);
    }

    private function names(string $folder = ''): array
    {
        $names = array_map(
            static fn ($item): string => $item->path->name(),
            $this->storage->list($this->path($folder)),
        );
        sort($names);

        return $names;
    }

    private function contentOf(string $path): string
    {
        $stream = $this->storage->read($this->path($path));
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    public function testCreatesTheMediaFolderWhenItIsMissing(): void
    {
        $storage = new LocalStorage($this->base . '/new/deep/folder');

        self::assertDirectoryExists($this->base . '/new/deep/folder');
        self::assertSame([], $storage->list(StoragePath::root()));
    }

    public function testWritesAndReadsAFile(): void
    {
        $this->storage->write($this->path('a.txt'), $this->stream('hello'));

        self::assertSame('hello', $this->contentOf('a.txt'));
        $info = $this->storage->info($this->path('a.txt'));
        self::assertNotNull($info);
        self::assertFalse($info->isFolder);
        self::assertSame(5, $info->size);
        self::assertEqualsWithDelta(time(), $info->modified, 5);
    }

    public function testWritesAFileBiggerThanOneChunk(): void
    {
        $content = random_bytes(3 * 1024 * 1024);

        $this->storage->write($this->path('big.bin'), $this->stream($content));

        self::assertSame(sha1($content), sha1($this->contentOf('big.bin')));
    }

    public function testDoesNotReplaceAFileByDefault(): void
    {
        $this->storage->write($this->path('a.txt'), $this->stream('first'));

        try {
            $this->storage->write($this->path('a.txt'), $this->stream('second'));
            self::fail('A file was replaced.');
        } catch (ConflictException) {
            self::assertSame('first', $this->contentOf('a.txt'));
        }
    }

    public function testReplacesAFileWhenAsked(): void
    {
        $this->storage->write($this->path('a.txt'), $this->stream('first'));

        $this->storage->write($this->path('a.txt'), $this->stream('second'), replace: true);

        self::assertSame('second', $this->contentOf('a.txt'));
    }

    public function testReplaceCreatesTheFileWhenItIsNotThere(): void
    {
        $this->storage->write($this->path('new.txt'), $this->stream('x'), replace: true);

        self::assertSame('x', $this->contentOf('new.txt'));
    }

    public function testReplaceRefusesAFolderWithThatName(): void
    {
        mkdir($this->root . '/folder');

        $this->expectException(ConflictException::class);

        $this->storage->write($this->path('folder'), $this->stream('x'), replace: true);
    }

    public function testLeavesNoTemporaryFileAfterAConflict(): void
    {
        $this->storage->write($this->path('a.txt'), $this->stream('first'));

        try {
            $this->storage->write($this->path('a.txt'), $this->stream('second'));
        } catch (ConflictException) {
        }

        self::assertSame(['.htaccess', 'a.txt'], array_values(array_diff(scandir($this->root), ['.', '..'])));
    }

    public function testLeavesNoTemporaryFileOrHalfFileWhenTheFolderCannotBeWritten(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('The root user can write to any folder.');
        }
        mkdir($this->root . '/locked');
        chmod($this->root . '/locked', 0o555);

        try {
            $this->storage->write($this->path('locked/a.txt'), $this->stream('x'));
            self::fail('A write into a locked folder worked.');
        } catch (StorageException) {
            $this->addToAssertionCount(1);
        } finally {
            chmod($this->root . '/locked', 0o755);
        }

        self::assertSame([], array_values(array_diff(scandir($this->root . '/locked'), ['.', '..'])));
    }

    public function testWriteNeedsAnExistingFolder(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage->write($this->path('missing/a.txt'), $this->stream('x'));
    }

    public function testWriteIntoAFileAsIfItWereAFolderIsNotFound(): void
    {
        $this->storage->write($this->path('a.txt'), $this->stream('x'));

        $this->expectException(NotFoundException::class);

        $this->storage->write($this->path('a.txt/b.txt'), $this->stream('x'));
    }

    public function testWriteRefusesTheMediaFolderItself(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage->write(StoragePath::root(), $this->stream('x'));
    }

    public function testListsFilesAndFoldersWithoutHiddenOnesOrLinks(): void
    {
        $this->put('a.txt', 'abc');
        mkdir($this->root . '/sub');
        $this->put('sub/b.txt', 'x');
        $this->put('.hidden', 'x');
        symlink($this->outside, $this->root . '/link');

        $items = $this->storage->list(StoragePath::root());

        self::assertSame(['a.txt', 'sub'], $this->names());
        $byName = [];
        foreach ($items as $item) {
            $byName[$item->path->name()] = $item;
        }
        self::assertTrue($byName['sub']->isFolder);
        self::assertSame(0, $byName['sub']->size);
        self::assertSame(3, $byName['a.txt']->size);
        self::assertSame(['b.txt'], $this->names('sub'));
        self::assertSame('sub/b.txt', $this->storage->list($this->path('sub'))[0]->path->value);
    }

    public function testListOfAFileOrAMissingFolderIsNotFound(): void
    {
        $this->put('a.txt', 'x');

        foreach (['a.txt', 'missing'] as $path) {
            try {
                $this->storage->list($this->path($path));
                self::fail($path . ' was listed.');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testInfoIsNullForAMissingPathAndAFolderForTheRoot(): void
    {
        self::assertNull($this->storage->info($this->path('missing')));
        self::assertNull($this->storage->info($this->path('missing/deeper.txt')));
        self::assertTrue($this->storage->info(StoragePath::root())?->isFolder);
    }

    public function testReadOfAFolderOrAMissingFileIsNotFound(): void
    {
        mkdir($this->root . '/sub');

        foreach (['sub', 'missing.txt'] as $path) {
            try {
                $this->storage->read($this->path($path));
                self::fail($path . ' was read.');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testMovesAFile(): void
    {
        $this->put('a.txt', 'content');
        mkdir($this->root . '/sub');

        $this->storage->move($this->path('a.txt'), $this->path('sub/b.txt'));

        self::assertFileDoesNotExist($this->root . '/a.txt');
        self::assertSame('content', file_get_contents($this->root . '/sub/b.txt'));
    }

    public function testMoveDoesNotReplaceAFile(): void
    {
        $this->put('a.txt', 'one');
        $this->put('b.txt', 'two');

        try {
            $this->storage->move($this->path('a.txt'), $this->path('b.txt'));
            self::fail('A file was replaced by a move.');
        } catch (ConflictException) {
            self::assertSame('one', file_get_contents($this->root . '/a.txt'));
            self::assertSame('two', file_get_contents($this->root . '/b.txt'));
        }
    }

    public function testMoveDoesNotReplaceAFolderOrMoveOntoOne(): void
    {
        mkdir($this->root . '/one');
        mkdir($this->root . '/two');
        $this->put('f.txt', 'x');

        foreach ([['one', 'two'], ['f.txt', 'two']] as [$from, $to]) {
            try {
                $this->storage->move($this->path($from), $this->path($to));
                self::fail($from . ' replaced ' . $to);
            } catch (ConflictException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertFileExists($this->root . '/f.txt');
    }

    public function testMoveOfAMissingPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage->move($this->path('missing.txt'), $this->path('b.txt'));
    }

    public function testMoveIntoAMissingFolderIsNotFound(): void
    {
        $this->put('a.txt', 'x');

        $this->expectException(NotFoundException::class);

        $this->storage->move($this->path('a.txt'), $this->path('missing/b.txt'));
    }

    public function testMovesAFolderWithItsContents(): void
    {
        $this->put('docs/deep/a.txt', 'x');

        $this->storage->move($this->path('docs'), $this->path('papers'));

        self::assertDirectoryDoesNotExist($this->root . '/docs');
        self::assertSame('x', file_get_contents($this->root . '/papers/deep/a.txt'));
    }

    public function testRefusesToMoveAFolderIntoItselfOrBelow(): void
    {
        $this->put('docs/deep/a.txt', 'x');

        foreach (['docs/inside', 'docs/deep/inside'] as $target) {
            try {
                $this->storage->move($this->path('docs'), $this->path($target));
                self::fail('A folder was moved into itself.');
            } catch (InvalidPathException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertFileExists($this->root . '/docs/deep/a.txt');
    }

    public function testMoveChangesTheCaseOfAName(): void
    {
        $this->put('cat.jpg', 'x');

        $this->storage->move($this->path('cat.jpg'), $this->path('Cat.jpg'));

        self::assertSame(['Cat.jpg'], $this->names());
    }

    public function testMoveChangesTheCaseOfAFolderName(): void
    {
        $this->put('docs/a.txt', 'x');

        $this->storage->move($this->path('docs'), $this->path('Docs'));

        self::assertSame(['Docs'], $this->names());
        self::assertSame(['a.txt'], $this->names('Docs'));
    }

    public function testRefusesToMoveTheMediaFolder(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage->move(StoragePath::root(), $this->path('x'));
    }

    public function testCopiesAFileAndKeepsTheOriginal(): void
    {
        $this->put('a.txt', 'content');

        $this->storage->copy($this->path('a.txt'), $this->path('b.txt'));

        self::assertSame('content', file_get_contents($this->root . '/a.txt'));
        self::assertSame('content', file_get_contents($this->root . '/b.txt'));
    }

    public function testCopyDoesNotReplaceAFile(): void
    {
        $this->put('a.txt', 'one');
        $this->put('b.txt', 'two');

        try {
            $this->storage->copy($this->path('a.txt'), $this->path('b.txt'));
            self::fail('A file was replaced by a copy.');
        } catch (ConflictException) {
            self::assertSame('two', file_get_contents($this->root . '/b.txt'));
        }
    }

    public function testCopiesAFolderWithEverythingInIt(): void
    {
        $this->put('docs/a.txt', 'one');
        $this->put('docs/deep/b.txt', 'two');
        mkdir($this->root . '/docs/empty');

        $this->storage->copy($this->path('docs'), $this->path('docs-copy'));

        self::assertSame('one', file_get_contents($this->root . '/docs-copy/a.txt'));
        self::assertSame('two', file_get_contents($this->root . '/docs-copy/deep/b.txt'));
        self::assertDirectoryExists($this->root . '/docs-copy/empty');
        self::assertFileExists($this->root . '/docs/a.txt');
    }

    public function testRefusesToCopyAFolderIntoItself(): void
    {
        $this->put('docs/a.txt', 'one');

        try {
            $this->storage->copy($this->path('docs'), $this->path('docs/copy'));
            self::fail('A folder was copied into itself.');
        } catch (InvalidPathException) {
            self::assertSame(['a.txt'], $this->names('docs'));
        }
    }

    public function testCopyOfAMissingPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage->copy($this->path('missing.txt'), $this->path('b.txt'));
    }

    public function testDeletesAFile(): void
    {
        $this->put('a.txt', 'x');

        $this->storage->delete($this->path('a.txt'));

        self::assertFileDoesNotExist($this->root . '/a.txt');
    }

    public function testDeletesAFolderWithEverythingInIt(): void
    {
        $this->put('docs/deep/a.txt', 'x');
        $this->put('docs/b.txt', 'x');
        $this->put('keep.txt', 'x');

        $this->storage->delete($this->path('docs'));

        self::assertDirectoryDoesNotExist($this->root . '/docs');
        self::assertFileExists($this->root . '/keep.txt');
    }

    public function testDeleteOfAMissingPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage->delete($this->path('missing.txt'));
    }

    public function testRefusesToDeleteTheMediaFolder(): void
    {
        $this->put('a.txt', 'x');

        try {
            $this->storage->delete(StoragePath::root());
            self::fail('The media folder was deleted.');
        } catch (InvalidPathException) {
            self::assertFileExists($this->root . '/a.txt');
        }
    }

    public function testCreatesAFolder(): void
    {
        $this->storage->createFolder($this->path('new'));
        $this->storage->createFolder($this->path('new/deeper'));

        self::assertDirectoryExists($this->root . '/new/deeper');
        self::assertTrue($this->storage->info($this->path('new'))?->isFolder);
    }

    public function testCreateFolderRefusesAnExistingNameOfAFileOrFolder(): void
    {
        mkdir($this->root . '/sub');
        $this->put('a.txt', 'x');

        foreach (['sub', 'a.txt'] as $name) {
            try {
                $this->storage->createFolder($this->path($name));
                self::fail($name . ' was taken but a folder was made.');
            } catch (ConflictException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCreateFolderNeedsAnExistingParent(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage->createFolder($this->path('missing/new'));
    }

    public function testCreateFolderRefusesTheMediaFolder(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage->createFolder(StoragePath::root());
    }
}
