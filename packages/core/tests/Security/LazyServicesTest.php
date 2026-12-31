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

namespace Blockberg\Media\Tests\Security;

use Blockberg\Media\Access\CallbackAccess;
use Blockberg\Media\Action\Browse\ShowSettings;
use Blockberg\Media\Exception\AccessDeniedException;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\MediaLibrary;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\ArrayCsrf;
use Blockberg\Media\Tests\Support\FilesAndDataFloe;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** A refused request touches no file: the storage is made only for the first action that is allowed. */
final class LazyServicesTest extends MediaTestCase
{
    public function testARefusedActionNeverMakesTheServices(): void
    {
        $made = 0;
        $runner = new ActionRunner(
            new CallbackAccess(static fn (): bool => false),
            function () use (&$made): Services {
                ++$made;

                return $this->services();
            },
        );

        try {
            $runner->run(new ShowSettings());
            self::fail('A refused action was run.');
        } catch (AccessDeniedException) {
            self::assertSame(0, $made);
        }
    }

    public function testTheServicesAreMadeOnceForTheFirstAllowedAction(): void
    {
        $made = 0;
        $runner = new ActionRunner(
            new CallbackAccess(static fn (): bool => true),
            function () use (&$made): Services {
                ++$made;

                return $this->services();
            },
        );

        $runner->run(new ShowSettings());
        $runner->run(new ShowSettings());

        self::assertSame(1, $made);
    }

    public function testAGuestMakesNoFolderAndNoHtaccess(): void
    {
        $folder = $this->base . '/not-yet';
        $library = new MediaLibrary($this->config(['folder' => $folder, 'access' => static fn (): bool => false]));

        foreach (['config', 'items', 'thumbnail'] as $route) {
            $response = $library->handle(Requests::get($route, ['folder' => '', 'path' => 'cat.png', 'size' => '160']));
            $this->assertError($response, 403, 'access_denied');
        }
        $response = $library->handle(Requests::get('app'));

        self::assertSame(403, $response->getStatusCode());
        self::assertDirectoryDoesNotExist($folder);
    }

    public function testAGuestLeavesAnExistingFolderWithoutRules(): void
    {
        $library = new MediaLibrary($this->config(['access' => static fn (): bool => false]));

        $this->assertError($library->handle(Requests::get('items', ['folder' => ''])), 403, 'access_denied');
        $this->assertError($library->handle(Requests::upload('', 'a.png', 'x')), 403, 'access_denied');

        self::assertFileDoesNotExist($this->root . '/.htaccess');
        self::assertSame([], array_values(array_diff(scandir($this->root) ?: [], ['.', '..'])));
    }

    public function testTheFirstAllowedRequestWritesTheRulesThatTurnScriptsOff(): void
    {
        $library = new MediaLibrary($this->config());
        self::assertFileDoesNotExist($this->root . '/.htaccess');

        $library->handle(Requests::get('items', ['folder' => '']));

        self::assertFileExists($this->root . '/.htaccess');
    }

    public function testHandleThrowsAConfigErrorForAFolderThatCannotBeMade(): void
    {
        $this->put('blocker', 'a file, not a folder');
        $library = new MediaLibrary($this->config(['folder' => $this->root . '/blocker/media']));

        $this->expectException(ConfigException::class);

        $library->handle(Requests::get('items', ['folder' => '']));
    }

    public function testRunAnswersAFolderThatCannotBeMadeWithAJsonErrorWithoutAPath(): void
    {
        $this->put('blocker', 'a file, not a folder');
        $library = new MediaLibrary($this->config(['folder' => $this->root . '/blocker/media']));
        $log = $this->base . '/error.log';
        $before = ini_set('error_log', $log);
        $saved = [$_SERVER, $_GET, $_POST, $_FILES, $_COOKIE];
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/media.php?r=items&folder=', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => 80];
        $_GET = ['r' => 'items', 'folder' => ''];
        $_POST = $_FILES = $_COOKIE = [];

        ob_start();
        try {
            @$library->run();
        } finally {
            $output = (string) ob_get_clean();
            [$_SERVER, $_GET, $_POST, $_FILES, $_COOKIE] = $saved;
            ini_set('error_log', $before === false ? '' : $before);
        }

        $data = json_decode($output, true);
        self::assertIsArray($data, $output);
        self::assertSame('server', $data['code']);
        self::assertStringNotContainsString($this->base, $output);
        self::assertStringNotContainsString('blocker', $output);
        self::assertStringContainsString('blocker', (string) file_get_contents($log), 'The log says what was wrong.');
    }

    public static function routes(): iterable
    {
        foreach (['config', 'items', 'folders', 'thumbnail', 'download', 'upload', 'folder/create', 'rename', 'move', 'copy', 'delete', 'details', 'image/edit'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('routes')]
    public function testAGuestNeverMakesAFloeOpenItsStorage(string $route): void
    {
        $floe = new FilesAndDataFloe();
        $library = new MediaLibrary($this->config(['folder' => '', 'floes' => [$floe], 'access' => static fn (): bool => false]));

        $this->assertError($library->handle(Requests::valid($route)), 403, 'access_denied');

        self::assertSame(0, $floe->asked);
        self::assertSame([[], [], []], [$floe->files->opened, $floe->data->reads, $floe->data->writes]);
    }

    public function testAForgedRequestNeverMakesAFloeOpenItsStorage(): void
    {
        $floe = new FilesAndDataFloe();
        $library = new MediaLibrary($this->config(['folder' => '', 'floes' => [$floe]]));

        $this->assertError($library->handle(Requests::valid('upload', 'not-' . ArrayCsrf::TOKEN)), 403, 'csrf');

        self::assertSame(0, $floe->asked);
        self::assertSame([], $floe->files->list(StoragePath::root()));
    }

    public function testAFloeIsAskedForItsStorageOnceForManyRequests(): void
    {
        $floe = new FilesAndDataFloe();
        $library = new MediaLibrary($this->config(['folder' => '', 'floes' => [$floe]]));

        $library->handle(Requests::get('items', ['folder' => '']));
        $library->handle(Requests::get('items', ['folder' => '']));

        self::assertSame(2, $floe->asked, 'Once for the files and once for the data.');
    }
}
