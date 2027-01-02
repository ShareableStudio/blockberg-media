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

use Blockberg\Media\Details\Details;
use Blockberg\Media\Details\JsonDetailsStore;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\MediaTestCase;

final class JsonDetailsStoreTest extends MediaTestCase
{
    private JsonDetailsStore $store;

    private string $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->data = $this->base . '/data';
        $this->store = new JsonDetailsStore(new PrivateFiles($this->data));
    }

    private function path(string $value): StoragePath
    {
        return StoragePath::from($value);
    }

    private function alt(string $path): string
    {
        return $this->store->get($this->path($path))->alt;
    }

    private function set(string $path, string $alt, string $caption = ''): void
    {
        $this->store->set($this->path($path), new Details($alt, $caption));
    }

    public function testGivesEmptyDetailsForAFileWithNone(): void
    {
        $details = $this->store->get($this->path('cat.png'));

        self::assertSame('', $details->alt);
        self::assertSame('', $details->caption);
    }

    public function testKeepsTheTextsOfAFile(): void
    {
        $this->set('cat.png', 'A cat', 'On a sofa');

        $details = $this->store->get($this->path('cat.png'));

        self::assertSame('A cat', $details->alt);
        self::assertSame('On a sofa', $details->caption);
    }

    public function testKeepsDetailsOfFilesInTheSameFolderApart(): void
    {
        $this->set('a/one.png', 'One');
        $this->set('a/two.png', 'Two');
        $this->set('b/one.png', 'Other one');

        self::assertSame('One', $this->alt('a/one.png'));
        self::assertSame('Two', $this->alt('a/two.png'));
        self::assertSame('Other one', $this->alt('b/one.png'));
    }

    public function testWritesVietnameseTextAndQuotesReadably(): void
    {
        $this->set('cat.png', 'Con mèo "đẹp" / dễ thương');

        self::assertSame('Con mèo "đẹp" / dễ thương', $this->alt('cat.png'));
        self::assertStringContainsString('Con mèo', (string) file_get_contents($this->data . '/details/.details.json'));
    }

    public function testEmptyTextsRemoveTheEntry(): void
    {
        $this->set('a.png', 'A');
        $this->set('b.png', 'B');

        $this->set('a.png', '', '');

        self::assertSame('', $this->alt('a.png'));
        self::assertSame('B', $this->alt('b.png'));
        self::assertSame('{"b.png":{"alt":"B"}}', file_get_contents($this->data . '/details/.details.json'));
    }

    public function testWritesNothingWhenNothingChanges(): void
    {
        $this->set('a.png', '');

        self::assertFileDoesNotExist($this->data . '/details/.details.json');
    }

    public function testMovesTheDetailsOfAFile(): void
    {
        $this->set('a.png', 'A', 'cap');

        $this->store->move($this->path('a.png'), $this->path('sub/b.png'));

        self::assertSame('', $this->alt('a.png'));
        self::assertSame('A', $this->alt('sub/b.png'));
        self::assertSame('cap', $this->store->get($this->path('sub/b.png'))->caption);
    }

    public function testMovingAFileWithoutDetailsClearsTheDetailsOfTheNewName(): void
    {
        $this->set('b.png', 'Left over');

        $this->store->move($this->path('a.png'), $this->path('b.png'));

        self::assertSame('', $this->alt('b.png'));
    }

    public function testMovingAFileLeavesTheOthersInItsFolder(): void
    {
        $this->set('a.png', 'A');
        $this->set('other.png', 'Other');

        $this->store->move($this->path('a.png'), $this->path('b.png'));

        self::assertSame('Other', $this->alt('other.png'));
        self::assertSame('A', $this->alt('b.png'));
    }

    public function testMovesTheDetailsOfEverythingInAFolder(): void
    {
        $this->set('album/one.png', 'One');
        $this->set('album/deep/two.png', 'Two');

        $this->store->move($this->path('album'), $this->path('trip'));

        self::assertSame('One', $this->alt('trip/one.png'));
        self::assertSame('Two', $this->alt('trip/deep/two.png'));
        self::assertSame('', $this->alt('album/one.png'));
        self::assertSame('', $this->alt('album/deep/two.png'));
    }

    public function testMovesAFolderWithoutDetailsWithoutError(): void
    {
        $this->store->move($this->path('album'), $this->path('trip'));

        self::assertSame('', $this->alt('trip/one.png'));
    }

    public function testMovesTheDetailsOfAFolderWhoseNameChangesOnlyInCase(): void
    {
        $this->set('album/one.png', 'One');

        $this->store->move($this->path('album'), $this->path('Album'));

        self::assertSame('One', $this->alt('Album/one.png'));
    }

    public function testCopiesTheDetailsOfAFileAndKeepsTheOriginal(): void
    {
        $this->set('a.png', 'A', 'cap');

        $this->store->copy($this->path('a.png'), $this->path('a-2.png'));

        self::assertSame('A', $this->alt('a.png'));
        self::assertSame('A', $this->alt('a-2.png'));
        self::assertSame('cap', $this->store->get($this->path('a-2.png'))->caption);
    }

    public function testChangingACopyDoesNotChangeTheOriginal(): void
    {
        $this->set('a.png', 'A');
        $this->store->copy($this->path('a.png'), $this->path('a-2.png'));

        $this->set('a-2.png', 'Changed');

        self::assertSame('A', $this->alt('a.png'));
    }

    public function testCopiesTheDetailsOfAFolder(): void
    {
        $this->set('album/one.png', 'One');
        $this->set('album/deep/two.png', 'Two');

        $this->store->copy($this->path('album'), $this->path('album-2'));

        self::assertSame('One', $this->alt('album-2/one.png'));
        self::assertSame('Two', $this->alt('album-2/deep/two.png'));
        self::assertSame('One', $this->alt('album/one.png'));
    }

    public function testAMovedFolderDoesNotGetTheTextsAnEarlierFolderLeft(): void
    {
        $this->set('trip/old.png', 'Left over');
        $this->set('trip/one.png', 'Left over');
        $this->set('trip/deep/old.png', 'Left over');
        $this->set('album/one.png', 'One');

        $this->store->move($this->path('album'), $this->path('trip'));

        self::assertSame('One', $this->alt('trip/one.png'));
        self::assertSame('', $this->alt('trip/old.png'));
        self::assertSame('', $this->alt('trip/deep/old.png'));
    }

    public function testAMovedFolderWithoutTextsDoesNotGetThoseAnEarlierFolderLeft(): void
    {
        $this->set('trip/old.png', 'Left over');

        $this->store->move($this->path('album'), $this->path('trip'));

        self::assertSame('', $this->alt('trip/old.png'));
    }

    public function testACopiedFolderDoesNotGetTheTextsAnEarlierFolderLeft(): void
    {
        $this->set('album-2/old.png', 'Left over');
        $this->set('album-2/deep/old.png', 'Left over');
        $this->set('album/one.png', 'One');

        $this->store->copy($this->path('album'), $this->path('album-2'));

        self::assertSame('One', $this->alt('album-2/one.png'));
        self::assertSame('', $this->alt('album-2/old.png'));
        self::assertSame('', $this->alt('album-2/deep/old.png'));
        self::assertSame('One', $this->alt('album/one.png'));
    }

    public function testACopiedFolderWithoutTextsDoesNotGetThoseAnEarlierFolderLeft(): void
    {
        $this->set('album-2/old.png', 'Left over');

        $this->store->copy($this->path('album'), $this->path('album-2'));

        self::assertSame('', $this->alt('album-2/old.png'));
    }

    public function testDeletesTheDetailsOfAFile(): void
    {
        $this->set('a.png', 'A');
        $this->set('b.png', 'B');

        $this->store->delete($this->path('a.png'));

        self::assertSame('', $this->alt('a.png'));
        self::assertSame('B', $this->alt('b.png'));
    }

    public function testDeletesTheDetailsOfEverythingInAFolder(): void
    {
        $this->set('album/one.png', 'One');
        $this->set('album/deep/two.png', 'Two');
        $this->set('keep.png', 'Keep');

        $this->store->delete($this->path('album'));

        self::assertSame('', $this->alt('album/one.png'));
        self::assertSame('', $this->alt('album/deep/two.png'));
        self::assertSame('Keep', $this->alt('keep.png'));
        self::assertDirectoryDoesNotExist($this->data . '/details/album');
    }

    public function testDeleteOfSomethingWithoutDetailsDoesNothing(): void
    {
        $this->store->delete($this->path('nothing.png'));

        $this->addToAssertionCount(1);
    }

    public function testRefusesADamagedFileInsteadOfStartingAgain(): void
    {
        mkdir($this->data . '/details', 0o755, true);
        file_put_contents($this->data . '/details/.details.json', '{"a.png":{"alt":"Rescue me"');

        try {
            $this->store->get($this->path('a.png'));
            self::fail('A damaged file was read as empty.');
        } catch (StorageException $error) {
            self::assertStringNotContainsString($this->base, $error->getMessage());
        }
    }

    public function testDoesNotOverwriteADamagedFileWhenSetting(): void
    {
        mkdir($this->data . '/details', 0o755, true);
        file_put_contents($this->data . '/details/.details.json', '{"a.png":{"alt":"Rescue me"');

        try {
            $this->set('b.png', 'New');
            self::fail('A damaged file was overwritten.');
        } catch (StorageException) {
            self::assertSame('{"a.png":{"alt":"Rescue me"', file_get_contents($this->data . '/details/.details.json'));
        }
    }

    public function testTreatsAFileThatIsNotAnObjectAsEmpty(): void
    {
        mkdir($this->data . '/details', 0o755, true);
        file_put_contents($this->data . '/details/.details.json', '5');

        self::assertSame('', $this->alt('a.png'));
    }

    public function testToleratesEntriesOfTheWrongShape(): void
    {
        mkdir($this->data . '/details', 0o755, true);
        file_put_contents($this->data . '/details/.details.json', '{"a.png":{"alt":["x"]},"b.png":"text","c.png":{"alt":"ok","caption":5}}');

        self::assertSame('ok', $this->alt('c.png'));
        self::assertSame('5', $this->store->get($this->path('c.png'))->caption);
        self::assertSame('', $this->alt('b.png'));
    }

    public function testClosesTheDataFolderForTheWebServer(): void
    {
        $this->set('a.png', 'A');

        self::assertStringContainsString('Require all denied', (string) file_get_contents($this->data . '/.htaccess'));
    }

    public function testGetManyGivesDetailsForEveryFileByItsPath(): void
    {
        $this->set('cat.png', 'A cat', 'On a sofa');
        $this->set('a/cat.png', 'In a');
        $this->set('b/cat.png', 'In b');

        $details = $this->store->getMany(array_map($this->path(...), ['b/cat.png', 'cat.png', 'none.png', 'a/cat.png', 'empty/cat.png']));

        self::assertEquals([
            'b/cat.png' => new Details('In b'),
            'cat.png' => new Details('A cat', 'On a sofa'),
            'none.png' => new Details(),
            'a/cat.png' => new Details('In a'),
            'empty/cat.png' => new Details(),
        ], $details);
    }

    public function testGetManyOfNothingIsEmpty(): void
    {
        self::assertSame([], $this->store->getMany([]));
    }

    public function testGetManySeesATextThatChangedSinceTheLastCall(): void
    {
        $this->set('cat.png', 'Before');
        $this->store->getMany([$this->path('cat.png')]);

        $this->set('cat.png', 'After');

        self::assertSame('After', $this->store->getMany([$this->path('cat.png')])['cat.png']->alt);
    }

    public function testGetManyRefusesADamagedFile(): void
    {
        $this->put('details/a/.details.json', '{"cat.png":{"alt":"Rescue me"', $this->data);

        $this->expectException(StorageException::class);

        $this->store->getMany([$this->path('cat.png'), $this->path('a/cat.png')]);
    }
}
