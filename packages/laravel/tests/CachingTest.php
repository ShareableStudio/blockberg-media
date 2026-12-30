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

use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\TestCase;
use Illuminate\Support\Facades\Artisan;

final class CachingTest extends TestCase
{
    // Testbench's fresh application ignores a cached config but the provider then skips merging its own, so only
    // one cache is made in a test.
    private string $skeletonSettings = '';

    protected function setUp(): void
    {
        parent::setUp();
        // route:cache and config:cache build a second, fresh application from Testbench's skeleton. It only knows
        // the package when its settings file says so, as the application of a user finds it through discovery.
        $this->skeletonSettings = $this->app->basePath('bootstrap/cache/testbench.yaml');
        file_put_contents($this->skeletonSettings, "providers:\n  - Blockberg\\Media\\Laravel\\MediaServiceProvider\n");
    }

    protected function tearDown(): void
    {
        Artisan::call('config:clear');
        Artisan::call('route:clear');
        @unlink($this->skeletonSettings);
        parent::tearDown();
    }

    public function testConfigCacheStoresTheConfigOfThePackage(): void
    {
        self::assertSame(0, Artisan::call('config:cache'), Artisan::output());

        $cached = require $this->app->getCachedConfigPath();
        self::assertSame('blockberg-media', $cached['blockberg-media']['path']);
        self::assertSame(['web', 'auth'], $cached['blockberg-media']['middleware']);
        self::assertSame('blockberg-media', $cached['blockberg-media']['gate']);
        self::assertSame('/storage/media', $cached['blockberg-media']['url']);
        self::assertSame([], $cached['blockberg-media']['options']);
    }

    public function testRouteCacheStoresTheRouteAndTheLibraryAnswersFromIt(): void
    {
        self::assertSame(0, Artisan::call('route:cache'), Artisan::output());
        self::assertStringContainsString('blockberg-media', (string) file_get_contents($this->app->getCachedRoutesPath()));

        $this->refreshApplication();
        self::assertTrue($this->app->routesAreCached());
        // The route provider of a real application does this when the routes are cached; Testbench has none.
        require $this->app->getCachedRoutesPath();
        $this->allowEverything();
        $this->putFile('cat.png', Pictures::png());
        $response = $this->signIn()->read('items');

        $response->assertOk();
        self::assertSame(['cat.png'], array_column($response->json('files'), 'name'));
        self::assertSame('blockberg-media', $this->app['router']->getRoutes()->getByName('blockberg-media')->getName());
    }
}
