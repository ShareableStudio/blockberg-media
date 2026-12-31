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

use Blockberg\Media\Details\DataDetailsStore;
use Blockberg\Media\Details\Details;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\MemoryDataStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DataDetailsStoreTest extends TestCase
{
    private MemoryDataStorage $data;

    private DataDetailsStore $store;

    protected function setUp(): void
    {
        $this->data = new MemoryDataStorage();
        $this->store = new DataDetailsStore($this->data);
    }

    private function path(string $value): StoragePath
    {
        return StoragePath::from($value);
    }

    private function set(string $path, string $alt, string $caption = ''): void
    {
        $this->store->set($this->path($path), new Details($alt, $caption));
    }

    private function alt(string $path): string
    {
        return $this->store->get($this->path($path))->alt;
    }

    public function testKeepsTheTextsOfAFile(): void
    {
        $this->set('album/cat.png', 'Con mèo "đẹp" / dễ thương', 'On a sofa');

        self::assertEquals(new Details('Con mèo "đẹp" / dễ thương', 'On a sofa'), $this->store->get($this->path('album/cat.png')));
        self::assertEquals(new Details(), $this->store->get($this->path('cat.png')));
    }

    /** So two requests for two files never write the same entry. */
    public function testEachFileHasAnEntryOfItsOwn(): void
    {
        $this->set('album/1.png', 'One');
        $this->set('album/2.png', 'Two');

        self::assertSame(['details:album/1.png:details.json', 'details:album/2.png:details.json'], $this->data->writes);
    }

    public function testEmptyTextsRemoveTheEntry(): void
    {
        $this->set('1.png', 'One');
        $this->set('2.png', 'Two');

        $this->set('1.png', '');

        self::assertSame('', $this->alt('1.png'));
        self::assertSame(['2.png'], $this->data->paths('details'));
    }

    public function testGetManyGivesDetailsForEveryFileWithOneCall(): void
    {
        $this->set('cat.png', 'A cat', 'On a sofa');
        $this->set('a/cat.png', 'In a');
        $this->data->reads = [];

        $details = $this->store->getMany(array_map($this->path(...), ['a/cat.png', 'none.png', 'cat.png']));

        self::assertEquals(['a/cat.png' => new Details('In a'), 'none.png' => new Details(), 'cat.png' => new Details('A cat', 'On a sofa')], $details);
        self::assertCount(1, $this->data->reads);
    }

    public function testGetManyOfNothingAsksForNothing(): void
    {
        self::assertSame([], $this->store->getMany([]));
        self::assertSame([], $this->data->reads);
    }

    public function testMovesAndCopiesTheTexts(): void
    {
        $this->set('a.png', 'A', 'cap');

        $this->store->copy($this->path('a.png'), $this->path('sub/copy.png'));
        $this->store->move($this->path('a.png'), $this->path('sub/moved.png'));

        self::assertSame('', $this->alt('a.png'));
        self::assertEquals(new Details('A', 'cap'), $this->store->get($this->path('sub/copy.png')));
        self::assertEquals(new Details('A', 'cap'), $this->store->get($this->path('sub/moved.png')));
    }

    public function testMovesCopiesAndDeletesTheTextsOfAFolder(): void
    {
        $this->set('album/1.png', 'One');
        $this->set('album/deep/2.png', 'Two');
        $this->set('album-2/3.png', 'Three');

        $this->store->copy($this->path('album'), $this->path('copy'));
        $this->store->move($this->path('album'), $this->path('trip'));

        self::assertSame(['', 'One', 'Two', 'One', 'Two', 'Three'], array_map(
            $this->alt(...),
            ['album/1.png', 'trip/1.png', 'trip/deep/2.png', 'copy/1.png', 'copy/deep/2.png', 'album-2/3.png'],
        ));
        $this->store->delete($this->path('trip'));
        self::assertSame(['album-2/3.png', 'copy/1.png', 'copy/deep/2.png'], $this->data->paths('details'));
    }

    public static function ways(): iterable
    {
        yield 'move' => ['move'];
        yield 'copy' => ['copy'];
    }

    #[DataProvider('ways')]
    public function testAFileWithoutTextsClearsWhatIsLeftAtTheNewPath(string $method): void
    {
        $this->set('b.png', 'Left over');

        $this->store->{$method}($this->path('a.png'), $this->path('b.png'));

        self::assertSame('', $this->alt('b.png'));
    }

    #[DataProvider('ways')]
    public function testAFolderClearsEverythingLeftAtTheNewPath(string $method): void
    {
        $this->set('from/1.png', 'New');
        $this->set('to/1.png', 'Left over');
        $this->set('to/2.png', 'Left over');

        $this->store->{$method}($this->path('from'), $this->path('to'));

        self::assertSame(['New', ''], [$this->alt('to/1.png'), $this->alt('to/2.png')]);
    }

    public function testMovingToTheSamePathKeepsTheTexts(): void
    {
        $this->set('a.png', 'A');

        $this->store->move($this->path('a.png'), $this->path('a.png'));

        self::assertSame('A', $this->alt('a.png'));
    }

    public static function damaged(): iterable
    {
        yield 'half a text' => ['{"alt":"Rescue'];
        yield 'nothing' => [''];
        yield 'a number' => ['5'];
    }

    #[DataProvider('damaged')]
    public function testDamagedTextsAreAnError(string $content): void
    {
        $this->data->write('details', $this->path('cat.png'), 'details.json', $content);

        $this->expectException(StorageException::class);

        $this->store->getMany([$this->path('dog.png'), $this->path('cat.png')]);
    }
}
