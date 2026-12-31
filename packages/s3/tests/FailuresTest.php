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
use Blockberg\Media\S3\Bucket;
use Blockberg\Media\S3\S3DataStorage;
use Blockberg\Media\S3\S3Storage;
use Blockberg\Media\S3\Tests\Support\FakeS3;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/** A service that fails, now and then or always. Nothing may be lost, and nothing may be told that is secret. */
final class FailuresTest extends TestCase
{
    private FakeS3 $fake;

    private bool $showedXmlErrors;

    protected function setUp(): void
    {
        // Half an answer is no XML, and the client lets PHP warn about it before it throws.
        $this->showedXmlErrors = libxml_use_internal_errors(true);
        $this->fake = new FakeS3();
        $this->fake->put('media/cat.txt', 'a cat');
        for ($number = 1; $number <= 30; ++$number) {
            $this->fake->put(sprintf('media/docs/%02d.txt', $number), 'text ' . $number);
        }
        $this->fake->put('data/texts/docs/.data.json', 'texts');
        $this->fake->put('data/texts/docs/01.txt/.data.json', 'more texts');
    }

    protected function tearDown(): void
    {
        libxml_clear_errors();
        libxml_use_internal_errors($this->showedXmlErrors);
    }

    private static function path(string $path): StoragePath
    {
        return StoragePath::from($path);
    }

    /** @return resource */
    private static function stream()
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, 'new');
        rewind($stream);

        return $stream;
    }

    private function storage(): S3Storage
    {
        return new S3Storage(new Bucket($this->fake->client(), 'media'));
    }

    private function data(): S3DataStorage
    {
        return new S3DataStorage(new Bucket($this->fake->client(), 'data'));
    }

    private function assertFails(\Closure $work): StorageException
    {
        $caught = null;
        try {
            $work();
        } catch (\Throwable $error) {
            $caught = $error;
        }
        self::assertNotNull($caught, 'It went on as if nothing had happened.');
        self::assertInstanceOf(StorageException::class, $caught, get_debug_type($caught) . ': ' . $caught->getMessage());

        return $caught;
    }

    // ---- copies

    /** @return iterable<string, array{\Closure(): MockResponse}> */
    public static function failedCopies(): iterable
    {
        yield 'an error' => [static fn (): MockResponse => FakeS3::error(500, 'InternalError')];
        yield 'an error in an answer with status 200' => [static fn (): MockResponse => FakeS3::error(200, 'InternalError')];
        yield 'no answer' => [static fn (): MockResponse => FakeS3::lost()];
        yield 'half an answer' => [static fn (): MockResponse => FakeS3::lost('<?xml version="1.0"?><CopyObjectResult><ETa')];
        yield 'an answer that breaks off without a length' => [static fn (): MockResponse => new MockResponse('<?xml version="1.0"?><CopyObjectResult><ETa')];
    }

    #[DataProvider('failedCopies')]
    public function testAFolderThatCannotBeCopiedWholeIsNotMoved(\Closure $failure): void
    {
        $before = $this->fake->objects;
        $this->failTheCopyOf('docs/28.txt', $failure);

        $this->assertFails(fn () => $this->storage()->move(self::path('docs'), self::path('papers')));

        self::assertGreaterThan(25, count(preg_grep('/^copy /', $this->fake->calls)), 'Some copies were made.');
        self::assertSame($before, $this->fake->objects);
    }

    #[DataProvider('failedCopies')]
    public function testAFolderThatCannotBeCopiedWholeLeavesNoHalfCopy(\Closure $failure): void
    {
        $before = $this->fake->objects;
        $this->failTheCopyOf('docs/03.txt', $failure);

        $this->assertFails(fn () => $this->storage()->copy(self::path('docs'), self::path('papers')));

        self::assertSame($before, $this->fake->objects);
    }

    #[DataProvider('failedCopies')]
    public function testAFileThatCannotBeCopiedIsNotMoved(\Closure $failure): void
    {
        $before = $this->fake->objects;
        $this->failTheCopyOf('cat.txt', $failure);

        $this->assertFails(fn () => $this->storage()->move(self::path('cat.txt'), self::path('dog.txt')));

        self::assertSame($before, $this->fake->objects);
    }

    #[DataProvider('failedCopies')]
    public function testDataThatCannotBeCopiedWholeStaysAtItsOldPath(\Closure $failure): void
    {
        $this->fake->before('copy', static function (string $place) use ($failure): ?MockResponse {
            return $place === 'data/texts/papers/01.txt/.data.json' ? $failure() : null;
        });

        $this->assertFails(fn () => $this->data()->move('texts', self::path('docs'), self::path('papers')));

        self::assertSame('texts', $this->fake->objects['data/texts/docs/.data.json']['body']);
        self::assertSame('more texts', $this->fake->objects['data/texts/docs/01.txt/.data.json']['body']);
    }

    public function testAFailedCleaningUpDoesNotHideWhyTheCopyFailed(): void
    {
        $this->failTheCopyOf('docs/03.txt', static fn (): MockResponse => FakeS3::error(500, 'TheFirstError'));
        $this->fake->before('deleteMany', static fn (): MockResponse => FakeS3::error(403, 'TheSecondError'));

        $error = $this->assertFails(fn () => $this->storage()->move(self::path('docs'), self::path('papers')));

        self::assertStringContainsString('TheFirstError', $error->getMessage());
        self::assertCount(30, preg_grep('#^docs/\d#', $this->fake->keys('media')));
    }

    private function failTheCopyOf(string $key, \Closure $failure): void
    {
        $target = 'media/' . str_replace(['docs/', 'cat.txt'], ['papers/', 'dog.txt'], $key);
        $this->fake->before('copy', static fn (string $place): ?MockResponse => $place === $target ? $failure() : null);
    }

    // ---- creating, with an answer that got lost

    public function testACreatedObjectWhoseAnswerGotLostIsStillOurs(): void
    {
        $this->loseTheFirstAnswerToAPut();
        $bucket = new Bucket($this->fake->client(retries: true), 'media');

        self::assertTrue($bucket->create('new.txt', 'mine', 'text/plain'));

        self::assertCount(2, preg_grep('#^put media/new.txt$#', $this->fake->calls), 'The request was sent again.');
        self::assertSame('mine', $this->fake->objects['media/new.txt']['body']);
    }

    /** Ours was never written: the other one was quicker, and our first answer got lost on the way. */
    public function testARetryDoesNotTakeWhatSomebodyElseCreated(): void
    {
        $tries = 0;
        $this->fake->before('put', function (string $place) use (&$tries): ?MockResponse {
            if (++$tries > 1) {
                return null;
            }
            $this->fake->put($place, 'mine', meta: ['blockberg-write' => 'of-the-other']);

            return FakeS3::lost();
        });
        $bucket = new Bucket($this->fake->client(retries: true), 'media');

        self::assertFalse($bucket->create('new.txt', 'mine', 'text/plain'));

        self::assertSame(2, $tries);
        self::assertSame('of-the-other', $this->fake->objects['media/new.txt']['meta']['blockberg-write']);
    }

    public function testAnUploadWhoseAnswerGotLostWorksOnce(): void
    {
        $this->loseTheFirstAnswerToAPut();
        $storage = new S3Storage(new Bucket($this->fake->client(retries: true), 'media'));

        $storage->write(self::path('new.txt'), self::stream());

        self::assertSame('new', $this->fake->objects['media/new.txt']['body']);
    }

    private function loseTheFirstAnswerToAPut(): void
    {
        $isLost = false;
        $this->fake->after('put', static function () use (&$isLost): ?MockResponse {
            if ($isLost) {
                return null;
            }
            $isLost = true;

            return FakeS3::lost();
        });
    }

    // ---- deleting

    private function refuseToDelete(string $key): void
    {
        $this->fake->before('deleteMany', static fn (): MockResponse => new MockResponse(
            '<?xml version="1.0" encoding="UTF-8"?><DeleteResult><Error><Key>' . $key . '</Key><Code>AccessDenied</Code><Message>No.</Message></Error></DeleteResult>',
        ));
    }

    public function testAnErrorInTheAnswerToADeleteIsAnError(): void
    {
        $this->refuseToDelete('docs/01.txt');

        $error = $this->assertFails(fn () => $this->storage()->delete(self::path('docs')));

        self::assertStringContainsString('AccessDenied', $error->getMessage());
        $this->assertFails(fn () => $this->data()->delete('texts', self::path('docs')));
    }

    public function testAMoveWhoseOldFilesCannotBeDeletedLosesNothing(): void
    {
        $this->refuseToDelete('docs/01.txt');

        $this->assertFails(fn () => $this->storage()->move(self::path('docs'), self::path('papers')));

        self::assertCount(30, preg_grep('#^docs/\d#', $this->fake->keys('media')));
        self::assertCount(30, preg_grep('#^papers/\d#', $this->fake->keys('media')));
    }

    // ---- a service that always fails

    /** @return array<string, \Closure(self): mixed> */
    private static function work(): array
    {
        return [
            'list' => static fn (self $test) => $test->storage()->list(self::path('docs')),
            'list the main folder' => static fn (self $test) => $test->storage()->list(StoragePath::root()),
            'info' => static fn (self $test) => $test->storage()->info(self::path('cat.txt')),
            'isTaken' => static fn (self $test) => $test->storage()->isTaken(self::path('cat.txt')),
            'read' => static fn (self $test) => $test->storage()->read(self::path('cat.txt')),
            'write' => static fn (self $test) => $test->storage()->write(self::path('new.txt'), self::stream()),
            'write in a folder' => static fn (self $test) => $test->storage()->write(self::path('docs/new.txt'), self::stream()),
            'replace' => static fn (self $test) => $test->storage()->write(self::path('cat.txt'), self::stream(), replace: true),
            'move' => static fn (self $test) => $test->storage()->move(self::path('cat.txt'), self::path('dog.txt')),
            'copy' => static fn (self $test) => $test->storage()->copy(self::path('docs'), self::path('papers')),
            'delete' => static fn (self $test) => $test->storage()->delete(self::path('cat.txt')),
            'create a folder' => static fn (self $test) => $test->storage()->createFolder(self::path('new')),
            'read data' => static fn (self $test) => $test->data()->read('texts', self::path('docs'), 'data.json'),
            'read the data of two' => static fn (self $test) => $test->data()->readMany('texts', array_map(self::path(...), ['docs/01.txt', 'docs/02.txt']), 'data.json'),
            'read the data of many' => static fn (self $test) => $test->data()->readMany('texts', array_map(self::path(...), ['docs/01.txt', 'docs/02.txt', 'docs/03.txt']), 'data.json'),
            'write data' => static fn (self $test) => $test->data()->write('texts', self::path('docs'), 'data.json', 'x'),
            'delete data' => static fn (self $test) => $test->data()->delete('texts', self::path('docs')),
            'move data' => static fn (self $test) => $test->data()->move('texts', self::path('docs'), self::path('papers')),
            'copy data' => static fn (self $test) => $test->data()->copy('texts', self::path('docs'), self::path('papers')),
        ];
    }

    /** @return iterable<string, array{\Closure(self): mixed, \Closure(): MockResponse}> */
    public static function brokenServices(): iterable
    {
        $answers = [
            'a wrong key (403)' => static fn (): MockResponse => FakeS3::error(403, 'InvalidAccessKeyId'),
            'no such bucket' => static fn (): MockResponse => FakeS3::error(404, 'NoSuchBucket'),
            'a server error' => static fn (): MockResponse => FakeS3::error(503, 'SlowDown'),
            'no network' => static fn (): MockResponse => FakeS3::lost(),
        ];
        foreach ($answers as $problem => $answer) {
            foreach (self::work() as $name => $work) {
                // The answer to HEAD does not say which of the two is missing, the bucket or the file.
                if ($name !== 'read' || $problem !== 'no such bucket') {
                    yield $name . ', ' . $problem => [$work, $answer];
                }
            }
        }
    }

    /** Above all not "not found": the library would show an empty folder, or write over what is there. */
    #[DataProvider('brokenServices')]
    public function testABrokenServiceIsAnErrorThatTellsNoSecret(\Closure $work, \Closure $answer): void
    {
        $before = $this->fake->objects;
        $this->fake->before('*', static fn (): MockResponse => $answer());

        $error = $this->assertFails(fn () => $work($this));

        foreach ([FakeS3::KEY, FakeS3::SECRET, FakeS3::HOST, 'http'] as $secret) {
            self::assertStringNotContainsStringIgnoringCase($secret, $error->getMessage());
        }
        // The error log gets the whole chain. The address may be in it, what opens the bucket may not.
        self::assertStringNotContainsString(FakeS3::SECRET, (string) $error);
        self::assertStringNotContainsString('Signature=', (string) $error);
        self::assertSame($before, $this->fake->objects);
    }

    public function testARefusedHeadIsNotTheSameAsNoFile(): void
    {
        $this->fake->before('head', static fn (): MockResponse => FakeS3::error(403, 'AccessDenied'));

        $this->assertFails(fn () => $this->storage()->info(self::path('cat.txt')));
        $this->assertFails(fn () => $this->storage()->write(self::path('missing.txt'), self::stream()));
        self::assertArrayNotHasKey('media/missing.txt', $this->fake->objects);
    }

    /** A packed answer has none. The file would look empty, and an edit would store that. */
    public function testAHeadWithoutALengthIsAnError(): void
    {
        $this->fake->before('head', static fn (): MockResponse => new MockResponse('', ['http_code' => 200]));

        $this->assertFails(fn () => $this->storage()->info(self::path('cat.txt')));
        $this->assertFails(fn () => $this->storage()->read(self::path('cat.txt')));
    }

    public function testAConnectionThatBreaksWhileAFileIsReadIsAnError(): void
    {
        $stream = $this->storage()->read(self::path('cat.txt'));
        $this->fake->before('get', static fn (): MockResponse => FakeS3::lost('a c'));

        $this->assertFails(static fn () => stream_get_contents($stream));
    }
}
