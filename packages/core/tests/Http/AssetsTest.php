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

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Http\Assets;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/** The routes "asset" and "picker.js", and the class behind them. They need the built files (make frontend). */
final class AssetsTest extends MediaTestCase
{
    private const DIST = __DIR__ . '/../../dist';

    public static function files(): iterable
    {
        yield 'the script' => ['app.js', 'text/javascript; charset=utf-8'];
        yield 'the style' => ['app.css', 'text/css; charset=utf-8'];
        yield 'the picker' => ['picker.js', 'text/javascript; charset=utf-8'];
    }

    #[DataProvider('files')]
    public function testSendsTheFileWithoutAnyPermission(string $name, string $type): void
    {
        $this->useLibrary(['access' => null]);

        $response = $this->send(Requests::get('asset', ['name' => $name]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($type, $response->getHeaderLine('Content-Type'));
        self::assertSame(file_get_contents(self::DIST . '/' . $name), (string) $response->getBody());
        self::assertSame('no-cache', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString('sandbox', $response->getHeaderLine('Content-Security-Policy'));
    }

    public function testThePickerHasItsOwnRoute(): void
    {
        $this->useLibrary(['access' => null]);

        $response = $this->send(Requests::get('picker.js'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/javascript; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(file_get_contents(self::DIST . '/picker.js'), (string) $response->getBody());
    }

    public function testTheOwnRouteOfThePickerIgnoresAName(): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::get('picker.js', ['name' => 'app.js']));

        self::assertSame(file_get_contents(self::DIST . '/picker.js'), (string) $response->getBody());
    }

    #[DataProvider('files')]
    public function testTheTagIsTheHashOfTheFileAndAnUnchangedFileGivesNoBody(string $name, string $type): void
    {
        $this->useLibrary(['access' => null]);
        $first = $this->send(Requests::get('asset', ['name' => $name]));
        $tag = $first->getHeaderLine('ETag');

        $again = $this->send(Requests::get('asset', ['name' => $name])->withHeader('If-None-Match', $tag));

        self::assertSame('"' . substr(hash_file('sha256', self::DIST . '/' . $name), 0, 16) . '"', $tag);
        self::assertSame(304, $again->getStatusCode());
        self::assertSame('', (string) $again->getBody());
        self::assertSame($tag, $again->getHeaderLine('ETag'));
        self::assertSame($type, $again->getHeaderLine('Content-Type'));
        self::assertSame('no-cache', $again->getHeaderLine('Cache-Control'));
    }

    public static function otherTags(): iterable
    {
        yield 'another tag' => ['"0123456789abcdef"'];
        yield 'no quotes' => ['0123456789abcdef'];
        yield 'empty' => [''];
        yield 'a star' => ['*'];
    }

    #[DataProvider('otherTags')]
    public function testAFileThatChangedIsSentAgain(string $tag): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::get('asset', ['name' => 'app.js'])->withHeader('If-None-Match', $tag));

        self::assertSame(200, $response->getStatusCode());
        self::assertNotSame('', (string) $response->getBody());
    }

    public function testThePageUsesTheSameVersionAsTheAssetTag(): void
    {
        $this->useLibrary();
        $page = (string) $this->send(Requests::get('app'))->getBody();
        preg_match('/name=app\.js&amp;v=([0-9a-f]{16})/', $page, $found);

        $tag = $this->send(Requests::get('asset', ['name' => 'app.js']))->getHeaderLine('ETag');

        self::assertSame('"' . ($found[1] ?? 'none') . '"', $tag);
    }

    public static function unknownNames(): iterable
    {
        yield 'nothing' => [null];
        yield 'empty' => [''];
        yield 'another script' => ['other.js'];
        yield 'a source map' => ['app.js.map'];
        yield 'upper case' => ['APP.JS'];
        yield 'a trailing space' => ['app.js '];
        yield 'a trailing slash' => ['app.js/'];
        yield 'a null byte' => ["app.js\0.php"];
        yield 'a dot' => ['.'];
        yield 'two dots' => ['..'];
        yield 'a parent folder' => ['../dist/app.js'];
        yield 'a source file' => ['../src/MediaLibrary.php'];
        yield 'a source file by many steps' => ['../../../../../../etc/passwd'];
        yield 'an absolute path' => ['/etc/passwd'];
        yield 'a windows path' => ['..\\src\\Config.php'];
        yield 'an encoded path' => ['..%2fsrc%2fConfig.php'];
        yield 'the composer file' => ['../composer.json'];
        yield 'a hidden file' => ['.gitignore'];
        yield 'a php file' => ['index.php'];
        yield 'a list with the name' => [['app.js']];
        yield 'a list with a key' => [['x' => 'app.js']];
        yield 'a class name' => ['Assets'];
        yield 'a constant name' => ['APP_SCRIPT'];
        yield 'a number' => ['0'];
        yield 'a type table key' => ['text/css; charset=utf-8'];
    }

    #[DataProvider('unknownNames')]
    public function testAnUnknownNameIsNotFoundAsJson(string|array|null $name): void
    {
        $this->useLibrary();
        $query = $name === null ? [] : ['name' => $name];

        $response = $this->send(Requests::get('asset', $query));

        $this->assertError($response, 404, 'not_found');
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringNotContainsString(__DIR__, (string) $response->getBody(), 'No path of the server is shown.');
        self::assertStringNotContainsString('<?php', (string) $response->getBody());
    }

    #[DataProvider('unknownNames')]
    public function testAnUnknownNameIsNotFoundForAVisitorToo(string|array|null $name): void
    {
        $this->useLibrary(['access' => null]);

        $response = $this->send(Requests::get('asset', $name === null ? [] : ['name' => $name]));

        $this->assertError($response, 404, 'not_found');
    }

    public function testAKnownNameWithAKnownTagIsStillNotFoundWhenTheNameIsAList(): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::get('asset', ['name' => ['app.js']])->withHeader('If-None-Match', '"x"'));

        $this->assertError($response, 404, 'not_found');
    }

    #[DataProvider('everyOtherMethod')]
    public function testOnlyGetIsAnswered(string $route, string $method): void
    {
        $response = $this->send(Requests::get($route, ['name' => 'app.js'])->withMethod($method));

        $this->assertError($response, 405, 'method');
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public static function everyOtherMethod(): iterable
    {
        foreach (['asset', 'picker.js'] as $route) {
            foreach (['POST', 'PUT', 'DELETE', 'PATCH', 'HEAD'] as $method) {
                yield $route . ' ' . $method => [$route, $method];
            }
        }
    }

    public function testTheScreensAreNotRoutesOfTheApi(): void
    {
        foreach (\Blockberg\Media\Http\Router::SCREENS as $screen) {
            self::assertNotContains($screen, \Blockberg\Media\Http\Router::routes());
            self::assertSame('GET', \Blockberg\Media\Http\Router::method($screen));
        }
    }

    public function testTheApiRoutesAreStillAllListed(): void
    {
        self::assertSame(
            ['config', 'items', 'folders', 'thumbnail', 'download', 'upload', 'upload-url', 'folder/create', 'rename', 'move', 'copy', 'delete', 'details', 'image/edit'],
            \Blockberg\Media\Http\Router::routes(),
        );
    }

    public function testNothingOutsideTheListIsEverSentFromAFolderOfItsOwn(): void
    {
        $this->put('app.js', 'console.log(1)');
        foreach (['secret.php', 'app.js.map', '.htaccess', 'config.json', 'sub/app.js', 'picker.css'] as $other) {
            $this->put($other, 'SECRET');
        }
        $assets = new Assets($this->root);

        foreach (['secret.php', 'app.js.map', '.htaccess', 'config.json', 'sub/app.js', '../outside/x', 'picker.css', '', 'app.js/', 'App.js'] as $name) {
            self::assertNull($assets->respond($name), $name);
        }
        $sent = $assets->respond('app.js');
        self::assertInstanceOf(ResponseInterface::class, $sent);
        self::assertSame('console.log(1)', (string) $sent->getBody());
    }

    public function testAFileOfItsOwnIsSentWithItsOwnTagThatChangesWithTheContent(): void
    {
        $this->put('app.css', 'a{}');
        $assets = new Assets($this->root);
        $before = $assets->respond('app.css')?->getHeaderLine('ETag');

        $this->put('app.css', 'b{}');
        $after = $assets->respond('app.css')?->getHeaderLine('ETag');

        self::assertNotNull($before);
        self::assertNotSame($before, $after);
        self::assertSame(304, $assets->respond('app.css', (string) $after)?->getStatusCode());
        self::assertSame(200, $assets->respond('app.css', (string) $before)?->getStatusCode());
    }

    public function testAMissingFileIsAConfigErrorThatSaysHowToBuildIt(): void
    {
        $assets = new Assets($this->root);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('make frontend');

        $assets->respond('app.js');
    }

    public function testAMissingFileIsAConfigErrorForTheVersionToo(): void
    {
        $this->expectException(ConfigException::class);

        (new Assets($this->root . '/nowhere'))->version('picker.js');
    }

    public function testTheMessageOfAMissingFileShowsNoPath(): void
    {
        try {
            (new Assets($this->root))->respond('app.css');
            self::fail('A ConfigException was expected.');
        } catch (ConfigException $error) {
            self::assertStringNotContainsString($this->root, $error->getMessage());
        }
    }

    public function testADirectoryNamedLikeAFileIsNotSent(): void
    {
        mkdir($this->root . '/app.js');

        $this->expectException(ConfigException::class);

        (new Assets($this->root))->respond('app.js');
    }

    public function testAnUnknownNameNeverTouchesTheDisk(): void
    {
        $assets = new Assets($this->root . '/does-not-exist');

        self::assertNull($assets->respond('whatever.js'));
    }
}
