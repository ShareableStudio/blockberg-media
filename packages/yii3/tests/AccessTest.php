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
use PHPUnit\Framework\Attributes\DataProvider;

final class AccessTest extends TestCase
{
    private const NOT_CONFIGURED = 'Nobody may use this library yet. Give Config an access function that says who: access: fn () => isset($_SESSION[\'user_id\'])';

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function readRoutes(): iterable
    {
        yield 'config' => ['config', []];
        yield 'items' => ['items', ['folder' => '']];
        yield 'folders' => ['folders', ['folder' => '']];
        yield 'thumbnail' => ['thumbnail', ['path' => 'cat.jpg']];
        yield 'download' => ['download', ['path' => 'cat.jpg']];
    }

    #[DataProvider('readRoutes')]
    public function testRefusesEveryReadBeforeAccessIsConfigured(string $route, array $query): void
    {
        $app = $this->app(['permission' => null]);
        $app->signIn();
        $app->putFile('cat.jpg', Pictures::jpeg());
        $before = $app->tree();

        $response = $app->get($route, $query);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => self::NOT_CONFIGURED, 'code' => 'access_denied'], YiiApp::json($response));
        self::assertSame($before, $app->tree());
        self::assertSame([], $app->access->asked, 'the application was asked although nothing was configured');
    }

    public function testRefusesEveryWriteBeforeAccessIsConfigured(): void
    {
        $app = $this->app(['permission' => null]);
        $app->signIn();
        $app->putFile('cat.jpg', Pictures::jpeg());
        $before = $app->tree();
        // The token of the framework: "config" is refused too, so a page could not have got one from it.
        $token = $app->frameworkToken();
        $writes = [
            'upload' => static fn () => $app->upload('dog.jpg', Pictures::jpeg(), ['folder' => ''], $token),
            'folder/create' => static fn () => $app->postJson('folder/create', ['folder' => '', 'name' => 'new'], $token),
            'rename' => static fn () => $app->postJson('rename', ['path' => 'cat.jpg', 'name' => 'dog.jpg'], $token),
            'delete' => static fn () => $app->postJson('delete', ['paths' => ['cat.jpg']], $token),
        ];

        foreach ($writes as $route => $send) {
            $response = $send();

            self::assertSame(403, $response->getStatusCode(), $route);
            self::assertSame(['error' => self::NOT_CONFIGURED, 'code' => 'access_denied'], YiiApp::json($response), $route);
            self::assertSame($before, $app->tree(), $route . ' wrote something');
        }
    }

    public function testRefusesTheAppPageBeforeAccessIsConfiguredWithoutLosingItsHeaders(): void
    {
        $app = $this->app(['permission' => null]);
        $app->signIn();

        $response = $app->get('app');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString("default-src 'none'", $response->getHeaderLine('Content-Security-Policy'));
        self::assertStringContainsString('Nobody may use this library yet.', (string) $response->getBody());
    }

    public function testRefusesAGuest(): void
    {
        $app = $this->app();
        $app->putFile('cat.jpg', Pictures::jpeg());

        $response = $app->get('items');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => 'You are not allowed to do this.', 'code' => 'access_denied'], YiiApp::json($response));
        self::assertNull($app->access->asked[0]['user']);
        self::assertFileDoesNotExist($app->media() . '/.htaccess', 'A refused guest made the library write in the media folder.');
    }

    public function testRefusesAGuestAfterSigningOut(): void
    {
        $app = $this->app();
        $app->signIn();
        self::assertSame(200, $app->get('items')->getStatusCode());

        $app->signOut();

        self::assertSame(403, $app->get('items')->getStatusCode());
    }

    public function testAsksTheApplicationWithTheConfiguredPermissionAndThePathAndTheSignedInUser(): void
    {
        $app = $this->app(['permission' => 'media.manage']);
        $app->signIn('42');
        $app->putFile('images/cat.jpg', Pictures::jpeg());

        $app->get('items', ['folder' => 'images']);

        self::assertContains('media.manage', array_column($app->access->asked, 'permission'));
        self::assertContains(['View', 'images'], $app->questions());
        self::assertSame('42', (string) $app->access->asked[0]['user']);

        $token = $app->token();
        $app->access->asked = [];
        self::assertSame(200, $app->postJson('folder/create', ['folder' => 'images', 'name' => 'new'], $token)->getStatusCode());
        self::assertContains(['CreateFolder', 'images'], $app->questions());
        self::assertContains(['CreateFolder', 'images/new'], $app->questions());

        $app->access->asked = [];
        self::assertSame(200, $app->postJson('delete', ['paths' => ['images/cat.jpg']], $token)->getStatusCode());
        self::assertSame([['Delete', 'images/cat.jpg']], $app->questions());
    }

    public function testMayAllowViewingAndRefuseDeleting(): void
    {
        $app = $this->app(rule: static fn (string $permission, array $parameters): bool => $parameters['permission']->name === 'View');
        $app->signIn();
        $app->putFile('cat.jpg', Pictures::jpeg());
        $before = $app->tree();
        $token = $app->token();

        self::assertSame(200, $app->get('items')->getStatusCode());
        $response = $app->postJson('delete', ['paths' => ['cat.jpg']], $token);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['error' => 'You are not allowed to do this.', 'code' => 'access_denied'], YiiApp::json($response));
        self::assertSame($before, $app->tree());
    }

    public function testMayRefuseOneFolder(): void
    {
        $app = $this->app(rule: static fn (string $permission, array $parameters): bool => !$parameters['path']->isWithin(\Blockberg\Media\Storage\StoragePath::from('private')));
        $app->signIn();
        $app->putFile('public/a.jpg', Pictures::jpeg());
        $app->putFile('private/b.jpg', Pictures::jpeg());

        self::assertSame(200, $app->get('items', ['folder' => 'public'])->getStatusCode());
        self::assertSame(403, $app->get('items', ['folder' => 'private'])->getStatusCode());
        self::assertSame(403, $app->get('download', ['path' => 'private/b.jpg'])->getStatusCode());
    }
}
