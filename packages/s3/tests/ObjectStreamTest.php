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

use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\S3\ObjectStream;
use Blockberg\Media\S3\Tests\Support\S3TestCase;

final class ObjectStreamTest extends S3TestCase
{
    private const FIRST = 262144;
    private const NEXT = 4194304;

    private string $name;

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = $this->newBucket();
    }

    /** @return resource */
    private function open(string $content)
    {
        $this->putObject($this->name, 'a.bin', $content);
        $object = $this->bucket($this->name)->find('a.bin');
        self::assertNotNull($object);
        $this->http->requests = [];

        return ObjectStream::open($this->bucket($this->name), $object);
    }

    /** @return list<string> the parts that were asked for */
    private function ranges(): array
    {
        return array_map(static fn (array $request): string => $request['headers']['range'], $this->requestsWith('GET'));
    }

    public function testAsksForNothingBeforeItIsRead(): void
    {
        $stream = $this->open('content');

        self::assertSame(7, fstat($stream)['size']);
        self::assertSame([], $this->http->requests);
    }

    public function testAsksOnlyForTheFirstPieceForAHeader(): void
    {
        $content = random_bytes(1_000_000);
        $stream = $this->open($content);

        self::assertSame(substr($content, 0, 1000), fread($stream, 1000));
        self::assertSame(substr($content, 1000, self::FIRST - 1000), stream_get_contents($stream, self::FIRST - 1000));
        fclose($stream);

        self::assertSame([sprintf('bytes=0-%d', self::FIRST - 1)], $this->ranges());
    }

    public function testReadsALargeFileInPieces(): void
    {
        $size = self::FIRST + 2 * self::NEXT + 5;
        $content = random_bytes($size);
        $stream = $this->open($content);

        $read = (string) stream_get_contents($stream);

        self::assertTrue(feof($stream));
        self::assertSame([$size, sha1($content)], [strlen($read), sha1($read)]);
        self::assertSame([
            sprintf('bytes=0-%d', self::FIRST - 1),
            sprintf('bytes=%d-%d', self::FIRST, self::FIRST + self::NEXT - 1),
            sprintf('bytes=%d-%d', self::FIRST + self::NEXT, self::FIRST + 2 * self::NEXT - 1),
            sprintf('bytes=%d-%d', self::FIRST + 2 * self::NEXT, $size - 1),
        ], $this->ranges());
    }

    public function testASmallFileIsReadWithOneRequest(): void
    {
        self::assertSame('content', stream_get_contents($this->open('content')));

        self::assertSame(['bytes=0-6'], $this->ranges());
    }

    public function testAnEmptyFileNeedsNoRequest(): void
    {
        $stream = $this->open('');

        self::assertSame('', stream_get_contents($stream));
        self::assertTrue(feof($stream));
        self::assertSame([], $this->ranges());
    }

    public function testJumpsToAnyPlace(): void
    {
        $content = random_bytes(700_000);
        $stream = $this->open($content);

        self::assertSame(0, fseek($stream, 600_000));
        self::assertSame(600_000, ftell($stream));
        self::assertSame(substr($content, 600_000, 10), fread($stream, 10));
        self::assertSame(0, fseek($stream, -5, SEEK_END));
        self::assertSame(substr($content, -5), stream_get_contents($stream));
        self::assertSame(0, fseek($stream, 100));
        self::assertSame(0, fseek($stream, 50, SEEK_CUR));
        self::assertSame(substr($content, 150, 10), fread($stream, 10));
        self::assertTrue(rewind($stream));
        self::assertSame(sha1($content), sha1((string) stream_get_contents($stream)));
    }

    public function testDoesNotJumpOutOfTheFile(): void
    {
        $stream = $this->open('content');
        fread($stream, 3);

        self::assertSame(-1, fseek($stream, -1));
        self::assertSame(-1, fseek($stream, 100));
        // Where a stream is after a refused jump is up to PHP, for a file on the disk too.
        self::assertSame(0, fseek($stream, 3));
        self::assertSame('tent', stream_get_contents($stream));
    }

    public function testAFileThatWasReplacedBeforeItIsReadIsAnError(): void
    {
        $stream = $this->open('before!');
        $this->putObject($this->name, 'a.bin', 'after!!');

        $this->expectException(StorageException::class);

        stream_get_contents($stream);
    }

    public function testAFileThatIsReplacedWhileItIsReadIsNeverAMixture(): void
    {
        $stream = $this->open(str_repeat('a', 600_000));
        self::assertSame(str_repeat('a', 1000), fread($stream, 1000));
        $this->putObject($this->name, 'a.bin', str_repeat('b', 600_000));
        $read = '';

        try {
            while (!feof($stream)) {
                $read .= fread($stream, 8192);
            }
            self::fail('The end of another file was read.');
        } catch (StorageException) {
            self::assertStringNotContainsString('b', $read);
        }
    }

    public function testAFileThatIsDeletedWhileItIsReadIsAnError(): void
    {
        $stream = $this->open(str_repeat('a', 600_000));
        fread($stream, 1000);
        $this->s3->deleteObject(['Bucket' => $this->name, 'Key' => 'a.bin'])->resolve();

        $this->expectException(StorageException::class);

        stream_get_contents($stream);
    }

    public function testTwoOpenFilesDoNotDisturbEachOther(): void
    {
        $this->putObject($this->name, 'other.bin', 'other file');
        $first = $this->open('first file');
        $other = $this->bucket($this->name)->find('other.bin');
        self::assertNotNull($other);
        $second = ObjectStream::open($this->bucket($this->name), $other);

        self::assertSame(['first', 'other'], [fread($first, 5), fread($second, 5)]);
        self::assertSame([' file', ' file'], [stream_get_contents($first), stream_get_contents($second)]);
    }

    public function testItsAddressOpensNothingByItself(): void
    {
        fclose($this->open('content'));

        self::assertFalse(@fopen('blockberg-media-s3://object', 'rb'));
        self::assertFalse(@file_get_contents('blockberg-media-s3://' . $this->name . '/a.bin'));
    }
}
