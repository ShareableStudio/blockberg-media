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

use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\StoragePath;

/**
 * What every DataStorage has to do. Use it in the test of your own one, in any PHPUnit test case:
 *
 *     final class MyDataStorageTest extends TestCase
 *     {
 *         use DataStorageCases;
 *
 *         protected function dataStorage(): DataStorage
 *         {
 *             return $this->data ??= new MyDataStorage(...);
 *         }
 *     }
 *
 * dataStorage() gives the same, at first empty storage during one test. Nothing else is assumed about it.
 */
trait DataStorageCases
{
    abstract protected function dataStorage(): DataStorage;

    private function dataPath(string $value): StoragePath
    {
        return StoragePath::from($value);
    }

    private function writeData(string $path, string $content, string $area = 'texts', string $name = 'data.json'): void
    {
        $this->dataStorage()->write($area, $this->dataPath($path), $name, $content);
    }

    private function readData(string $path, string $area = 'texts', string $name = 'data.json'): ?string
    {
        return $this->dataStorage()->read($area, $this->dataPath($path), $name);
    }

    public function testDataThatWasNeverWrittenIsNull(): void
    {
        $this->writeData('album/cat.jpg', 'x');

        self::assertNull($this->readData(''));
        self::assertNull($this->readData('album'));
        self::assertNull($this->readData('album/dog.jpg'));
        self::assertNull($this->readData('album/cat.jpg', name: 'other.json'));
        self::assertNull($this->readData('album/cat.jpg', area: 'other'));
    }

    public function testKeepsDataOfFilesFoldersAndTheMainFolder(): void
    {
        foreach (['', 'album', 'album/cat.jpg', 'album/deep/dog.jpg'] as $path) {
            $this->writeData($path, 'of ' . $path);
        }

        foreach (['', 'album', 'album/cat.jpg', 'album/deep/dog.jpg'] as $path) {
            self::assertSame('of ' . $path, $this->readData($path));
        }
    }

    public function testKeepsDataByteByByte(): void
    {
        $bytes = implode('', array_map(chr(...), range(0, 255))) . "\r\n\0";

        $this->writeData('cat.jpg', $bytes);

        self::assertSame($bytes, $this->readData('cat.jpg'));
    }

    public function testEmptyDataIsNotTheSameAsNone(): void
    {
        $this->writeData('cat.jpg', '');

        self::assertSame('', $this->readData('cat.jpg'));
    }

    public function testKeepsDataOfNamesWithSpecialCharacters(): void
    {
        $paths = ['Ảnh đẹp/con mèo.jpg', 'a+b & c/50% #1.jpg', 'a b & c/50% #1.jpg', 'a &amp; c/1.jpg', '2026/1.jpg'];
        foreach ($paths as $path) {
            $this->writeData($path, 'of ' . $path);
        }

        foreach ($paths as $path) {
            self::assertSame('of ' . $path, $this->readData($path));
        }
    }

    public function testWritingAgainReplacesTheData(): void
    {
        $this->writeData('cat.jpg', 'a long first text');

        $this->writeData('cat.jpg', 'second');

        self::assertSame('second', $this->readData('cat.jpg'));
    }

    public function testKeepsAreasAndNamesApart(): void
    {
        $this->writeData('cat.jpg', 'one', 'texts', 'a');
        $this->writeData('cat.jpg', 'two', 'texts', 'b');
        $this->writeData('cat.jpg', 'three', 'pictures', 'a');

        self::assertSame('one', $this->readData('cat.jpg', 'texts', 'a'));
        self::assertSame('two', $this->readData('cat.jpg', 'texts', 'b'));
        self::assertSame('three', $this->readData('cat.jpg', 'pictures', 'a'));
    }

    public function testDataOfAFolderIsNotTheDataOfAFileInItWithThatName(): void
    {
        $this->writeData('album', 'of the folder', name: 'cat.jpg');
        $this->writeData('album/cat.jpg', 'of the file');

        self::assertSame('of the folder', $this->readData('album', name: 'cat.jpg'));
        $this->dataStorage()->delete('texts', $this->dataPath('album/cat.jpg'));

        self::assertSame('of the folder', $this->readData('album', name: 'cat.jpg'));
        self::assertNull($this->readData('album/cat.jpg'));
    }

    public function testDeletesAllDataOfAPathInOneAreaOnly(): void
    {
        $this->writeData('cat.jpg', '1', name: 'a');
        $this->writeData('cat.jpg', '2', name: 'b');
        $this->writeData('cat.jpg', 'keep', area: 'other');

        $this->dataStorage()->delete('texts', $this->dataPath('cat.jpg'));

        self::assertNull($this->readData('cat.jpg', name: 'a'));
        self::assertNull($this->readData('cat.jpg', name: 'b'));
        self::assertSame('keep', $this->readData('cat.jpg', area: 'other'));
    }

    public function testDeletesTheDataOfEverythingBelowAFolder(): void
    {
        foreach (['', 'album', 'album/cat.jpg', 'album/deep/dog.jpg', 'album-2/cat.jpg', 'album.jpg'] as $path) {
            $this->writeData($path, 'of ' . $path);
        }

        $this->dataStorage()->delete('texts', $this->dataPath('album'));

        foreach (['album', 'album/cat.jpg', 'album/deep/dog.jpg'] as $path) {
            self::assertNull($this->readData($path), $path);
        }
        foreach (['', 'album-2/cat.jpg', 'album.jpg'] as $path) {
            self::assertSame('of ' . $path, $this->readData($path));
        }
    }

    public function testDeletingWhatHasNoDataDoesNothing(): void
    {
        $this->writeData('cat.jpg', 'keep');

        $this->dataStorage()->delete('texts', $this->dataPath('missing/dog.jpg'));

        self::assertSame('keep', $this->readData('cat.jpg'));
    }

    public function testMovesTheDataOfAFolderAndEverythingBelowIt(): void
    {
        foreach (['album', 'album/cat.jpg', 'album/deep/dog.jpg', 'album-2/cat.jpg'] as $path) {
            $this->writeData($path, 'of ' . $path);
        }
        $this->writeData('album/cat.jpg', 'stays', area: 'other');

        $this->dataStorage()->move('texts', $this->dataPath('album'), $this->dataPath('new/place'));

        self::assertSame('of album', $this->readData('new/place'));
        self::assertSame('of album/cat.jpg', $this->readData('new/place/cat.jpg'));
        self::assertSame('of album/deep/dog.jpg', $this->readData('new/place/deep/dog.jpg'));
        foreach (['album', 'album/cat.jpg', 'album/deep/dog.jpg'] as $path) {
            self::assertNull($this->readData($path), $path);
        }
        self::assertSame('of album-2/cat.jpg', $this->readData('album-2/cat.jpg'));
        self::assertSame('stays', $this->readData('album/cat.jpg', area: 'other'));
    }

    public function testMovingReplacesAllDataAtTheNewPath(): void
    {
        $this->writeData('from/cat.jpg', 'new');
        $this->writeData('to/cat.jpg', 'old');
        $this->writeData('to/left-over.jpg', 'old');

        $this->dataStorage()->move('texts', $this->dataPath('from'), $this->dataPath('to'));

        self::assertSame('new', $this->readData('to/cat.jpg'));
        self::assertNull($this->readData('to/left-over.jpg'));
    }

    public function testMovingWhatHasNoDataLeavesTheDataAtTheNewPath(): void
    {
        $this->writeData('to/cat.jpg', 'keep');

        $this->dataStorage()->move('texts', $this->dataPath('missing'), $this->dataPath('to'));

        self::assertSame('keep', $this->readData('to/cat.jpg'));
    }

    public function testMovesTheDataWhenOnlyTheCaseOfTheNameChanges(): void
    {
        $this->writeData('album/cat.jpg', 'x');

        $this->dataStorage()->move('texts', $this->dataPath('album'), $this->dataPath('Album'));

        self::assertSame('x', $this->readData('Album/cat.jpg'));
    }

    public function testCopiesTheDataOfAFolderAndKeepsTheOriginal(): void
    {
        foreach (['album', 'album/cat.jpg', 'album/deep/dog.jpg', 'album-2/cat.jpg'] as $path) {
            $this->writeData($path, 'of ' . $path);
        }
        $this->writeData('album/cat.jpg', 'not copied', area: 'other');

        $this->dataStorage()->copy('texts', $this->dataPath('album'), $this->dataPath('new/place'));

        foreach (['', '/cat.jpg', '/deep/dog.jpg'] as $below) {
            self::assertSame('of album' . $below, $this->readData('album' . $below));
            self::assertSame('of album' . $below, $this->readData('new/place' . $below));
        }
        self::assertNull($this->readData('new/place/cat.jpg', area: 'other'));
    }

    public function testChangingACopyOfDataLeavesTheOriginal(): void
    {
        $this->writeData('cat.jpg', 'original');
        $this->dataStorage()->copy('texts', $this->dataPath('cat.jpg'), $this->dataPath('cat-2.jpg'));

        $this->writeData('cat-2.jpg', 'changed');

        self::assertSame('original', $this->readData('cat.jpg'));
        self::assertSame('changed', $this->readData('cat-2.jpg'));
    }

    public function testCopyingWhatHasNoDataDoesNothing(): void
    {
        $this->writeData('to/cat.jpg', 'keep');

        $this->dataStorage()->copy('texts', $this->dataPath('missing'), $this->dataPath('to'));

        self::assertSame('keep', $this->readData('to/cat.jpg'));
    }

    public function testCopyingReplacesTheSameDataAndKeepsOtherDataThere(): void
    {
        $this->writeData('from/cat.jpg', 'new');
        $this->writeData('to/cat.jpg', 'old');
        $this->writeData('to/dog.jpg', 'keep');

        $this->dataStorage()->copy('texts', $this->dataPath('from'), $this->dataPath('to'));

        self::assertSame('new', $this->readData('to/cat.jpg'));
        self::assertSame('keep', $this->readData('to/dog.jpg'));
    }

    /** @param list<string> $paths */
    private function readManyData(array $paths): array
    {
        $contents = $this->dataStorage()->readMany('texts', array_map($this->dataPath(...), $paths), 'data.json');
        ksort($contents, SORT_STRING);

        return $contents;
    }

    public function testReadsTheDataOfManyPathsAndLeavesOutTheOnesWithout(): void
    {
        foreach (['cat.jpg', 'album/1.jpg', 'album/3.jpg', 'album/deep/1.jpg', 'album/not-asked.jpg'] as $path) {
            $this->writeData($path, 'of ' . $path);
        }
        $this->writeData('album/2.jpg', 'another area', area: 'other');
        $this->writeData('album/4.jpg', 'another name', name: 'other.json');

        self::assertSame([
            'album/1.jpg' => 'of album/1.jpg',
            'album/3.jpg' => 'of album/3.jpg',
            'album/deep/1.jpg' => 'of album/deep/1.jpg',
            'cat.jpg' => 'of cat.jpg',
        ], $this->readManyData(['album/1.jpg', 'album/2.jpg', 'album/3.jpg', 'album/4.jpg', 'album/deep/1.jpg', 'cat.jpg', 'missing/1.jpg']));
    }

    public function testReadsTheDataOfAFewPaths(): void
    {
        $this->writeData('album/1.jpg', 'one');

        self::assertSame([], $this->readManyData([]));
        self::assertSame(['album/1.jpg' => 'one'], $this->readManyData(['album/1.jpg']));
        self::assertSame(['album/1.jpg' => 'one'], $this->readManyData(['album/2.jpg', 'album/1.jpg']));
    }

    public function testReadsManyWithSpecialCharactersOrEmptyData(): void
    {
        $paths = ['Ảnh & đẹp/a+b.jpg', 'Ảnh & đẹp/50% #1.jpg', 'Ảnh & đẹp/a &amp; b.jpg', 'Ảnh & đẹp/a b.jpg'];
        foreach ($paths as $path) {
            $this->writeData($path, 'of ' . $path);
        }
        $this->writeData('Ảnh & đẹp/empty.jpg', '');
        $expected = array_combine($paths, array_map(static fn (string $path): string => 'of ' . $path, $paths)) + ['Ảnh & đẹp/empty.jpg' => ''];
        ksort($expected, SORT_STRING);

        self::assertSame($expected, $this->readManyData([...$paths, 'Ảnh & đẹp/empty.jpg', 'Ảnh & đẹp/none.jpg']));
    }

    public function testReadsManyWithFoldersAndTheMainFolder(): void
    {
        $this->writeData('', 'main');
        foreach (['a', 'b', 'c'] as $path) {
            $this->writeData($path, 'of ' . $path);
        }

        self::assertSame(['' => 'main', 'a' => 'of a', 'b' => 'of b', 'c' => 'of c'], $this->readManyData(['', 'a', 'b', 'c']));
    }
}
