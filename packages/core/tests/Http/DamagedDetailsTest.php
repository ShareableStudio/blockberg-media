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

use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class DamagedDetailsTest extends MediaTestCase
{
    private const DAMAGED = '{"cat.png":{"alt":"Rescue';

    public static function damagedPlaces(): iterable
    {
        yield 'in the folder the file comes from' => ['.blockberg/details/.details.json'];
        yield 'in the folder the file goes to' => ['.blockberg/details/sub/.details.json'];
    }

    private function prepare(string $damaged): void
    {
        $this->put('cat.png', Images::png());
        mkdir($this->root . '/sub');
        $this->useLibrary();
        $this->put($damaged, self::DAMAGED, $this->root);
    }

    /** The media folder without the library's own data folder, which may get its closing rules. */
    private function mediaFiles(): array
    {
        return array_filter(
            $this->snapshot($this->root),
            static fn (string $key): bool => !str_starts_with($key, '.blockberg'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    #[DataProvider('damagedPlaces')]
    public function testAMoveWithDamagedDetailsFailsAndLeavesTheFileWhereItWas(string $damaged): void
    {
        $this->prepare($damaged);
        $before = $this->mediaFiles();

        try {
            $this->send(Requests::post('move', ['paths' => ['cat.png'], 'target' => 'sub']));
            self::fail('The move went on with damaged details.');
        } catch (StorageException) {
            self::assertFileExists($this->root . '/cat.png');
            self::assertFileDoesNotExist($this->root . '/sub/cat.png');
            self::assertSame($before, $this->mediaFiles());
        }
    }

    public function testARenameWithDamagedDetailsFailsAndLeavesTheFileWhereItWas(): void
    {
        $this->prepare('.blockberg/details/.details.json');
        $before = $this->mediaFiles();

        try {
            $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));
            self::fail('The rename went on with damaged details.');
        } catch (StorageException) {
            self::assertFileExists($this->root . '/cat.png');
            self::assertFileDoesNotExist($this->root . '/dog.png');
            self::assertSame($before, $this->mediaFiles());
        }
    }

    public function testRenamingAFolderWithDamagedDetailsInItsParentFailsAndKeepsTheFolder(): void
    {
        $this->prepare('.blockberg/details/.details.json');

        try {
            $this->send(Requests::post('rename', ['path' => 'sub', 'name' => 'other']));
            self::fail('The rename went on with damaged details.');
        } catch (StorageException) {
            self::assertDirectoryExists($this->root . '/sub');
            self::assertDirectoryDoesNotExist($this->root . '/other');
        }
    }

    public function testAnUploadWithDamagedDetailsFailsBeforeAnythingIsStored(): void
    {
        $this->prepare('.blockberg/details/sub/.details.json');
        $before = $this->mediaFiles();

        try {
            $this->send(Requests::upload('sub', 'new.png', Images::png()));
            self::fail('The upload went on with damaged details.');
        } catch (StorageException) {
            self::assertSame($before, $this->mediaFiles());
            self::assertSame(self::DAMAGED, file_get_contents($this->root . '/.blockberg/details/sub/.details.json'));
        }
    }

    public function testReadingCreatesNothingInTheMediaFolder(): void
    {
        $this->seedStandard();
        $this->put('Tài liệu/ghi chú.txt', 'x');
        $this->useLibrary();
        $before = $this->mediaFiles();

        $this->send(Requests::get('items', ['folder' => '']));
        $this->send(Requests::get('items', ['folder' => 'Tài liệu']));
        $this->send(Requests::get('items', ['folder' => '', 'search' => 'ghi']));
        $this->send(Requests::get('folders', ['folder' => '']));
        $this->send(Requests::get('download', ['path' => 'cat.png']));
        $this->send(Requests::get('config'));

        self::assertSame($before, $this->mediaFiles());
        self::assertDirectoryDoesNotExist($this->root . '/.blockberg');
    }
}
