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

use Blockberg\Media\Exception\ConflictException;
use Blockberg\Media\Exception\StorageException;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\StorageCases;
use PHPUnit\Framework\Attributes\DataProvider;

/** The cases of every storage, looked at on the disk too, and what only a real disk has. */
final class LocalStorageTest extends MediaTestCase
{
    use StorageCases {
        assertFileAt as private assertStoredFileAt;
        assertFolderAt as private assertStoredFolderAt;
        assertNothingAt as private assertNothingStoredAt;
    }

    private LocalStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = new LocalStorage($this->root);
    }

    protected function storage(): Storage
    {
        return $this->storage;
    }

    /** Written beside the storage, like a file that came by FTP. */
    protected function seedFile(string $path, string $content): void
    {
        $this->put($path, $content);
    }

    protected function seedFolder(string $path): void
    {
        mkdir($this->root . '/' . $path, 0o755, true);
    }

    protected function assertFileAt(string $path, ?string $content = null): void
    {
        self::assertFileExists($this->root . '/' . $path);
        if ($content !== null) {
            self::assertSame($content, file_get_contents($this->root . '/' . $path));
        }
        $this->assertStoredFileAt($path, $content);
    }

    protected function assertFolderAt(string $path): void
    {
        self::assertDirectoryExists($this->root . '/' . $path);
        $this->assertStoredFolderAt($path);
    }

    protected function assertNothingAt(string $path): void
    {
        self::assertFileDoesNotExist($this->root . '/' . $path);
        $this->assertNothingStoredAt($path);
    }

    public function testCreatesTheMediaFolderWhenItIsMissing(): void
    {
        $storage = new LocalStorage($this->base . '/new/deep/folder');

        self::assertDirectoryExists($this->base . '/new/deep/folder');
        self::assertSame([], $storage->list(StoragePath::root()));
    }

    public function testLeavesNoTemporaryFileAfterAConflict(): void
    {
        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('first'));

        try {
            $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('second'));
        } catch (ConflictException) {
        }

        self::assertSame(['.htaccess', 'a.txt'], array_values(array_diff(scandir($this->root), ['.', '..'])));
    }

    public function testLeavesNoTemporaryFileOrHalfFileWhenTheFolderCannotBeWritten(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('The root user can write to any folder.');
        }
        mkdir($this->root . '/locked');
        chmod($this->root . '/locked', 0o555);

        try {
            $this->storage()->write($this->storagePath('locked/a.txt'), $this->streamOf('x'));
            self::fail('A write into a locked folder worked.');
        } catch (StorageException) {
            $this->addToAssertionCount(1);
        } finally {
            chmod($this->root . '/locked', 0o755);
        }

        self::assertSame([], array_values(array_diff(scandir($this->root . '/locked'), ['.', '..'])));
    }

    public function testListsFilesAndFoldersWithoutHiddenOnesOrLinks(): void
    {
        $this->put('a.txt', 'abc');
        mkdir($this->root . '/sub');
        $this->put('sub/b.txt', 'x');
        $this->put('.hidden', 'x');
        symlink($this->outside, $this->root . '/link');

        $items = $this->storage()->list(StoragePath::root());

        self::assertSame(['a.txt', 'sub'], $this->namesIn());
        $byName = [];
        foreach ($items as $item) {
            $byName[$item->path->name()] = $item;
        }
        self::assertTrue($byName['sub']->isFolder);
        self::assertSame(0, $byName['sub']->size);
        self::assertSame(3, $byName['a.txt']->size);
        self::assertSame(['b.txt'], $this->namesIn('sub'));
        self::assertSame('sub/b.txt', $this->storage()->list($this->storagePath('sub'))[0]->path->value);
    }

    /** What a write that was killed leaves, last touched so many seconds ago. */
    private function seedLeftOver(string $path, int $age): void
    {
        $this->put($path, 'half a file');
        touch($this->root . '/' . $path, time() - $age);
    }

    public function testAWriteRemovesTheTemporaryFilesOfAnEarlierDayInItsFolder(): void
    {
        $this->seedLeftOver('sub/.upload-' . str_repeat('0a', 12), 86400 + 60);
        $this->seedLeftOver('sub/.upload-' . str_repeat('f9', 12), 30 * 86400);

        $this->storage()->write($this->storagePath('sub/a.txt'), $this->streamOf('new'));

        self::assertSame(['a.txt'], array_values(array_diff(scandir($this->root . '/sub'), ['.', '..'])));
    }

    public function testAWriteKeepsATemporaryFileThatMayStillBeInUse(): void
    {
        $this->seedLeftOver('.upload-' . str_repeat('0a', 12), 86400 - 60);

        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('new'));

        self::assertFileExists($this->root . '/.upload-' . str_repeat('0a', 12));
    }

    public static function otherOldFiles(): iterable
    {
        yield 'another hidden file' => ['.hidden'];
        yield 'too short' => ['.upload-' . str_repeat('a', 23)];
        yield 'too long' => ['.upload-' . str_repeat('a', 25)];
        yield 'capital letters' => ['.upload-' . str_repeat('A', 24)];
        yield 'no hex digits' => ['.upload-' . str_repeat('z', 24)];
        yield 'with an extension' => ['.upload-' . str_repeat('a', 24) . '.txt'];
        yield 'with a line break behind it' => ['.upload-' . str_repeat('a', 24) . "\n"];
        yield 'not hidden' => ['upload-' . str_repeat('a', 24)];
        yield 'in the folder above' => ['../.upload-' . str_repeat('a', 24)];
        yield 'in another folder' => ['../other/.upload-' . str_repeat('a', 24)];
        yield 'in a folder below' => ['deep/.upload-' . str_repeat('a', 24)];
    }

    #[DataProvider('otherOldFiles')]
    public function testAWriteKeepsOtherOldFiles(string $name): void
    {
        mkdir($this->root . '/sub');
        $this->seedLeftOver('sub/' . $name, 30 * 86400);

        $this->storage()->write($this->storagePath('sub/a.txt'), $this->streamOf('new'));

        self::assertSame('half a file', file_get_contents($this->root . '/sub/' . $name));
    }

    public function testAWriteKeepsAnOldFolderWithTheNameOfATemporaryFile(): void
    {
        $folder = '.upload-' . str_repeat('0a', 12);
        $this->put($folder . '/inside.txt', 'x');
        touch($this->root . '/' . $folder, time() - 30 * 86400);

        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('new'));

        self::assertFileExists($this->root . '/' . $folder . '/inside.txt');
    }

    public function testAWriteKeepsALinkWithTheNameOfATemporaryFileAndWhatItPointsAt(): void
    {
        $link = $this->root . '/.upload-' . str_repeat('0a', 12);
        $this->put('old.txt', 'x', $this->outside);
        touch($this->outside . '/old.txt', time() - 30 * 86400);
        symlink($this->outside . '/old.txt', $link);

        $this->storage()->write($this->storagePath('a.txt'), $this->streamOf('new'));

        self::assertTrue(is_link($link));
        self::assertFileExists($this->outside . '/old.txt');
    }
}
