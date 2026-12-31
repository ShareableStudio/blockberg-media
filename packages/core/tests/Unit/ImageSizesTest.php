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

use Blockberg\Media\Image\ImageSizes;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;
use Blockberg\Media\Tests\Support\MemoryDataStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageSizesTest extends TestCase
{
    private MemoryDataStorage $data;

    /** @var list<string> the pictures that were opened */
    private array $measured = [];

    protected function setUp(): void
    {
        $this->data = new MemoryDataStorage();
    }

    private function item(string $path, int $size = 100, int $modified = 1_700_000_000): StoredItem
    {
        return new StoredItem(StoragePath::from($path), false, $size, $modified);
    }

    /**
     * Asks a new object, as the next request would.
     *
     * @param array{int, int}|null $answer the size every picture has when it is opened now
     *
     * @return array<string, ?array{int, int}>
     */
    private function sizes(?array $answer, StoredItem ...$items): array
    {
        $this->measured = [];

        return (new ImageSizes($this->data))->of(array_values($items), function (StoredItem $item) use ($answer): ?array {
            $this->measured[] = $item->path->value;

            return $answer;
        });
    }

    public function testMeasuresAPictureOnlyTheFirstTime(): void
    {
        self::assertSame(['cat.png' => [8, 4]], $this->sizes([8, 4], $this->item('cat.png')));
        self::assertSame(['cat.png'], $this->measured);

        self::assertSame(['cat.png' => [8, 4]], $this->sizes([1, 1], $this->item('cat.png')));
        self::assertSame([], $this->measured);
    }

    public function testRemembersThatAPictureCannotBeRead(): void
    {
        self::assertSame(['bad.png' => null], $this->sizes(null, $this->item('bad.png')));

        self::assertSame(['bad.png' => null], $this->sizes([1, 1], $this->item('bad.png')));
        self::assertSame([], $this->measured);
    }

    public static function changes(): iterable
    {
        yield 'another time' => [100, 1_700_000_001];
        yield 'an older time' => [100, 1_600_000_000];
        yield 'another number of bytes' => [101, 1_700_000_000];
    }

    #[DataProvider('changes')]
    public function testMeasuresAChangedPictureAgain(int $size, int $modified): void
    {
        $this->sizes([8, 4], $this->item('cat.png'));

        self::assertSame(['cat.png' => [4, 8]], $this->sizes([4, 8], $this->item('cat.png', $size, $modified)));
        self::assertSame(['cat.png'], $this->measured);
        self::assertSame(['cat.png' => [4, 8]], $this->sizes([1, 1], $this->item('cat.png', $size, $modified)));
    }

    public function testMeasuresOnlyThePicturesThatAreNew(): void
    {
        $this->sizes([8, 4], $this->item('a.png'));

        self::assertSame(['a.png' => [8, 4], 'b.png' => [2, 2]], $this->sizes([2, 2], $this->item('a.png'), $this->item('b.png')));
        self::assertSame(['b.png'], $this->measured);
    }

    public function testKeepsWhatItKnowsOfPicturesThatAreNotAskedFor(): void
    {
        $this->sizes([8, 4], $this->item('a.png'));
        $this->sizes([2, 2], $this->item('b.png'));

        self::assertSame(['a.png' => [8, 4]], $this->sizes([1, 1], $this->item('a.png')));
    }

    public function testKeepsPicturesWithTheSameNameInTwoFoldersApart(): void
    {
        $this->sizes([1, 1], $this->item('a/cat.png'));
        $this->sizes([2, 2], $this->item('b/cat.png'));
        $this->sizes([3, 3], $this->item('cat.png'));

        $sizes = $this->sizes([9, 9], $this->item('b/cat.png'), $this->item('cat.png'), $this->item('a/cat.png'));

        ksort($sizes);
        self::assertSame(['a/cat.png' => [1, 1], 'b/cat.png' => [2, 2], 'cat.png' => [3, 3]], $sizes);
    }

    public function testReadsAndWritesTheListOfEachFolderOnce(): void
    {
        $this->sizes([1, 1], $this->item('a/1.png'), $this->item('b/1.png'), $this->item('a/2.png'), $this->item('b/2.png'));

        self::assertSame(['sizes:a:sizes.json', 'sizes:b:sizes.json'], $this->data->reads);
        self::assertSame($this->data->reads, $this->data->writes);
    }

    public function testWritesNothingWhenNothingIsNew(): void
    {
        $this->sizes([1, 1], $this->item('a.png'));
        $this->data->writes = [];

        $this->sizes([1, 1], $this->item('a.png'));

        self::assertSame([], $this->data->writes);
    }

    public function testTouchesNothingWithoutPictures(): void
    {
        self::assertSame([], $this->sizes([1, 1]));
        self::assertSame([[], []], [$this->data->reads, $this->data->writes]);
    }

    public static function damaged(): iterable
    {
        yield 'half a file' => ['{"cat.png":["1700'];
        yield 'nothing' => [''];
        yield 'a number' => ['5'];
        yield 'an entry that is a number' => ['{"cat.png":5}'];
        yield 'an entry that is empty' => ['{"cat.png":[]}'];
        yield 'an entry without a version' => ['{"cat.png":{"1":1,"2":1}}'];
    }

    #[DataProvider('damaged')]
    public function testADamagedListIsMadeAgain(string $content): void
    {
        $this->data->write('sizes', StoragePath::root(), 'sizes.json', $content);

        self::assertSame(['cat.png' => [8, 4]], $this->sizes([8, 4], $this->item('cat.png')));
        self::assertSame(['cat.png' => [8, 4]], $this->sizes([1, 1], $this->item('cat.png')));
        self::assertSame([], $this->measured);
    }

    public function testKeepsNamesThatLookLikeNumbersOrHaveSpecialCharacters(): void
    {
        $names = ['0', '2026', "Ảnh 'đẹp' 1.png"];
        foreach ($names as $number => $name) {
            $this->sizes([$number + 1, 5], $this->item($name));
        }

        foreach ($names as $number => $name) {
            self::assertSame([[$number + 1, 5]], array_values($this->sizes([9, 9], $this->item($name))), $name);
        }
        self::assertSame([], $this->measured);
    }

    public function testForgetsAFolderAndEverythingBelowIt(): void
    {
        foreach (['album/1.png', 'album/deep/2.png', 'album-2/3.png'] as $path) {
            $this->sizes([8, 4], $this->item($path));
        }

        (new ImageSizes($this->data))->forget(StoragePath::from('album'));

        self::assertSame(['album-2'], $this->data->paths('sizes'));
        self::assertSame(['album/1.png' => [2, 2]], $this->sizes([2, 2], $this->item('album/1.png')));
    }

    public function testAPictureWithAVersionIsKnownByItAlone(): void
    {
        $item = static fn (string $version, int $modified): StoredItem => new StoredItem(StoragePath::from('cat.png'), false, 100, $modified, $version);
        $this->sizes([8, 4], $item('one', 1_700_000_000));

        self::assertSame(['cat.png' => [8, 4]], $this->sizes([1, 1], $item('one', 1_800_000_000)), 'The same content with another time.');
        self::assertSame([], $this->measured);
        self::assertSame(['cat.png' => [4, 8]], $this->sizes([4, 8], $item('two', 1_700_000_000)), 'Another content in the same second.');
        self::assertSame(['cat.png'], $this->measured);
    }

    public function testAListThatCannotBeWrittenIsNoError(): void
    {
        $this->data->brokenArea = 'sizes';

        self::assertSame(['cat.png' => [8, 4]], $this->sizes([8, 4], $this->item('cat.png')));
        self::assertSame([], $this->data->writes);
    }
}
