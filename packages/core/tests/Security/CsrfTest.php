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

use Blockberg\Media\Http\Router;
use Blockberg\Media\Tests\Support\ArrayCsrf;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class CsrfTest extends MediaTestCase
{
    public static function postRoutes(): iterable
    {
        foreach (Router::routes() as $route) {
            if (Router::method($route) === 'POST') {
                yield $route => [$route];
            }
        }
    }

    public static function getRoutes(): iterable
    {
        foreach (Router::routes() as $route) {
            if (Router::method($route) === 'GET') {
                yield $route => [$route];
            }
        }
    }

    #[DataProvider('postRoutes')]
    public function testRefusesAPostWithoutATokenAndChangesNothing(string $route): void
    {
        $this->seedStandard();
        $this->useLibrary(['allowUrl' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::valid($route, null));

        $this->assertError($response, 403, 'csrf');
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('postRoutes')]
    public function testRefusesAPostWithAWrongTokenAndChangesNothing(string $route): void
    {
        $this->seedStandard();
        $this->useLibrary(['allowUrl' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::valid($route, 'not-the-token'));

        $this->assertError($response, 403, 'csrf');
        self::assertSame($before, $this->snapshot());
    }

    public static function almostTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'one character short' => [substr(ArrayCsrf::TOKEN, 0, -1)];
        yield 'one character more' => [ArrayCsrf::TOKEN . 'x'];
        yield 'other case' => [strtoupper(ArrayCsrf::TOKEN)];
        yield 'with a space' => [' ' . ArrayCsrf::TOKEN];
    }

    #[DataProvider('almostTokens')]
    public function testRefusesATokenThatIsAlmostRight(string $token): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('delete', ['paths' => ['cat.png'], '_token' => $token], null));

        $this->assertError($response, 403, 'csrf');
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('getRoutes')]
    public function testAGetNeedsNoToken(string $route): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::valid($route));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function testAcceptsTheTokenInTheHeader(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'by-header'], ArrayCsrf::TOKEN));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertDirectoryExists($this->root . '/by-header');
    }

    public function testAcceptsTheTokenInTheFormField(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'by-field', '_token' => ArrayCsrf::TOKEN], null));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertDirectoryExists($this->root . '/by-field');
    }

    public function testAcceptsTheTokenInAJsonBody(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::json('folder/create', ['folder' => '', 'name' => 'by-json', '_token' => ArrayCsrf::TOKEN], null));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertDirectoryExists($this->root . '/by-json');
    }

    public function testAcceptsTheTokenInTheHeaderOfAJsonRequest(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::json('delete', ['paths' => ['cat.png']]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    public function testAWrongHeaderIsNotRescuedByARightField(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('delete', ['paths' => ['cat.png'], '_token' => ArrayCsrf::TOKEN], 'wrong'));

        $this->assertError($response, 403, 'csrf');
        self::assertSame($before, $this->snapshot());
    }

    public function testTheTokenInTheAddressDoesNotCount(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $request = Requests::post('delete', ['paths' => ['cat.png']], null)
            ->withQueryParams(['r' => 'delete', '_token' => ArrayCsrf::TOKEN]);
        $response = $this->send($request);

        $this->assertError($response, 403, 'csrf');
        self::assertSame($before, $this->snapshot());
    }

    public function testATokenThatIsNotTextIsNotAccepted(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('delete', ['paths' => ['cat.png'], '_token' => [ArrayCsrf::TOKEN]], null));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        self::assertLessThan(500, $response->getStatusCode());
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('postRoutes')]
    public function testAGetCannotDoWhatAPostDoes(string $route): void
    {
        $this->seedStandard();
        $this->useLibrary(['allowUrl' => true]);
        $before = $this->snapshot();

        $request = Requests::get($route, ['folder' => '', 'name' => 'x', 'path' => 'cat.png', 'paths' => ['cat.png'], 'target' => 'sub']);
        $response = $this->send($request);

        $this->assertError($response, 405, 'method');
        self::assertSame('POST', $response->getHeaderLine('Allow'));
        self::assertSame($before, $this->snapshot());
    }

    public function testTheConfigAnswerCarriesTheTokenOnlyForSomeoneAllowedToView(): void
    {
        $this->useLibrary();
        $allowed = $this->decode($this->send(Requests::get('config')));
        $this->useLibrary(['access' => null]);
        $refused = $this->send(Requests::get('config'));

        self::assertSame(ArrayCsrf::TOKEN, $allowed['csrfToken']);
        self::assertStringNotContainsString(ArrayCsrf::TOKEN, (string) $refused->getBody());
    }
}
