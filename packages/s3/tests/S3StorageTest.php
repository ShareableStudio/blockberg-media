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
use Blockberg\Media\S3\Bucket;
use Blockberg\Media\S3\S3Storage;
use Blockberg\Media\S3\Tests\Support\S3TestCase;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\StorageCases;
use PHPUnit\Framework\Attributes\DataProvider;

/** The cases of every storage in a real bucket, and what only a bucket has. */
final class S3StorageTest extends S3TestCase
{
    use StorageCases;

    private string $name;

    private S3Storage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = $this->newBucket();
        $this->storage = new S3Storage($this->bucket($this->name));
    }

    protected function storage(): Storage
    {
        return $this->storage;
    }

    /** The same bucket as somebody else uses it at the same moment. */
    private function other(): S3Storage
    {
        return new S3Storage(new Bucket($this->newClient(), $this->name));
    }

    private function typeOf(string $key): ?string
    {
        return $this->s3->headObject(['Bucket' => $this->name, 'Key' => $key])->getContentType();
    }

    // ---- folders that are only a part of a key

    public function testAFolderIsThereWhenOnlyAFileIsInIt(): void
    {
        $this->putObject($this->name, 'docs/deep/a.txt');

        self::assertSame(['docs'], $this->namesIn());
        self::assertSame(['deep'], $this->namesIn('docs'));
        $this->assertFolderAt('docs');
        $this->assertFolderAt('docs/deep');
        self::assertTrue($this->storage()->isTaken($this->storagePath('docs')));
    }

    public function testMovesAFolderWithoutAnObjectOfItsOwn(): void
    {
        $this->putObject($this->name, 'docs/deep/a.txt', 'content');

        $this->storage()->move($this->storagePath('docs'), $this->storagePath('papers'));

        $this->assertNothingAt('docs');
        $this->assertFileAt('papers/deep/a.txt', 'content');
    }

    public function testCopiesAndDeletesAFolderWithoutAnObjectOfItsOwn(): void
    {
        $this->putObject($this->name, 'docs/a.txt', 'content');

        $this->storage()->copy($this->storagePath('docs'), $this->storagePath('copy'));
        $this->storage()->delete($this->storagePath('docs'));

        $this->assertNothingAt('docs');
        $this->assertFileAt('copy/a.txt', 'content');
    }

    public function testWritesIntoAFolderWithoutAnObjectOfItsOwn(): void
    {
        $this->putObject($this->name, 'docs/a.txt');

        $this->storage()->write($this->storagePath('docs/b.txt'), $this->streamOf('new'));

        self::assertSame(['a.txt', 'b.txt'], $this->namesIn('docs'));
    }

    public static function lastItems(): iterable
    {
        yield 'a deleted file' => ['docs/a.txt', 'delete'];
        yield 'a moved file' => ['docs/a.txt', 'move'];
        yield 'a deleted folder' => ['docs/sub/a.txt', 'delete'];
        yield 'a moved folder' => ['docs/sub/a.txt', 'move'];
    }

    #[DataProvider('lastItems')]
    public function testTheFolderStaysAfterItsLastItemLeft(string $key, string $method): void
    {
        $this->putObject($this->name, $key);
        $item = $this->storagePath('docs/' . explode('/', $key)[1]);

        $method === 'delete' ? $this->storage()->delete($item) : $this->storage()->move($item, $this->storagePath('gone'));

        $this->assertFolderAt('docs');
        self::assertSame([], $this->namesIn('docs'));
    }

    public function testNamesThatLookLikeNumbersCanBeMovedAndCopied(): void
    {
        $this->seedFile('2026', 'content');

        $this->storage()->move($this->storagePath('2026'), $this->storagePath('2027'));
        $this->storage()->copy($this->storagePath('2027'), $this->storagePath('2028'));

        self::assertSame(['2027', '2028'], $this->namesIn());
        $this->assertFileAt('2028', 'content');
    }

    /** One call lists, and one call deletes, 1000 objects at most. */
    public function testListsMovesAndDeletesMoreObjectsThanOneCallCanTake(): void
    {
        $count = 1005;
        foreach (array_chunk(range(1, $count), 50) as $some) {
            $results = array_map(fn (int $number) => $this->s3->putObject([
                'Bucket' => $this->name,
                'Key' => sprintf('many/%04d.txt', $number),
                'Body' => (string) $number,
            ]), $some);
            foreach ($results as $result) {
                $result->resolve();
            }
        }

        self::assertCount($count, $this->storage()->list($this->storagePath('many')));

        $this->storage()->move($this->storagePath('many'), $this->storagePath('moved'));

        $this->assertNothingAt('many');
        self::assertCount($count, $this->storage()->list($this->storagePath('moved')));
        $this->assertFileAt('moved/1005.txt', '1005');

        $this->storage()->delete($this->storagePath('moved'));

        self::assertSame([], $this->objectKeys($this->name));
    }

    // ---- the type a browser gets

    public static function types(): iterable
    {
        yield 'a picture' => ['cat.jpg', 'image/jpeg'];
        yield 'capitals' => ['CAT.PNG', 'image/png'];
        yield 'a document' => ['paper.pdf', 'application/pdf'];
        yield 'an unknown extension' => ['data.xyz', 'application/octet-stream'];
        yield 'no extension' => ['readme', 'application/octet-stream'];
        yield 'a page' => ['page.html', 'application/octet-stream'];
        yield 'a script' => ['code.js', 'application/octet-stream'];
        yield 'a program' => ['run.php', 'application/octet-stream'];
    }

    #[DataProvider('types')]
    public function testGivesAFileTheTypeOfItsExtension(string $name, string $type): void
    {
        $this->storage()->write($this->storagePath($name), $this->streamOf('<html>'));

        self::assertSame($type, $this->typeOf($name));
    }

    #[DataProvider('types')]
    public function testAMovedOrCopiedFileGetsTheTypeOfItsNewName(string $name, string $type): void
    {
        $this->seedFile('start.gif', 'x');

        $this->storage()->copy($this->storagePath('start.gif'), $this->storagePath('copy-' . $name));
        $this->storage()->move($this->storagePath('start.gif'), $this->storagePath($name));

        self::assertSame([$type, $type], [$this->typeOf($name), $this->typeOf('copy-' . $name)]);
    }

    /** Somebody else put it there with a type that runs in the browser. */
    public function testAMovedFolderGivesItsFilesTheirOwnTypes(): void
    {
        $this->s3->putObject(['Bucket' => $this->name, 'Key' => 'docs/cat.png', 'Body' => 'x', 'ContentType' => 'text/html'])->resolve();

        $this->storage()->move($this->storagePath('docs'), $this->storagePath('papers'));

        self::assertSame('image/png', $this->typeOf('papers/cat.png'));
    }

    // ---- what is sent

    public function testWritesFromWhereTheStreamIs(): void
    {
        $stream = $this->streamOf('skip this, keep that');
        fseek($stream, 11);

        $this->storage()->write($this->storagePath('a.txt'), $stream);

        $this->assertFileAt('a.txt', 'keep that');
    }

    public function testWritesAStreamThatCannotBeRewound(): void
    {
        [$in, $out] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        fwrite($in, 'from a pipe');
        fclose($in);

        $this->storage()->write($this->storagePath('a.txt'), $out);

        $this->assertFileAt('a.txt', 'from a pipe');
    }

    public function testWritesAFileThatIsReadFromTheBucketAtTheSameTime(): void
    {
        $content = random_bytes(600_000);
        $this->storage()->write($this->storagePath('a.bin'), $this->streamOf($content));

        $this->storage()->write($this->storagePath('b.bin'), $this->storage()->read($this->storagePath('a.bin')));

        self::assertSame(sha1($content), sha1($this->contentOf('b.bin')));
    }

    /** R2 has no ACL, and new buckets of S3 refuse them. */
    public function testNeverSendsAnAcl(): void
    {
        $this->storage()->createFolder($this->storagePath('docs'));
        $this->storage()->write($this->storagePath('docs/a.txt'), $this->streamOf('x'));
        $this->storage()->write($this->storagePath('docs/a.txt'), $this->streamOf('y'), replace: true);
        $this->storage()->copy($this->storagePath('docs/a.txt'), $this->storagePath('b.txt'));
        $this->storage()->move($this->storagePath('docs'), $this->storagePath('papers'));

        $sent = array_merge(...array_map(static fn (array $request): array => array_keys($request['headers']), $this->requestsWith('PUT')));
        self::assertContains('x-amz-copy-source', $sent);
        self::assertSame([], preg_grep('/acl|grant/', $sent));
    }

    // ---- two at once

    /** @return iterable<string, array{\Closure(S3Storage, resource): void}> */
    public static function newNames(): iterable
    {
        $path = StoragePath::from(...);
        yield 'write' => [static fn (S3Storage $storage, $stream) => $storage->write($path('new'), $stream)];
        yield 'copy' => [static fn (S3Storage $storage) => $storage->copy($path('from.txt'), $path('new'))];
        yield 'move' => [static fn (S3Storage $storage) => $storage->move($path('from.txt'), $path('new'))];
    }

    /** The other one is quicker: it writes after we saw that the name is free, and before our request arrives. */
    #[DataProvider('newNames')]
    public function testOnlyOneOfTwoGetsANewFileName(\Closure $take): void
    {
        $this->seedFile('from.txt', 'mine');
        $this->beforeTheFirstPut(fn () => $this->other()->write($this->storagePath('new'), $this->streamOf('of the other')));

        try {
            $take($this->storage, $this->streamOf('mine'));
            self::fail('Two got the same name.');
        } catch (ConflictException) {
            $this->assertFileAt('new', 'of the other');
            $this->assertFileAt('from.txt', 'mine');
        }
    }

    /** @return iterable<string, array{\Closure(S3Storage): void}> */
    public static function newFolderNames(): iterable
    {
        $path = StoragePath::from(...);
        yield 'create' => [static fn (S3Storage $storage) => $storage->createFolder($path('new'))];
        yield 'copy' => [static fn (S3Storage $storage) => $storage->copy($path('from'), $path('new'))];
        yield 'move' => [static fn (S3Storage $storage) => $storage->move($path('from'), $path('new'))];
    }

    #[DataProvider('newFolderNames')]
    public function testOnlyOneOfTwoGetsANewFolderName(\Closure $take): void
    {
        $this->seedFile('from/a.txt', 'mine');
        $this->beforeTheFirstPut(fn () => $this->other()->createFolder($this->storagePath('new')));

        try {
            $take($this->storage);
            self::fail('Two got the same name.');
        } catch (ConflictException) {
            self::assertSame([], $this->namesIn('new'));
            $this->assertFileAt('from/a.txt', 'mine');
        }
    }

    /** Both send the same content, so only the mark of the write tells whose it is. */
    public function testOnlyOneOfTwoClientsCreatesAKeyWithTheSameContent(): void
    {
        $other = new Bucket($this->newClient(), $this->name);
        $isOthers = null;
        $this->beforeTheFirstPut(static function () use ($other, &$isOthers): void {
            $isOthers = $other->create('key', 'same', 'text/plain');
        });

        self::assertFalse($this->bucket($this->name)->create('key', 'same', 'text/plain'));
        self::assertTrue($isOthers);
    }

    private function beforeTheFirstPut(\Closure $do): void
    {
        $this->http->before = function (string $method) use ($do): void {
            if ($method === 'PUT') {
                $this->http->before = null;
                $do();
            }
        };
    }
}
