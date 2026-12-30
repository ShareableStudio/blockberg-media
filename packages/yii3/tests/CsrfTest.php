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

namespace Blockberg\Media\Yii3\Tests;

use Blockberg\Media\Yii3\Tests\Support\Pictures;
use Blockberg\Media\Yii3\Tests\Support\TestCase;
use Blockberg\Media\Yii3\Tests\Support\YiiApp;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Csrf\CsrfTokenMiddleware;

final class CsrfTest extends TestCase
{
    public function testTheTokenOfConfigIsAcceptedByTheFrameworksOwnToken(): void
    {
        $app = $this->app();
        $app->signIn();

        $token = $app->token();

        self::assertTrue($app->container->get(CsrfTokenInterface::class)->validate($token));
    }

    public function testATokenOfTheFrameworkIsAcceptedByTheLibrary(): void
    {
        $app = $this->app();
        $app->signIn();

        $response = $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], $app->frameworkToken());

        self::assertSame(200, $response->getStatusCode());
        self::assertDirectoryExists($app->media() . '/made');
    }

    public function testTheTokenOfConfigWorksAsAFormField(): void
    {
        $app = $this->app();
        $app->signIn();

        $response = $app->postForm('folder/create', ['_token' => $app->token(), 'folder' => '', 'name' => 'by-form'], null);

        self::assertSame(200, $response->getStatusCode());
        self::assertDirectoryExists($app->media() . '/by-form');
    }

    public function testRefusesAMissingToken(): void
    {
        $app = $this->app();
        $app->signIn();
        $app->putFile('cat.png', Pictures::png());
        $before = $app->tree();

        $responses = [
            $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], null),
            $app->postJson('delete', ['paths' => ['cat.png']], null),
            $app->postJson('rename', ['path' => 'cat.png', 'name' => 'dog.png'], null),
            $app->upload('dog.png', Pictures::png(), ['folder' => ''], null),
        ];

        foreach ($responses as $response) {
            self::assertSame(403, $response->getStatusCode());
            self::assertSame('csrf', YiiApp::json($response)['code']);
        }
        self::assertSame($before, $app->tree());
    }

    public function testRefusesAWrongToken(): void
    {
        $app = $this->app();
        $app->signIn();
        $before = $app->tree();

        $response = $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], 'not-the-token');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('csrf', YiiApp::json($response)['code']);
        self::assertSame($before, $app->tree());
    }

    public function testRefusesATokenOfAnotherSession(): void
    {
        $other = $this->app();
        $other->signIn('2');
        $foreign = $other->token();

        $app = $this->app();
        $app->signIn();
        $before = $app->tree();

        $response = $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], $foreign);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame($before, $app->tree());
    }

    public function testRefusesAnEmptyToken(): void
    {
        $app = $this->app();
        $app->signIn();
        $app->token();

        $response = $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], '');

        self::assertSame(403, $response->getStatusCode());
        self::assertDirectoryDoesNotExist($app->media() . '/made');
    }

    public function testTheFrameworksCsrfMiddlewareLetsTheTokenOfConfigThrough(): void
    {
        $app = $this->app(['permission' => 'media', 'middlewares' => ['csrf' => CsrfTokenMiddleware::class]]);
        $app->signIn();

        $response = $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], $app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertDirectoryExists($app->media() . '/made');
    }

    public function testTheFrameworksCsrfMiddlewareRefusesAWrongTokenBeforeTheLibrary(): void
    {
        $app = $this->app(['permission' => 'media', 'middlewares' => ['csrf' => CsrfTokenMiddleware::class]]);
        $app->signIn();
        $app->token();
        $before = $app->tree();

        $response = $app->postJson('folder/create', ['folder' => '', 'name' => 'made'], 'wrong');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame($before, $app->tree());
    }

    public function testTheFrameworksCsrfMiddlewareLeavesAReadAlone(): void
    {
        $app = $this->app(['permission' => 'media', 'middlewares' => ['csrf' => CsrfTokenMiddleware::class]]);
        $app->signIn();

        self::assertSame(200, $app->get('items')->getStatusCode());
    }

    public function testTheLibraryRefusesATokenOnlyInTheAddress(): void
    {
        $app = $this->app();
        $app->signIn();
        $token = $app->token();
        $before = $app->tree();

        $request = (new \Nyholm\Psr7\ServerRequest('POST', YiiApp::PATH . '?r=folder/create&_token=' . $token))
            ->withQueryParams(['r' => 'folder/create', '_token' => $token])
            ->withParsedBody(['folder' => '', 'name' => 'by-address']);
        $response = $app->handle($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('csrf', YiiApp::json($response)['code']);
        self::assertSame($before, $app->tree());
    }
}
