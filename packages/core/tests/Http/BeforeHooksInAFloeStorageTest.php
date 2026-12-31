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

namespace Blockberg\Media\Tests\Http;

use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\BeforeDelete;
use Blockberg\Media\Floe\BeforeUpload;
use Blockberg\Media\Floe\StoresData;
use Blockberg\Media\Floe\StoresFiles;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\AsksBefore;
use Blockberg\Media\Tests\Support\FilesAndDataFloe;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\MemoryDataStorage;
use Blockberg\Media\Tests\Support\MemoryStorage;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/** The hooks when the files are not in a folder of this server, but in the storage of a floe. */
final class BeforeHooksInAFloeStorageTest extends MediaTestCase
{
    private MemoryStorage $files;

    private MemoryDataStorage $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = new MemoryStorage();
        $this->data = new MemoryDataStorage();
        $this->files->createFolder(StoragePath::from('sub'));
        $this->store('cat.png', Images::png(8, 8));
        $this->useStorage();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => '']));
    }

    private function useStorage(AsksBefore ...$floes): void
    {
        $this->useLibrary(['folder' => '', 'floes' => [new FilesAndDataFloe($this->files, $this->data), ...$floes]]);
    }

    private function store(string $path, string $content): void
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);
        $this->files->write(StoragePath::from($path), $stream);
    }

    private function change(string $route, array $more = []): ResponseInterface
    {
        $request = Requests::valid($route);

        return $this->send($request->withParsedBody($more + (array) $request->getParsedBody()));
    }

    /** @return array{array<string, string>, mixed} the version of everything in the storage, and what the library shows of it */
    private function state(): array
    {
        return [$this->versions(StoragePath::root()), $this->decode($this->send(Requests::get('items', ['folder' => ''])))];
    }

    /** @return array<string, string> */
    private function versions(StoragePath $folder): array
    {
        $versions = [];
        foreach ($this->files->list($folder) as $item) {
            $versions[$item->path->value] = $item->version;
            $versions += $item->isFolder ? $this->versions($item->path) : [];
        }

        return $versions;
    }

    public static function changes(): iterable
    {
        foreach (['delete', 'rename', 'move', 'image/edit'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('changes')]
    public function testAQuestionChangesNothingAndConfirmingGoesOn(string $route): void
    {
        $this->useStorage(new AsksBefore(Answer::ask('Sure?')));
        $before = $this->state();

        $this->assertError($this->change($route), 409, 'needs_confirmation');
        self::assertSame($before, $this->state());

        $confirmed = $this->change($route, ['confirmed' => '1']);
        self::assertSame(200, $confirmed->getStatusCode(), (string) $confirmed->getBody());
        self::assertNotSame($before, $this->state());
    }

    #[DataProvider('changes')]
    public function testARefusalChangesNothing(string $route): void
    {
        $this->useStorage(new AsksBefore(Answer::refuse('No.')));
        $before = $this->state();

        $this->assertError($this->change($route, ['confirmed' => '1']), 409, 'refused');

        self::assertSame($before, $this->state());
    }

    public function testARefusedUploadIsNotInTheStorage(): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useStorage($floe);
        $before = $this->state();

        $this->assertError($this->send(Requests::upload('', 'cat.png', Images::png())), 409, 'refused');

        self::assertSame('cat-2.png', $floe->asked[0][1]);
        self::assertSame($before, $this->state());
    }

    public function testCountsTheHiddenFilesInTheStorage(): void
    {
        $this->files->createFolder(StoragePath::from('sub/deep'));
        $this->store('sub/deep/data.sql', 'x');
        $this->store('sub/run.exe', 'x');
        $before = $this->state();

        $question = $this->decode($this->send(Requests::post('delete', ['paths' => ['sub']])))['questions'][0];

        self::assertSame(['hidden_files', 2], [$question['code'], $question['count']]);
        self::assertSame($before, $this->state());
    }

    public function testOneFloeStoresTheFilesAndIsAskedBefore(): void
    {
        $floe = new class ($this->files, $this->data) implements StoresFiles, StoresData, BeforeDelete, BeforeUpload {
            public function __construct(private readonly MemoryStorage $files, private readonly MemoryDataStorage $data)
            {
            }

            public function storage(): Storage
            {
                return $this->files;
            }

            public function dataStorage(): ?DataStorage
            {
                return $this->data;
            }

            public function beforeDelete(array $items): ?Answer
            {
                return Answer::ask('It is in the cloud.');
            }

            public function beforeUpload(StoragePath $file, string $mime, int $size): ?Answer
            {
                return $size > 1000 ? Answer::refuse('Too much for the cloud.') : null;
            }
        };
        $this->useLibrary(['folder' => '', 'floes' => [$floe]]);

        $delete = $this->change('delete');
        $small = $this->send(Requests::upload('', 'small.png', Images::png()));
        $large = $this->send(Requests::upload('', 'large.png', str_pad(Images::png(), 1001, "\0")));

        self::assertSame('It is in the cloud.', $this->decode($delete)['questions'][0]['text']);
        self::assertSame(200, $small->getStatusCode());
        self::assertSame('Too much for the cloud.', $this->decode($large)['error']);
        self::assertEqualsCanonicalizing(['sub', 'cat.png', 'small.png'], array_keys($this->versions(StoragePath::root())));
    }
}
