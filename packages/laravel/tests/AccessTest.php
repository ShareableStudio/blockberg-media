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

namespace Blockberg\Media\Laravel\Tests;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\TestCase;
use Blockberg\Media\Storage\StoragePath;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccessTest extends TestCase
{
    private const NOT_CONFIGURED = 'Nobody may use this library yet. Give Config an access function that says who: access: fn () => isset($_SESSION[\'user_id\'])';

    protected function withoutAuthMiddleware($app): void
    {
        $app['config']->set('blockberg-media.middleware', ['web']);
    }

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
        $this->putFile('cat.jpg', Pictures::jpeg());
        $before = $this->tree();

        $response = $this->signIn()->read($route, $query);

        $response->assertForbidden();
        $response->assertJson(['error' => self::NOT_CONFIGURED, 'code' => 'access_denied']);
        self::assertSame($before, $this->tree());
    }

    public function testRefusesEveryWriteBeforeAccessIsConfigured(): void
    {
        $this->putFile('cat.jpg', Pictures::jpeg());
        $before = $this->tree();
        $writes = [
            'upload' => fn () => $this->sendUpload('dog.jpg', Pictures::jpeg(), ['folder' => ''], 'known-token'),
            'folder/create' => fn () => $this->sendJson('folder/create', ['folder' => '', 'name' => 'new'], 'known-token'),
            'rename' => fn () => $this->sendJson('rename', ['path' => 'cat.jpg', 'name' => 'dog.jpg'], 'known-token'),
            'delete' => fn () => $this->sendJson('delete', ['paths' => ['cat.jpg']], 'known-token'),
        ];

        foreach ($writes as $route => $send) {
            $this->signIn()->withSession(['_token' => 'known-token']);
            $response = $send();

            $response->assertForbidden();
            $response->assertJson(['error' => self::NOT_CONFIGURED, 'code' => 'access_denied']);
            self::assertSame($before, $this->tree(), $route . ' wrote something');
        }
    }

    public function testRefusesTheAppPageBeforeAccessIsConfiguredWithoutLosingItsHeaders(): void
    {
        $response = $this->signIn()->call('GET', self::PATH, ['r' => 'app']);

        $response->assertForbidden();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        self::assertStringContainsString('Nobody may use this library yet.', (string) $response->getContent());
    }

    public function testRefusesAGuestBeforeTheLibraryIsReached(): void
    {
        $this->allowEverything();

        $this->read('config')->assertUnauthorized();
        self::assertFileDoesNotExist($this->media . '/.htaccess');
    }

    #[DefineEnvironment('withoutAuthMiddleware')]
    public function testRefusesAGuestWhenOnlyTheGateDecides(): void
    {
        Gate::define('blockberg-media', static fn (Authenticatable $user): bool => true);

        $response = $this->read('config');

        $response->assertForbidden();
        $response->assertJson(['error' => 'You are not allowed to do this.', 'code' => 'access_denied']);
        self::assertFileDoesNotExist($this->media . '/.htaccess', 'A refused guest made the library write in the media folder.');
    }

    public function testAsksTheGateWithThePermissionAndThePath(): void
    {
        $asked = [];
        Gate::define('blockberg-media', function ($user, Permission $permission, StoragePath $path) use (&$asked): bool {
            $asked[] = [$permission, (string) $path];

            return true;
        });
        $this->putFile('images/cat.jpg', Pictures::jpeg());
        $this->signIn();

        $this->read('items', ['folder' => 'images'])->assertOk();
        self::assertContains([Permission::View, 'images'], $asked);

        $token = $this->token();
        $asked = [];
        $this->sendJson('folder/create', ['folder' => 'images', 'name' => 'new'], $token)->assertOk();
        self::assertContains([Permission::CreateFolder, 'images'], $asked);
        self::assertContains([Permission::CreateFolder, 'images/new'], $asked);

        $asked = [];
        $this->sendJson('delete', ['paths' => ['images/cat.jpg']], $token)->assertOk();
        self::assertSame([[Permission::Delete, 'images/cat.jpg']], $asked);
    }

    public function testMayAllowViewingAndRefuseDeleting(): void
    {
        Gate::define('blockberg-media', static fn ($user, Permission $permission): bool => $permission === Permission::View);
        $this->putFile('cat.jpg', Pictures::jpeg());
        $before = $this->tree();
        $this->signIn();

        $this->read('items')->assertOk();
        $response = $this->sendJson('delete', ['paths' => ['cat.jpg']], $this->token());

        $response->assertForbidden();
        $response->assertJson(['error' => 'You are not allowed to do this.', 'code' => 'access_denied']);
        self::assertSame($before, $this->tree());
    }

    public function testMayRefuseOneFolder(): void
    {
        Gate::define('blockberg-media', static fn ($user, Permission $permission, StoragePath $path): bool => !$path->isWithin(StoragePath::from('private')));
        $this->putFile('public/a.jpg', Pictures::jpeg());
        $this->putFile('private/b.jpg', Pictures::jpeg());
        $this->signIn();

        $this->read('items', ['folder' => 'public'])->assertOk();
        $this->read('items', ['folder' => 'private'])->assertForbidden();
        $this->read('download', ['path' => 'private/b.jpg'])->assertForbidden();
    }
}
