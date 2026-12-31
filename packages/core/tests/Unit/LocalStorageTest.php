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
}
