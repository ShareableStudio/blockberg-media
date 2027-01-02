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

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Storage\DataStorage;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\DataStorageCases;
use Blockberg\Media\Tests\Support\MediaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The cases of every data storage, and what only a folder on this server has. */
final class PrivateFilesTest extends MediaTestCase
{
    use DataStorageCases;

    private ?PrivateFiles $files = null;

    protected function dataStorage(): DataStorage
    {
        return $this->files ??= new PrivateFiles($this->base . '/data');
    }

    public function testReadingMakesNoFolder(): void
    {
        self::assertNull($this->readData('cat.jpg'));

        self::assertDirectoryDoesNotExist($this->base . '/data');
    }

    public function testWritingClosesTheFolderForTheWebServer(): void
    {
        $this->writeData('cat.jpg', 'x');

        self::assertStringContainsString('Require all denied', (string) file_get_contents($this->base . '/data/.htaccess'));
    }

    public function testLeavesNoTemporaryFileAfterWriting(): void
    {
        $this->writeData('cat.jpg', 'one');
        $this->writeData('cat.jpg', 'two');

        self::assertSame(['.data.json'], array_values(array_diff(scandir($this->base . '/data/texts/cat.jpg') ?: [], ['.', '..'])));
    }

    public static function writingWithoutAFolder(): iterable
    {
        yield 'write' => [static fn (PrivateFiles $files) => $files->write('bbm-area', StoragePath::from('cat.jpg'), 'data', 'x')];
        yield 'write for the main folder' => [static fn (PrivateFiles $files) => $files->write('bbm-area', StoragePath::root(), 'data', 'x')];
        yield 'lock' => [static fn (PrivateFiles $files) => $files->locked(static fn () => self::fail('The work was run.'))];
    }

    #[DataProvider('writingWithoutAFolder')]
    public function testWithoutAFolderNothingIsWrittenAtTheRootOfTheDisk(\Closure $write): void
    {
        $before = scandir('/');

        try {
            $write(new PrivateFiles(''));
            self::fail('Data was written without a folder.');
        } catch (ConfigException) {
            self::assertSame($before, scandir('/'));
        }
    }

    public function testWithoutAFolderThereIsNothingToRead(): void
    {
        self::assertNull((new PrivateFiles(''))->read('texts', StoragePath::from('cat.jpg'), 'data.json'));
    }

    public static function caseOnlyMoves(): iterable
    {
        yield 'plain letters' => ['album', 'Album'];
        yield 'letters with marks' => ['ảnh', 'Ảnh'];
    }

    /** There they are two folders, and the older one is not to stop the move or to mix with what is moved. */
    #[DataProvider('caseOnlyMoves')]
    public function testAMoveThatChangesOnlyTheCaseReplacesTheOtherFolderOnADiskThatTellsCaseApart(string $from, string $to): void
    {
        $this->skipOnADiskThatIgnoresCase();
        $this->writeData($from . '/one.jpg', 'moved');
        $this->writeData($to . '/one.jpg', 'left over');
        $this->writeData($to . '/old.jpg', 'left over');

        $this->dataStorage()->move('texts', StoragePath::from($from), StoragePath::from($to));

        self::assertSame('moved', $this->readData($to . '/one.jpg'));
        self::assertNull($this->readData($to . '/old.jpg'));
        self::assertNull($this->readData($from . '/one.jpg'));
    }

    private function skipOnADiskThatIgnoresCase(): void
    {
        file_put_contents($this->base . '/probe', 'x');
        if (file_exists($this->base . '/PROBE')) {
            self::markTestSkipped('This disk takes upper case and lower case for the same.');
        }
    }

    public function testLockedRunsTheWorkOnceAndGivesItsResult(): void
    {
        $files = new PrivateFiles($this->base . '/data');
        $runs = 0;

        $result = $files->locked(static function () use (&$runs, $files): string {
            ++$runs;
            $files->write('texts', StoragePath::from('cat.jpg'), 'data.json', 'written inside');

            return 'result of ' . $files->read('texts', StoragePath::from('cat.jpg'), 'data.json');
        });

        self::assertSame(1, $runs);
        self::assertSame('result of written inside', $result);
    }

    public function testWorkThatFailsPassesItsErrorOnAndOpensTheLock(): void
    {
        $files = new PrivateFiles($this->base . '/data');
        $error = new \RuntimeException('The work failed.');

        try {
            $files->locked(static fn () => throw $error);
            self::fail('The error was swallowed.');
        } catch (\RuntimeException $caught) {
            self::assertSame($error, $caught);
        }

        self::assertSame('next', $files->locked(static fn (): string => 'next'));
    }
}
