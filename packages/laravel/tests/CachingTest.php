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
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\Artisan;

final class CachingTest extends TestCase
{
    // Testbench's fresh application ignores a cached config but the provider then skips merging its own, so only
    // one cache is made in a test.
    private string $skeletonSettings = '';

    /** The config file of the application, as `vendor:publish` puts it there. */
    private string $published = '';

    protected function setUp(): void
    {
        parent::setUp();
        // route:cache and config:cache build a second, fresh application from Testbench's skeleton. It only knows
        // the package when its settings file says so, as the application of a user finds it through discovery.
        $this->skeletonSettings = $this->app->basePath('bootstrap/cache/testbench.yaml');
        file_put_contents($this->skeletonSettings, "providers:\n  - Blockberg\\Media\\Laravel\\MediaServiceProvider\n");
        $this->published = $this->app->basePath('config/blockberg-media.php');
    }

    protected function tearDown(): void
    {
        Artisan::call('config:clear');
        Artisan::call('route:clear');
        @unlink($this->skeletonSettings);
        @unlink($this->published);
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

    public function testTheLookReachesThePageFromTheCachedConfig(): void
    {
        $options = ['styles' => ['/css/theme.css'], 'title' => 'Our pictures', 'logo' => '/logo.svg', 'locale' => 'vi'];
        $settings = ['options' => $options] + require dirname(__DIR__) . '/config/blockberg-media.php';
        file_put_contents($this->published, '<?php return ' . var_export($settings, true) . ';');

        self::assertSame(0, Artisan::call('config:cache'), Artisan::output());

        $cached = require $this->app->getCachedConfigPath();
        self::assertSame($options, $cached['blockberg-media']['options']);
        // A real application starts with these values; Testbench does not read the cache.
        $this->app['config']->set('blockberg-media', ['folder' => $this->media] + $cached['blockberg-media']);
        // Not with the facade: it belongs to the second application now.
        $this->app->make(Gate::class)->define('blockberg-media', static fn (): bool => true);
        $response = $this->signIn()->read('app');
        $response->assertOk();
        $html = (string) $response->getContent();
        self::assertStringContainsString('<html lang="vi" data-locale="vi">', $html);
        self::assertStringContainsString('<link rel="stylesheet" href="/css/theme.css">', $html);
        self::assertStringContainsString('<div id="app" data-title="Our pictures" data-logo="/logo.svg" data-fixed-locale></div>', $html);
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
