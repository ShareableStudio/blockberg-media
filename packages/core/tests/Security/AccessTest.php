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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Http\Input;
use Blockberg\Media\Http\Router;
use Blockberg\Media\Library\Action;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccessTest extends MediaTestCase
{
    public static function routes(): iterable
    {
        foreach (Router::routes() as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('routes')]
    public function testRefusesEveryRouteWhenNoAccessFunctionWasGiven(string $route): void
    {
        $this->seedStandard();
        $this->useLibrary(['access' => null]);
        $before = $this->snapshot();

        $response = $this->send(Requests::valid($route));

        $this->assertError($response, 403, 'access_denied');
        self::assertStringNotContainsString('csrfToken', (string) $response->getBody());
        self::assertSame($before, $this->snapshot(), 'A refused request changed the disk.');
    }

    public function testTellsTheDeveloperHowToGiveAccessWhenNobodyMayEnter(): void
    {
        $this->useLibrary(['access' => null]);

        $message = $this->decode($this->send(Requests::get('config')))['error'];

        self::assertStringContainsString('access', $message);
    }

    public static function notExactlyTrue(): iterable
    {
        yield 'one' => [1];
        yield 'text' => ['yes'];
        yield 'array' => [['allowed']];
        yield 'object' => [new \stdClass()];
        yield 'zero string is still not true' => ['0'];
        yield 'nothing returned' => [null];
        yield 'false' => [false];
    }

    #[DataProvider('notExactlyTrue')]
    public function testRefusesWhenTheCallbackReturnsAnythingButTrue(mixed $answer): void
    {
        $this->seedStandard();
        $this->useLibrary(['access' => static fn () => $answer]);
        $before = $this->snapshot();

        $list = $this->send(Requests::get('items', ['folder' => '']));
        $delete = $this->send(Requests::post('delete', ['paths' => ['cat.png']]));

        $this->assertError($list, 403, 'access_denied');
        $this->assertError($delete, 403, 'access_denied');
        self::assertStringNotContainsString('cat.png', (string) $list->getBody());
        self::assertSame($before, $this->snapshot());
    }

    public function testAllowsWhenTheCallbackReturnsTrue(): void
    {
        $this->seedStandard();
        $this->useLibrary(['access' => static fn (): bool => true]);

        self::assertSame(200, $this->send(Requests::get('items', ['folder' => '']))->getStatusCode());
    }

    public function testEveryActionDeclaresWhatItNeeds(): void
    {
        $folder = dirname(__DIR__, 2) . '/src/Action';
        $classes = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($folder) + 1, -4);
            $class = 'Blockberg\\Media\\Action\\' . str_replace('/', '\\', $relative);
            if (is_subclass_of($class, Action::class)) {
                $classes[] = $class;
            }
        }
        self::assertNotEmpty($classes, 'No action was found: the folder scan is broken.');

        $built = [];
        foreach (Router::routes() as $route) {
            $action = Router::action($route, new Input(Requests::valid($route)));
            $built[$action::class] = $action;
        }

        foreach ($classes as $class) {
            self::assertArrayHasKey($class, $built, $class . ' has no route in Requests::valid(): add one, so its needs() is checked.');
            $needs = $built[$class]->needs();
            self::assertNotEmpty($needs, $class . ' declares no permission.');
            foreach ($needs as $need) {
                self::assertCount(2, $need);
                self::assertInstanceOf(Permission::class, $need[0]);
                self::assertInstanceOf(StoragePath::class, $need[1]);
            }
        }
    }

    public function testRefusesAnActionThatDeclaresNothingAndDoesNotRunIt(): void
    {
        $action = new class () implements Action {
            public bool $ran = false;

            public function needs(): array
            {
                return [];
            }

            public function run(\Blockberg\Media\Library\Services $services): mixed
            {
                $this->ran = true;

                return null;
            }
        };
        $runner = new ActionRunner(new \Blockberg\Media\Access\CallbackAccess(static fn (): bool => true), fn (): Services => $this->services());

        try {
            $runner->run($action);
            self::fail('An action without needs() was run.');
        } catch (\LogicException) {
            self::assertFalse($action->ran);
        }
    }

    public static function transfers(): iterable
    {
        yield 'move' => ['move'];
        yield 'copy' => ['copy'];
    }

    #[DataProvider('transfers')]
    public function testRefusesWhenOnlyTheSourceIsAllowed(string $route): void
    {
        $this->put('src/cat.png', 'x');
        mkdir($this->root . '/dst');
        $this->useLibrary(['access' => $this->onlyFor(($route === 'move' ? Permission::Move : Permission::Copy), 'src')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post($route, ['paths' => ['src/cat.png'], 'target' => 'dst']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('transfers')]
    public function testRefusesWhenOnlyTheTargetIsAllowed(string $route): void
    {
        $this->put('src/cat.png', 'x');
        mkdir($this->root . '/dst');
        $this->useLibrary(['access' => $this->onlyFor(($route === 'move' ? Permission::Move : Permission::Copy), 'dst')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post($route, ['paths' => ['src/cat.png'], 'target' => 'dst']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('transfers')]
    public function testAllowsWhenSourceAndTargetAreBothAllowed(string $route): void
    {
        $this->put('src/cat.png', 'x');
        mkdir($this->root . '/dst');
        $this->useLibrary(['access' => $this->onlyFor(($route === 'move' ? Permission::Move : Permission::Copy), 'src', 'dst')]);

        $response = $this->send(Requests::post($route, ['paths' => ['src/cat.png'], 'target' => 'dst']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/dst/cat.png');
    }

    public function testLeavesItemsTheUserMayNotViewOutOfListsAndSearches(): void
    {
        $this->put('public/cat.png', 'x');
        $this->put('secret/cat.png', 'x');
        $this->put('secret/plans.pdf', '%PDF');
        $this->put('private-cat.png', 'x');
        $this->put('open-cat.png', 'x');
        $this->useLibrary(['access' => self::denying(Permission::View, 'secret', 'private-cat.png')]);

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));
        $folders = $this->decode($this->send(Requests::get('folders', ['folder' => ''])));
        $found = $this->decode($this->send(Requests::get('items', ['folder' => '', 'search' => 'cat'])));
        $foundPlans = $this->decode($this->send(Requests::get('items', ['folder' => '', 'search' => 'plans'])));

        self::assertSame(['public'], array_column($items['folders'], 'name'));
        self::assertSame(['open-cat.png'], array_column($items['files'], 'name'));
        self::assertSame(['public'], array_column($folders['folders'], 'name'));
        self::assertEqualsCanonicalizing(['public/cat.png', 'open-cat.png'], array_column($found['files'], 'id'));
        self::assertSame([], $foundPlans['files']);
        self::assertSame(2, $found['total']);
    }

    public function testRefusesToOpenAFolderOrFileTheUserMayNotView(): void
    {
        $this->put('secret/cat.png', 'x');
        $this->put('private-cat.png', \Blockberg\Media\Tests\Support\Images::png());
        $this->useLibrary(['access' => self::denying(Permission::View, 'secret', 'private-cat.png')]);

        $this->assertError($this->send(Requests::get('items', ['folder' => 'secret'])), 403, 'access_denied');
        $this->assertError($this->send(Requests::get('download', ['path' => 'secret/cat.png'])), 403, 'access_denied');
        $this->assertError($this->send(Requests::get('download', ['path' => 'private-cat.png'])), 403, 'access_denied');
        $this->assertError($this->send(Requests::get('thumbnail', ['path' => 'private-cat.png'])), 403, 'access_denied');
    }

    /** Allows everything except the permission, which is allowed only inside the given folders. */
    private function onlyFor(Permission $permission, string ...$folders): \Closure
    {
        return static function (Permission $asked, StoragePath $path) use ($permission, $folders): bool {
            if ($asked !== $permission) {
                return true;
            }
            foreach ($folders as $folder) {
                if ($path->isWithin(StoragePath::from($folder))) {
                    return true;
                }
            }

            return false;
        };
    }
}
