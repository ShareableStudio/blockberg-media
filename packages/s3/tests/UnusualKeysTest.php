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

namespace Blockberg\Media\S3\Tests;

use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\NotFoundException;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\S3\Bucket;
use Blockberg\Media\S3\S3DataStorage;
use Blockberg\Media\S3\S3Storage;
use Blockberg\Media\S3\Tests\Support\FakeS3;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Keys that other programs may put in a bucket and a disk could never have. The test server keeps files on a disk. */
final class UnusualKeysTest extends TestCase
{
    private const IMPOSSIBLE = ['docs//double.txt', 'docs/.hidden', 'docs/.secret/a.txt', 'docs/con.txt', 'docs/a:b<c>.txt', 'docs/"q" & \'r\'.txt', 'docs/end.'];

    /** The network client would make another address of them. In XML they are literal. */
    private const LEAVING = ['docs/../up.txt', 'docs/./here.txt', 'docs/deep/..'];

    private FakeS3 $fake;

    private S3Storage $storage;

    protected function setUp(): void
    {
        $this->fake = new FakeS3();
        $this->storage = new S3Storage(new Bucket($this->fake->client(), 'media'));
    }

    private function path(string $path): StoragePath
    {
        return StoragePath::from($path);
    }

    /** @return list<string> sorted */
    private function names(string $folder = ''): array
    {
        $names = array_map(static fn ($item): string => $item->path->name(), $this->storage->list($this->path($folder)));
        sort($names);

        return $names;
    }

    private function seedImpossible(): void
    {
        foreach (['docs/fine.txt', ...self::IMPOSSIBLE] as $key) {
            $this->fake->put('media/' . $key);
        }
    }

    /** With something at every place the names could lead to. */
    private function seedLeaving(string ...$more): void
    {
        foreach (['up.txt', 'here.txt', 'other/a.txt', 'docs/', 'docs/fine.txt', 'docs/here.txt', ...self::LEAVING, ...$more] as $key) {
            $this->fake->put('media/' . $key, 'content of ' . $key);
        }
        $this->fake->put('up.txt/a.txt', 'another bucket');
    }

    /** @return array<string, string> content by place, in all buckets */
    private function contents(): array
    {
        $contents = array_map(static fn (array $object): string => $object['body'], $this->fake->objects);
        ksort($contents);

        return $contents;
    }

    /** @param \Closure(): void $work */
    private function assertRefusedWithoutAChange(\Closure $work): void
    {
        $before = $this->contents();

        try {
            $work();
            self::fail('It was not refused.');
        } catch (StorageException) {
            self::assertSame($before, $this->contents());
        }
    }

    public function testDoesNotShowHiddenOrImpossibleKeys(): void
    {
        $this->seedImpossible();
        $this->fake->put('media/docs/../up.txt');
        $this->fake->put('media/docs/./here.txt');
        $this->fake->put('media//at-the-start.txt');
        $this->fake->put('media/.htaccess');

        self::assertSame(['docs'], $this->names());
        self::assertSame(['fine.txt'], $this->names('docs'));
    }

    public function testAFolderWithOnlyHiddenKeysIsThereAndLooksEmpty(): void
    {
        $this->fake->put('media/docs/.hidden');

        self::assertTrue($this->storage->info($this->path('docs'))?->isFolder);
        self::assertSame([], $this->names('docs'));
    }

    public function testAMovedFolderTakesEverythingAlong(): void
    {
        $this->seedImpossible();

        $this->storage->move($this->path('docs'), $this->path('papers'));

        $expected = ['papers/', 'papers/fine.txt', ...array_map(static fn (string $key): string => 'papers' . substr($key, 4), self::IMPOSSIBLE)];
        sort($expected, SORT_STRING);
        self::assertSame($expected, $this->fake->keys('media'));
    }

    public function testADeletedFolderLeavesNothingBehind(): void
    {
        $this->seedImpossible();

        $this->storage->delete($this->path('docs'));

        self::assertSame([], $this->fake->keys('media'));
    }

    // ---- keys with `.` or `..` as a name

    public static function keysThatLeave(): iterable
    {
        yield 'two dots' => ['docs/../up.txt'];
        yield 'one dot' => ['docs/./here.txt'];
        yield 'two dots at the end' => ['docs/deep/..'];
        yield 'as a folder' => ['docs/../'];
        yield 'into another bucket' => ['docs/../../up.txt/a.txt'];
        yield 'with an ampersand' => ['docs/../a & b.txt'];
    }

    #[DataProvider('keysThatLeave')]
    public function testRefusesToMoveAFolderWithAKeyThatLeavesIt(string $key): void
    {
        $this->seedLeaving();
        $this->fake->objects = array_diff_key($this->fake->objects, array_flip(array_map(static fn (string $one): string => 'media/' . $one, self::LEAVING)));
        $this->fake->put('media/' . $key);

        $this->assertRefusedWithoutAChange(fn () => $this->storage->move($this->path('docs'), $this->path('papers')));
    }

    public function testRefusesToMoveSuchAFolderBeforeItsParentIsTouched(): void
    {
        $this->fake->put('media/work/docs/fine.txt');
        $this->fake->put('media/work/docs/../up.txt');

        $this->assertRefusedWithoutAChange(fn () => $this->storage->move($this->path('work/docs'), $this->path('papers')));
    }

    /** They are not shown, so they are left out as every hidden file is. */
    public function testACopyLeavesOutTheKeysThatLeaveTheFolder(): void
    {
        $this->seedLeaving();
        $before = $this->contents();

        $this->storage->copy($this->path('docs'), $this->path('copy'));

        $after = $this->contents();
        self::assertSame($before, array_intersect_key($after, $before));
        self::assertSame(['media/copy/', 'media/copy/fine.txt', 'media/copy/here.txt'], array_keys(array_diff_key($after, $before)));
    }

    public function testDeletesAFolderWithKeysThatLeaveIt(): void
    {
        $this->seedLeaving();

        $this->storage->delete($this->path('docs'));

        self::assertSame(['here.txt', 'other/a.txt', 'up.txt'], $this->fake->keys('media'));
        self::assertArrayHasKey('up.txt/a.txt', $this->fake->objects);
    }

    public function testDeletesAFolderWithOnlyAKeyThatLeavesIt(): void
    {
        $this->fake->put('media/up.txt');
        $this->fake->put('media/docs/../up.txt');

        $this->storage->delete($this->path('docs'));

        self::assertSame(['up.txt'], $this->fake->keys('media'));
    }

    /** Such a key fits neither in an address nor in the XML of the client, which would drop the `&` and mean the last one. */
    public static function foldersThatCannotBeDeleted(): iterable
    {
        yield 'an ampersand in the name' => ['docs', 'docs/../a&b.txt', 'ab.txt'];
        yield 'an ampersand in the folder' => ['r&d', 'r&d/../up.txt', 'rd/../up.txt'];
        yield 'what XML reads as an ampersand' => ['r&amp;d', 'r&amp;d/../up.txt', 'r&d/../up.txt'];
    }

    #[DataProvider('foldersThatCannotBeDeleted')]
    public function testAKeyThatCannotBeDeletedIsAnErrorAndNothingElseIsTouched(string $folder, string $key, string $other): void
    {
        $this->fake->put('media/' . $folder . '/fine.txt');
        $this->fake->put('media/' . $key);
        $this->fake->put('media/up.txt');
        $this->fake->put('media/' . $other);
        $error = null;

        try {
            $this->storage->delete($this->path($folder));
        } catch (StorageException $error) {
        }

        self::assertSame([], array_diff(['up.txt', $other, $key], $this->fake->keys('media')), 'Another object was deleted.');
        self::assertNotNull($error, 'The key is still there, and nothing said so.');
    }

    /** The prefix is part of the key as well. */
    public function testDeletesOnlyTheFolderWhenThePrefixHasAnAmpersand(): void
    {
        foreach (['rd/docs/a.txt', 'r&d/docs/a.txt', 'r&d/docs/b.txt', 'r&d/other.txt'] as $key) {
            $this->fake->put('media/' . $key);
        }

        (new S3Storage(new Bucket($this->fake->client(), 'media', 'r&d/')))->delete($this->path('docs'));

        self::assertSame(['r&d/other.txt', 'rd/docs/a.txt'], $this->fake->keys('media'));
    }

    // ---- the same in the bucket with the data

    public static function waysToTakeDataAlong(): iterable
    {
        yield 'move' => ['move'];
        yield 'copy' => ['copy'];
    }

    #[DataProvider('waysToTakeDataAlong')]
    public function testRefusesToTakeDataWithAKeyThatLeavesItsFolder(string $way): void
    {
        foreach (['details/docs/.data', 'details/docs/../.data', 'details/.data', 'details/papers/.data', 'details/papers/a.txt/.data'] as $key) {
            $this->fake->put('data/' . $key, 'content of ' . $key);
        }
        $data = new S3DataStorage(new Bucket($this->fake->client(), 'data'));

        $this->assertRefusedWithoutAChange(fn () => $data->{$way}('details', $this->path('docs'), $this->path('papers')));
    }

    public function testDeletesDataWithAKeyThatLeavesItsFolder(): void
    {
        foreach (['details/docs/.data', 'details/docs/../.data', 'details/.data'] as $key) {
            $this->fake->put('data/' . $key);
        }

        (new S3DataStorage(new Bucket($this->fake->client(), 'data')))->delete('details', $this->path('docs'));

        self::assertSame(['details/.data'], $this->fake->keys('data'));
    }

    // ---- characters

    public static function charactersXmlCannotHave(): iterable
    {
        yield 'a control character' => ["\x01"];
        yield 'a carriage return' => ["\r"];
    }

    /** A list is asked for url encoding because of them, so deleting has to manage them too. */
    #[DataProvider('charactersXmlCannotHave')]
    public function testDeletesAFolderWithAKeyThatXmlCannotHave(string $character): void
    {
        $this->fake->put('media/docs/a.txt');
        $this->fake->put('media/docs/b.txt');
        $this->fake->put('media/docs/odd' . $character . '.txt');

        $this->storage->delete($this->path('docs'));

        self::assertSame([], $this->fake->keys('media'));
    }

    public function testACopiedFolderHasOnlyWhatTheLibraryShows(): void
    {
        $this->seedImpossible();
        $this->fake->put('media/docs/empty/', '');

        $this->storage->copy($this->path('docs'), $this->path('copy'));

        self::assertSame(['copy/', 'copy/empty/', 'copy/fine.txt'], array_values(preg_grep('#^copy/#', $this->fake->keys('media'))));
    }

    /** Some services leave the encoding out, and then a `%` or `+` is part of the name. */
    public function testReadsAListThatIsNotEncoded(): void
    {
        $xml = '<?xml version="1.0"?><ListBucketResult><IsTruncated>false</IsTruncated>'
            . '<Contents><Key>50%25+1 &amp; a.txt</Key><LastModified>2026-01-01T00:00:00Z</LastModified><ETag>"1"</ETag><Size>1</Size></Contents>'
            . '<CommonPrefixes><Prefix>a+b/</Prefix></CommonPrefixes></ListBucketResult>';
        $this->fake->before('list', static fn () => new MockResponse($xml));

        self::assertSame(['50%25+1 & a.txt', 'a+b'], $this->names());
    }

    // ---- a file and a folder with one name

    private function seedBoth(): void
    {
        $this->fake->put('media/both', 'the file');
        $this->fake->put('media/both/inside.txt', 'inside');
    }

    public function testAFileHidesAFolderWithTheSameName(): void
    {
        $this->seedBoth();

        $items = $this->storage->list(StoragePath::root());

        self::assertCount(1, $items);
        self::assertFalse($items[0]->isFolder);
        self::assertEquals($items[0], $this->storage->info($this->path('both')));
        self::assertSame('the file', stream_get_contents($this->storage->read($this->path('both'))));
        $this->expectException(NotFoundException::class);
        $this->storage->list($this->path('both'));
    }

    public function testMovingTheFileLeavesTheFolderWithItsName(): void
    {
        $this->seedBoth();

        $this->storage->move($this->path('both'), $this->path('moved'));

        self::assertSame(['both/inside.txt', 'moved'], $this->fake->keys('media'));
        self::assertTrue($this->storage->info($this->path('both'))?->isFolder);
    }

    public function testDeletingTheFileLeavesTheFolderWithItsName(): void
    {
        $this->seedBoth();

        $this->storage->delete($this->path('both'));

        self::assertSame(['both/inside.txt'], $this->fake->keys('media'));
    }

    public static function waysToTakeAName(): iterable
    {
        yield 'write' => [static fn (S3Storage $storage, StoragePath $path) => $storage->write($path, fopen('php://temp', 'r+b'))];
        yield 'create a folder' => [static fn (S3Storage $storage, StoragePath $path) => $storage->createFolder($path)];
    }

    #[DataProvider('waysToTakeAName')]
    public function testTheNameOfBothIsNotFree(\Closure $take): void
    {
        $this->seedBoth();

        try {
            $take($this->storage, $this->path('both'));
            self::fail('The name was taken.');
        } catch (ConflictException) {
            self::assertSame(['both', 'both/inside.txt'], $this->fake->keys('media'));
        }
    }
}
