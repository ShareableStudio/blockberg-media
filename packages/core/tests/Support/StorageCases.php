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

namespace Blockberg\Media\Tests\Support;

use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;

/**
 * What every Storage has to do. Use it in the test of your own one, in any PHPUnit test case:
 *
 *     final class MyStorageTest extends TestCase
 *     {
 *         use StorageCases;
 *
 *         protected function storage(): Storage
 *         {
 *             return $this->storage ??= new MyStorage(...);
 *         }
 *     }
 *
 * storage() gives the same, at first empty storage during one test. Nothing else is assumed about it: files are put
 * in and looked at through the interface. A test that can also look behind it, as LocalStorageTest does on the disk,
 * overrides seedFile(), seedFolder() and the three assertions.
 */
trait StorageCases
{
    abstract protected function storage(): Storage;

    /** Puts a file in, with the folders it needs. */
    protected function seedFile(string $path, string $content): void
    {
        $this->seedFolder($this->storagePath($path)->parent()->value);
        $this->storage()->write($this->storagePath($path), $this->streamOf($content));
    }

    /** Creates a folder with the ones above it, unless it is there. */
    protected function seedFolder(string $path): void
    {
        $folder = $this->storagePath($path);
        if ($this->storage()->info($folder) === null) {
            $this->seedFolder($folder->parent()->value);
            $this->storage()->createFolder($folder);
        }
    }

    /** Without a content only that there is a file. */
    protected function assertFileAt(string $path, ?string $content = null): void
    {
        self::assertFalse($this->storage()->info($this->storagePath($path))?->isFolder, $path . ' is not a file.');
        if ($content !== null) {
            self::assertSame($content, $this->contentOf($path));
        }
    }

    protected function assertFolderAt(string $path): void
    {
        self::assertTrue($this->storage()->info($this->storagePath($path))?->isFolder, $path . ' is not a folder.');
    }

    protected function assertNothingAt(string $path): void
    {
        self::assertNull($this->storage()->info($this->storagePath($path)), $path . ' is still there.');
    }

    /** @return resource */
    private function streamOf(string $content)
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    private function storagePath(string $value): StoragePath
    {
        return StoragePath::from($value);
    }

    /** @return list<string> sorted */
    private function namesIn(string $folder = ''): array
    {
        $names = array_map(
            static fn ($item): string => $item->path->name(),
            $this->storage()->list($this->storagePath($folder)),
        );
        sort($names);

        return $names;
    }

    private function contentOf(string $path): string
    {
        $stream = $this->storage()->read($this->storagePath($path));
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    public function testWritesAndReadsAFile(): void
    {
        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('hello'));

        self::assertSame('hello', $this->contentOf('a.txt'));
        $info = $this->storage()->info($this->storagePath('a.txt'));
        self::assertNotNull($info);
        self::assertFalse($info->isFolder);
        self::assertSame(5, $info->size);
        self::assertEqualsWithDelta(time(), $info->modified, 5);
    }

    public function testWritesAFileBiggerThanOneChunk(): void
    {
        $content = random_bytes(3 * 1024 * 1024);

        $this->storage()->write($this->storagePath('big.bin'), $this->streamOf($content));

        self::assertSame(sha1($content), sha1($this->contentOf('big.bin')));
    }

    public function testDoesNotReplaceAFileByDefault(): void
    {
        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('first'));

        try {
            $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('second'));
            self::fail('A file was replaced.');
        } catch (ConflictException) {
            self::assertSame('first', $this->contentOf('a.txt'));
        }
    }

    public function testReplacesAFileWhenAsked(): void
    {
        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('first'));

        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('second'), replace: true);

        self::assertSame('second', $this->contentOf('a.txt'));
    }

    public function testReplaceCreatesTheFileWhenItIsNotThere(): void
    {
        $this->storage()->write($this->storagePath('new.txt'), $this->streamOf('x'), replace: true);

        self::assertSame('x', $this->contentOf('new.txt'));
    }

    public function testReplaceRefusesAFolderWithThatName(): void
    {
        $this->seedFolder('folder');

        $this->expectException(ConflictException::class);

        $this->storage()->write($this->storagePath('folder'), $this->streamOf('x'), replace: true);
    }

    public function testWriteNeedsAnExistingFolder(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage()->write($this->storagePath('missing/a.txt'), $this->streamOf('x'));
    }

    public function testWriteIntoAFileAsIfItWereAFolderIsNotFound(): void
    {
        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('x'));

        $this->expectException(NotFoundException::class);

        $this->storage()->write($this->storagePath('a.txt/b.txt'), $this->streamOf('x'));
    }

    public function testWriteRefusesTheMediaFolderItself(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage()->write(StoragePath::root(), $this->streamOf('x'));
    }

    public function testListOfAFileOrAMissingFolderIsNotFound(): void
    {
        $this->seedFile('a.txt', 'x');

        foreach (['a.txt', 'missing'] as $path) {
            try {
                $this->storage()->list($this->storagePath($path));
                self::fail($path . ' was listed.');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testInfoIsNullForAMissingPathAndAFolderForTheRoot(): void
    {
        self::assertNull($this->storage()->info($this->storagePath('missing')));
        self::assertNull($this->storage()->info($this->storagePath('missing/deeper.txt')));
        self::assertTrue($this->storage()->info(StoragePath::root())?->isFolder);
    }

    public function testReadOfAFolderOrAMissingFileIsNotFound(): void
    {
        $this->seedFolder('sub');

        foreach (['sub', 'missing.txt'] as $path) {
            try {
                $this->storage()->read($this->storagePath($path));
                self::fail($path . ' was read.');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testMovesAFile(): void
    {
        $this->seedFile('a.txt', 'content');
        $this->seedFolder('sub');

        $this->storage()->move($this->storagePath('a.txt'), $this->storagePath('sub/b.txt'));

        $this->assertNothingAt('a.txt');
        $this->assertFileAt('sub/b.txt', 'content');
    }

    public function testMoveDoesNotReplaceAFile(): void
    {
        $this->seedFile('a.txt', 'one');
        $this->seedFile('b.txt', 'two');

        try {
            $this->storage()->move($this->storagePath('a.txt'), $this->storagePath('b.txt'));
            self::fail('A file was replaced by a move.');
        } catch (ConflictException) {
            $this->assertFileAt('a.txt', 'one');
            $this->assertFileAt('b.txt', 'two');
        }
    }

    public function testMoveDoesNotReplaceAFolderOrMoveOntoOne(): void
    {
        $this->seedFolder('one');
        $this->seedFolder('two');
        $this->seedFile('f.txt', 'x');

        foreach ([['one', 'two'], ['f.txt', 'two']] as [$from, $to]) {
            try {
                $this->storage()->move($this->storagePath($from), $this->storagePath($to));
                self::fail($from . ' replaced ' . $to);
            } catch (ConflictException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertFileAt('f.txt');
    }

    public function testMoveOfAMissingPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage()->move($this->storagePath('missing.txt'), $this->storagePath('b.txt'));
    }

    public function testMoveIntoAMissingFolderIsNotFound(): void
    {
        $this->seedFile('a.txt', 'x');

        $this->expectException(NotFoundException::class);

        $this->storage()->move($this->storagePath('a.txt'), $this->storagePath('missing/b.txt'));
    }

    public function testMovesAFolderWithItsContents(): void
    {
        $this->seedFile('docs/deep/a.txt', 'x');

        $this->storage()->move($this->storagePath('docs'), $this->storagePath('papers'));

        $this->assertNothingAt('docs');
        $this->assertFileAt('papers/deep/a.txt', 'x');
    }

    public function testRefusesToMoveAFolderIntoItselfOrBelow(): void
    {
        $this->seedFile('docs/deep/a.txt', 'x');

        foreach (['docs/inside', 'docs/deep/inside'] as $target) {
            try {
                $this->storage()->move($this->storagePath('docs'), $this->storagePath($target));
                self::fail('A folder was moved into itself.');
            } catch (InvalidPathException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertFileAt('docs/deep/a.txt');
    }

    public function testMoveChangesTheCaseOfAName(): void
    {
        $this->seedFile('cat.jpg', 'x');

        $this->storage()->move($this->storagePath('cat.jpg'), $this->storagePath('Cat.jpg'));

        self::assertSame(['Cat.jpg'], $this->namesIn());
    }

    public function testMoveChangesTheCaseOfAFolderName(): void
    {
        $this->seedFile('docs/a.txt', 'x');

        $this->storage()->move($this->storagePath('docs'), $this->storagePath('Docs'));

        self::assertSame(['Docs'], $this->namesIn());
        self::assertSame(['a.txt'], $this->namesIn('Docs'));
    }

    public function testRefusesToMoveTheMediaFolder(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage()->move(StoragePath::root(), $this->storagePath('x'));
    }

    public function testCopiesAFileAndKeepsTheOriginal(): void
    {
        $this->seedFile('a.txt', 'content');

        $this->storage()->copy($this->storagePath('a.txt'), $this->storagePath('b.txt'));

        $this->assertFileAt('a.txt', 'content');
        $this->assertFileAt('b.txt', 'content');
    }

    public function testCopyDoesNotReplaceAFile(): void
    {
        $this->seedFile('a.txt', 'one');
        $this->seedFile('b.txt', 'two');

        try {
            $this->storage()->copy($this->storagePath('a.txt'), $this->storagePath('b.txt'));
            self::fail('A file was replaced by a copy.');
        } catch (ConflictException) {
            $this->assertFileAt('b.txt', 'two');
        }
    }

    public function testCopiesAFolderWithEverythingInIt(): void
    {
        $this->seedFile('docs/a.txt', 'one');
        $this->seedFile('docs/deep/b.txt', 'two');
        $this->seedFolder('docs/empty');

        $this->storage()->copy($this->storagePath('docs'), $this->storagePath('docs-copy'));

        $this->assertFileAt('docs-copy/a.txt', 'one');
        $this->assertFileAt('docs-copy/deep/b.txt', 'two');
        $this->assertFolderAt('docs-copy/empty');
        $this->assertFileAt('docs/a.txt');
    }

    public function testRefusesToCopyAFolderIntoItself(): void
    {
        $this->seedFile('docs/a.txt', 'one');

        try {
            $this->storage()->copy($this->storagePath('docs'), $this->storagePath('docs/copy'));
            self::fail('A folder was copied into itself.');
        } catch (InvalidPathException) {
            self::assertSame(['a.txt'], $this->namesIn('docs'));
        }
    }

    public function testCopyOfAMissingPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage()->copy($this->storagePath('missing.txt'), $this->storagePath('b.txt'));
    }

    public function testDeletesAFile(): void
    {
        $this->seedFile('a.txt', 'x');

        $this->storage()->delete($this->storagePath('a.txt'));

        $this->assertNothingAt('a.txt');
    }

    public function testDeletesAFolderWithEverythingInIt(): void
    {
        $this->seedFile('docs/deep/a.txt', 'x');
        $this->seedFile('docs/b.txt', 'x');
        $this->seedFile('keep.txt', 'x');

        $this->storage()->delete($this->storagePath('docs'));

        $this->assertNothingAt('docs');
        $this->assertFileAt('keep.txt');
    }

    public function testDeleteOfAMissingPathIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage()->delete($this->storagePath('missing.txt'));
    }

    public function testRefusesToDeleteTheMediaFolder(): void
    {
        $this->seedFile('a.txt', 'x');

        try {
            $this->storage()->delete(StoragePath::root());
            self::fail('The media folder was deleted.');
        } catch (InvalidPathException) {
            $this->assertFileAt('a.txt');
        }
    }

    public function testCreatesAFolder(): void
    {
        $this->storage()->createFolder($this->storagePath('new'));
        $this->storage()->createFolder($this->storagePath('new/deeper'));

        $this->assertFolderAt('new/deeper');
        self::assertTrue($this->storage()->info($this->storagePath('new'))?->isFolder);
    }

    public function testCreateFolderRefusesAnExistingNameOfAFileOrFolder(): void
    {
        $this->seedFolder('sub');
        $this->seedFile('a.txt', 'x');

        foreach (['sub', 'a.txt'] as $name) {
            try {
                $this->storage()->createFolder($this->storagePath($name));
                self::fail($name . ' was taken but a folder was made.');
            } catch (ConflictException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCreateFolderNeedsAnExistingParent(): void
    {
        $this->expectException(NotFoundException::class);

        $this->storage()->createFolder($this->storagePath('missing/new'));
    }

    public function testCreateFolderRefusesTheMediaFolder(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage()->createFolder(StoragePath::root());
    }

    public function testWritesAnEmptyFile(): void
    {
        $this->storage()->write($this->storagePath('empty.txt'), $this->streamOf(''));

        self::assertSame('', $this->contentOf('empty.txt'));
        self::assertSame(0, $this->storage()->info($this->storagePath('empty.txt'))?->size);
    }

    public function testAReplacedFileHasTheNewSize(): void
    {
        $this->seedFile('a.txt', 'a long first text');

        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('short'), replace: true);

        self::assertSame(5, $this->storage()->info($this->storagePath('a.txt'))?->size);
        self::assertSame(['a.txt'], $this->namesIn());
    }

    /** A storage may have no versions. When it has, the size of a picture is remembered by them. */
    public function testAReplacedFileHasAnotherVersionWhenThereAreVersions(): void
    {
        $this->seedFile('a.txt', 'first!');
        $before = $this->storage()->info($this->storagePath('a.txt'))?->version;

        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('second'), replace: true);

        $after = $this->storage()->info($this->storagePath('a.txt'))?->version;
        self::assertNotNull($before);
        self::assertTrue($before === '' ? $after === '' : !in_array($after, ['', $before], true), 'The version is ' . $after);
    }

    public function testDoesNotWriteAFileOverAFolder(): void
    {
        $this->seedFile('folder/a.txt', 'x');

        try {
            $this->storage()->write($this->storagePath('folder'), $this->streamOf('x'));
            self::fail('A file was written over a folder.');
        } catch (ConflictException) {
            $this->assertFileAt('folder/a.txt', 'x');
        }
    }

    public function testListsOnlyWhatIsDirectlyInTheFolder(): void
    {
        $this->seedFile('a.txt', 'abc');
        $this->seedFile('sub/b.txt', 'x');
        $this->seedFile('sub/deep/c.txt', 'x');
        $this->seedFolder('sub/empty');
        $this->seedFile('sub-2/d.txt', 'x');

        self::assertSame(['a.txt', 'sub', 'sub-2'], $this->namesIn());
        self::assertSame(['b.txt', 'deep', 'empty'], $this->namesIn('sub'));
        self::assertSame([], $this->namesIn('sub/empty'));
        self::assertSame('sub/deep/c.txt', $this->storage()->list($this->storagePath('sub/deep'))[0]->path->value);
    }

    public function testAnEmptyStorageHasAnEmptyMainFolder(): void
    {
        self::assertSame([], $this->storage()->list(StoragePath::root()));
    }

    public function testListAndInfoSayTheSameAboutAnItem(): void
    {
        $this->seedFile('sub/a.txt', 'abc');
        $this->seedFolder('sub/folder');

        $items = $this->storage()->list($this->storagePath('sub'));

        self::assertCount(2, $items);
        foreach ($items as $item) {
            self::assertEquals($this->storage()->info($item->path), $item);
            self::assertSame($item->path->name() === 'folder', $item->isFolder);
            self::assertSame($item->isFolder ? 0 : 3, $item->size);
        }
    }

    public function testKeepsNamesWithSpecialCharacters(): void
    {
        $names = ['Ảnh đẹp.jpg', 'a b.jpg', 'a+b.jpg', '50% & #1.jpg', 'a &amp; b.jpg', "it's.jpg", '2026'];
        foreach ($names as $name) {
            $this->seedFile('Thư mục 1+1/' . $name, 'of ' . $name);
        }

        $found = $this->namesIn('Thư mục 1+1');

        sort($names);
        self::assertSame($names, $found);
        foreach ($names as $name) {
            self::assertSame('of ' . $name, $this->contentOf('Thư mục 1+1/' . $name));
        }
    }

    public function testANameInAnotherCaseIsNotFound(): void
    {
        $this->seedFile('docs/cat.jpg', 'x');

        foreach (['docs/Cat.jpg', 'Docs/cat.jpg', 'Docs'] as $path) {
            self::assertNull($this->storage()->info($this->storagePath($path)), $path);
        }
        $this->expectException(NotFoundException::class);

        $this->storage()->read($this->storagePath('docs/Cat.jpg'));
    }

    public function testNothingIsBelowAFile(): void
    {
        $this->seedFile('a.txt', 'x');
        $this->seedFile('b.txt', 'x');

        self::assertNull($this->storage()->info($this->storagePath('a.txt/b.txt')));
        self::assertFalse($this->storage()->isTaken($this->storagePath('a.txt/b.txt')));
        foreach (['move', 'copy'] as $method) {
            try {
                $this->storage()->{$method}($this->storagePath('b.txt'), $this->storagePath('a.txt/b.txt'));
                self::fail($method . ' put a file below a file.');
            } catch (NotFoundException) {
                $this->assertFileAt('b.txt', 'x');
            }
        }
        $this->expectException(NotFoundException::class);

        $this->storage()->createFolder($this->storagePath('a.txt/folder'));
    }

    public function testANameIsTakenByAFileOrAFolderOnly(): void
    {
        $this->seedFile('a.txt', 'x');
        $this->seedFile('folder/b.txt', 'x');

        self::assertTrue($this->storage()->isTaken($this->storagePath('a.txt')));
        self::assertTrue($this->storage()->isTaken($this->storagePath('folder')));
        self::assertTrue($this->storage()->isTaken($this->storagePath('folder/b.txt')));
        self::assertTrue($this->storage()->isTaken(StoragePath::root()));
        self::assertFalse($this->storage()->isTaken($this->storagePath('free.txt')));
        self::assertFalse($this->storage()->isTaken($this->storagePath('fold')));
        self::assertFalse($this->storage()->isTaken($this->storagePath('missing/a.txt')));
    }

    public function testAFolderStaysWhenItsLastFileIsGone(): void
    {
        $this->seedFile('deleted/a.txt', 'x');
        $this->seedFile('moved/a.txt', 'x');

        $this->storage()->delete($this->storagePath('deleted/a.txt'));
        $this->storage()->move($this->storagePath('moved/a.txt'), $this->storagePath('a.txt'));

        $this->assertFolderAt('deleted');
        $this->assertFolderAt('moved');
        self::assertSame([], $this->namesIn('deleted'));
    }

    public function testMovesAnEmptyFolder(): void
    {
        $this->seedFolder('empty');
        $this->seedFolder('sub');

        $this->storage()->move($this->storagePath('empty'), $this->storagePath('sub/empty'));

        $this->assertNothingAt('empty');
        $this->assertFolderAt('sub/empty');
    }

    public function testAChangedFolderLeavesNamesThatOnlyBeginLikeIt(): void
    {
        foreach (['docs/a.txt', 'docs-2/a.txt', 'docs.txt', 'gone/a.txt', 'gone-2/a.txt'] as $path) {
            $this->seedFile($path, 'of ' . $path);
        }

        $this->storage()->move($this->storagePath('docs'), $this->storagePath('papers'));
        $this->storage()->delete($this->storagePath('gone'));

        self::assertSame(['docs-2', 'docs.txt', 'gone-2', 'papers'], $this->namesIn());
        $this->assertFileAt('docs-2/a.txt', 'of docs-2/a.txt');
        $this->assertFileAt('papers/a.txt', 'of docs/a.txt');
    }

    public function testCopyDoesNotReplaceOrFillAFolder(): void
    {
        $this->seedFile('one/a.txt', 'x');
        $this->seedFile('two/b.txt', 'x');
        $this->seedFile('f.txt', 'x');

        foreach ([['one', 'two'], ['f.txt', 'two'], ['one', 'f.txt']] as [$from, $to]) {
            try {
                $this->storage()->copy($this->storagePath($from), $this->storagePath($to));
                self::fail($from . ' was copied onto ' . $to);
            } catch (ConflictException) {
                self::assertSame(['b.txt'], $this->namesIn('two'));
            }
        }
        $this->assertFileAt('f.txt', 'x');
    }

    public function testCopyIntoAMissingFolderIsNotFound(): void
    {
        $this->seedFile('docs/a.txt', 'x');

        foreach (['docs', 'docs/a.txt'] as $from) {
            try {
                $this->storage()->copy($this->storagePath($from), $this->storagePath('missing/new'));
                self::fail($from . ' was copied into a missing folder.');
            } catch (NotFoundException) {
                $this->assertNothingAt('missing');
            }
        }
    }

    public function testChangingACopyLeavesTheOriginal(): void
    {
        $this->seedFile('a.txt', 'original');
        $this->storage()->copy($this->storagePath('a.txt'), $this->storagePath('b.txt'));

        $this->storage()->write($this->storagePath('b.txt'), $this->streamOf('changed'), replace: true);

        $this->assertFileAt('a.txt', 'original');
        $this->assertFileAt('b.txt', 'changed');
    }

    public function testRefusesToCopyTheMediaFolder(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->storage()->copy(StoragePath::root(), $this->storagePath('x'));
    }
}
