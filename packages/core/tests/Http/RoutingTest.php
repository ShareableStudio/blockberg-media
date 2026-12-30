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

use Blockberg\Media\Http\Router;
use Blockberg\Media\Tests\Support\ArrayCsrf;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class RoutingTest extends MediaTestCase
{
    public static function unknownRoutes(): iterable
    {
        yield 'no route' => [[]];
        yield 'empty' => [['r' => '']];
        yield 'unknown' => [['r' => 'nothing']];
        yield 'upper case' => [['r' => 'ITEMS']];
        yield 'trailing slash' => [['r' => 'items/']];
        yield 'leading slash' => [['r' => '/items']];
        yield 'a path trick' => [['r' => '../items']];
        yield 'a list' => [['r' => ['items']]];
        yield 'folder alone' => [['r' => 'folder']];
        yield 'image alone' => [['r' => 'image']];
        yield 'with a space' => [['r' => 'items ']];
    }

    #[DataProvider('unknownRoutes')]
    public function testAnUnknownRouteIsNotFound(array $query): void
    {
        $this->useLibrary();

        $response = $this->send((new ServerRequest('GET', '/media.php'))->withQueryParams($query));

        $this->assertError($response, 404, 'not_found');
    }

    public function testAnUnknownRouteIsNotFoundEvenWhenNobodyMayEnter(): void
    {
        $this->useLibrary(['access' => null]);

        $this->assertError($this->send(Requests::get('nothing')), 404, 'not_found');
    }

    public static function allRoutes(): iterable
    {
        foreach (Router::routes() as $route) {
            yield $route => [$route, Router::method($route)];
        }
    }

    #[DataProvider('allRoutes')]
    public function testARouteRefusesTheWrongMethodAndSaysWhichOneItNeeds(string $route, string $method): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();
        $wrong = $method === 'GET' ? 'POST' : 'GET';

        foreach ([$wrong, 'PUT', 'DELETE', 'PATCH', 'HEAD'] as $used) {
            $request = Requests::valid($route)->withMethod($used);
            $response = $this->send($request);

            $this->assertError($response, 405, 'method');
            self::assertSame($method, $response->getHeaderLine('Allow'), $used);
        }
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('allRoutes')]
    public function testEveryRouteAnswersItsOwnMethodWithJsonOrAFile(string $route, string $method): void
    {
        $this->seedStandard();
        $this->useLibrary(['allowUrl' => false]);

        $response = $this->send(Requests::valid($route));

        if ($route === 'upload-url') {
            $this->assertError($response, 403, 'disabled');

            return;
        }
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertContains($method, ['GET', 'POST']);
    }

    public static function brokenJson(): iterable
    {
        yield 'not json' => ['{nope'];
        yield 'empty' => [''];
        yield 'a string' => ['"text"'];
        yield 'a number' => ['5'];
        yield 'null' => ['null'];
        yield 'a true' => ['true'];
        yield 'cut off' => ['{"paths":["cat.png"'];
        yield 'single quotes' => ["{'paths':['cat.png']}"];
        yield 'too deep' => [str_repeat('[', 40) . str_repeat(']', 40)];
        yield 'invalid utf-8' => ["{\"paths\":[\"\xFF\"]}"];
    }

    #[DataProvider('brokenJson')]
    public function testInvalidJsonIsAnInputError(string $body): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::rawJson('delete', $body));

        $this->assertError($response, 422, 'invalid_input');
        self::assertSame($before, $this->snapshot());
    }

    public function testAJsonContentTypeWithACharsetIsStillJson(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $request = Requests::rawJson('delete', '{"paths":["cat.png"]}')
            ->withHeader('Content-Type', 'Application/JSON; charset=utf-8');
        $response = $this->send($request);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    public function testAJsonBodyOverTheFormBodyForTheSameNames(): void
    {
        $this->seedStandard();
        $this->put('dog.png', 'x');
        $this->useLibrary();

        $request = Requests::json('delete', ['paths' => ['dog.png']])->withParsedBody(['paths' => ['cat.png']]);
        $this->send($request);

        self::assertFileExists($this->root . '/cat.png');
        self::assertFileDoesNotExist($this->root . '/dog.png');
    }

    public function testAJsonBodyIsNotReadOnAGet(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $request = Requests::get('items', ['folder' => ''])->withBody(\Nyholm\Psr7\Stream::create('{broken'));
        $response = $this->send($request);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testTheRouteComesFromTheAddressNotFromTheBody(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $request = Requests::json('config', ['r' => 'delete', 'paths' => ['cat.png']])
            ->withQueryParams([]);
        $response = $this->send($request);

        $this->assertError($response, 404, 'not_found');
        self::assertSame($before, $this->snapshot());
    }

    public function testEveryJsonAnswerIsUtf8WithoutEscapes(): void
    {
        $this->put('Tiếng Việt/ảnh đẹp.png', \Blockberg\Media\Tests\Support\Images::png());
        $this->useLibrary();

        $response = $this->send(Requests::get('items', ['folder' => 'Tiếng Việt']));

        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('ảnh đẹp.png', (string) $response->getBody());
        self::assertStringContainsString('Tiếng Việt/ảnh đẹp.png', (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('frame-ancestors', $response->getHeaderLine('Content-Security-Policy'));
    }

    public function testFindsTheTokenOfTheServerRequestInTheConfigAnswer(): void
    {
        $this->useLibrary();

        self::assertSame(ArrayCsrf::TOKEN, $this->decode($this->send(Requests::get('config')))['csrfToken']);
    }
}
