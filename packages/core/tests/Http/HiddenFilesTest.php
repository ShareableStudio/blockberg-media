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
use Blockberg\Media\Tests\Support\AsksBefore;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/** The question of the library itself: a folder to delete has files of types that nobody sees in it. */
final class HiddenFilesTest extends MediaTestCase
{
    private function delete(array $paths, array $more = []): ResponseInterface
    {
        return $this->send(Requests::post('delete', ['paths' => $paths] + $more));
    }

    /** @return array<string, mixed> the question as the API shows it */
    private static function question(int $count): array
    {
        return [
            'text' => 'This also deletes files of types that are not shown here: ' . $count . '.',
            'lines' => [],
            'button' => null,
            'code' => 'hidden_files',
            'count' => $count,
        ];
    }

    public static function foldersWithHiddenFiles(): iterable
    {
        yield 'one' => [['docs/data.sql'], ['docs'], 1];
        yield 'beside files that are shown' => [['docs/cat.png', 'docs/data.sql', 'docs/run.exe'], ['docs'], 2];
        yield 'in folders below' => [['docs/a/b/c/data.sql', 'docs/a/run.exe', 'docs/cat.png'], ['docs'], 2];
        yield 'in several folders' => [['one/data.sql', 'two/deep/data.sql', 'two/x.bin', 'three/cat.png'], ['one', 'two', 'three'], 3];
        yield 'a folder in a chosen folder counts once' => [['docs/a/data.sql'], ['docs', 'docs/a'], 1];
        yield 'without an extension' => [['docs/README'], ['docs'], 1];
        yield 'with the extension of a script in the middle' => [['docs/a.php.jpg'], ['docs'], 1];
        yield 'an SVG, which is off' => [['docs/logo.svg'], ['docs'], 1];
        yield 'beside a dot file' => [['docs/.env', 'docs/data.sql'], ['docs'], 1];
    }

    #[DataProvider('foldersWithHiddenFiles')]
    public function testAsksBeforeFilesAreDeletedThatNobodySaw(array $files, array $chosen, int $count): void
    {
        foreach ($files as $file) {
            $this->put($file, 'x');
        }
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);
        $before = $this->snapshot();

        $response = $this->delete($chosen);

        $this->assertError($response, 409, 'needs_confirmation');
        self::assertSame([self::question($count)], $this->decode($response)['questions']);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $events->events);
    }

    public static function foldersWithoutHiddenFiles(): iterable
    {
        yield 'an empty folder' => [[], ['docs']];
        yield 'only known types' => [['docs/cat.png', 'docs/a/report.pdf', 'docs/a/CAT.JPG'], ['docs']];
        yield 'only dot files' => [['docs/.env', 'docs/.git/config', 'docs/.DS_Store'], ['docs']];
        // As docs/floes.md says: they go with the folder, and nobody is told.
        yield 'names the library can not use' => [['docs/a: b.psd', 'docs/end.psd ', 'docs/con.txt'], ['docs']];
        yield 'a hidden file in a folder that is not chosen' => [['docs/data.sql', 'cat.png'], ['cat.png']];
    }

    #[DataProvider('foldersWithoutHiddenFiles')]
    public function testDeletesAtOnceWhenNothingIsHidden(array $files, array $chosen): void
    {
        mkdir($this->root . '/docs');
        foreach ($files as $file) {
            $this->put($file, 'x');
        }
        $this->useLibrary();

        $response = $this->delete($chosen);

        self::assertSame(['deleted' => $chosen], $this->decode($response));
        self::assertFileDoesNotExist($this->root . '/' . $chosen[0]);
    }

    public function testCountsATypeThatTheApplicationDoesNotAllow(): void
    {
        $this->put('docs/report.pdf', 'x');
        $this->put('docs/cat.png', Images::png());
        $this->useLibrary(['extensions' => ['png']]);

        self::assertSame([self::question(1)], $this->decode($this->delete(['docs']))['questions']);
    }

    public function testDeletesTheFolderWithEverythingAfterTheUserConfirmed(): void
    {
        $this->put('docs/a/data.sql', 'x');
        $this->put('docs/.env', 'x');
        $this->useLibrary();

        $response = $this->delete(['docs'], ['confirmed' => '1']);

        self::assertSame(['deleted' => ['docs']], $this->decode($response));
        self::assertDirectoryDoesNotExist($this->root . '/docs');
    }

    public function testComesAfterTheQuestionOfAFloe(): void
    {
        $this->put('docs/data.sql', 'x');
        $this->useLibrary(['floes' => [new AsksBefore(Answer::ask('Pages use it.', [], 'Delete it anyway'))]]);
        $before = $this->snapshot();

        $questions = $this->decode($this->delete(['docs']))['questions'];

        self::assertSame([['text' => 'Pages use it.', 'lines' => [], 'button' => 'Delete it anyway'], self::question(1)], $questions);
        self::assertSame($before, $this->snapshot());
    }

    public function testARefusalOfAFloeWins(): void
    {
        $this->put('docs/data.sql', 'x');
        $this->useLibrary(['floes' => [new AsksBefore(Answer::refuse('No.'))]]);
        $before = $this->snapshot();

        foreach ([[], ['confirmed' => '1']] as $more) {
            self::assertSame(['error' => 'No.', 'code' => 'refused'], $this->decode($this->delete(['docs'], $more)));
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testMovingAndRenamingAFolderDoNotAsk(): void
    {
        $this->put('docs/data.sql', 'x');
        mkdir($this->root . '/sub');
        $this->useLibrary();

        self::assertSame(200, $this->send(Requests::post('rename', ['path' => 'docs', 'name' => 'files']))->getStatusCode());
        self::assertSame(200, $this->send(Requests::post('move', ['paths' => ['files'], 'target' => 'sub']))->getStatusCode());
        self::assertFileExists($this->root . '/sub/files/data.sql');
    }
}
