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

use Blockberg\Media\Floe\SlugNames;
use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\Prefix;
use Blockberg\Media\Laravel\Tests\Support\PrefixNames;
use Blockberg\Media\Laravel\Tests\Support\TestCase;
use Illuminate\Support\Facades\Artisan;

final class FloesTest extends TestCase
{
    private string $appSettings = '';

    private string $skeletonSettings = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowEverything();
        $this->signIn();
        $this->app->instance(Prefix::class, new Prefix('team-'));
    }

    protected function tearDown(): void
    {
        foreach ([$this->appSettings, $this->skeletonSettings] as $file) {
            if ($file !== '') {
                @unlink($file);
            }
        }
        Artisan::call('config:clear');
        parent::tearDown();
    }

    public function testAClassNameIsMadeByTheContainerWithItsDependency(): void
    {
        $this->app['config']->set('blockberg-media.options', ['floes' => [PrefixNames::class]]);

        $upload = $this->sendUpload('cat.png', Pictures::png(), ['folder' => ''], $this->token());
        $folder = $this->sendJson('folder/create', ['folder' => '', 'name' => 'docs'], $this->token());

        $upload->assertOk();
        self::assertSame('team-cat.png', $upload->json('name'));
        self::assertFileExists($this->media . '/team-cat.png');
        $folder->assertOk();
        self::assertDirectoryExists($this->media . '/team-docs');
    }

    public function testTheContainerGivesTheDependencyItHasWhenTheOptionIsRead(): void
    {
        $this->app->instance(Prefix::class, new Prefix('other-'));
        $this->app['config']->set('blockberg-media.options', ['floes' => [PrefixNames::class]]);

        $upload = $this->sendUpload('cat.png', Pictures::png(), ['folder' => ''], $this->token());

        self::assertSame('other-cat.png', $upload->json('name'));
    }

    public function testAnObjectIsUsedAsItIs(): void
    {
        $this->app['config']->set('blockberg-media.options', ['floes' => [new PrefixNames(new Prefix('mine-'))]]);

        $upload = $this->sendUpload('cat.png', Pictures::png(), ['folder' => ''], $this->token());

        self::assertSame('mine-cat.png', $upload->json('name'));
    }

    public function testClassNamesAndObjectsMixInTheOrderOfTheList(): void
    {
        $this->app['config']->set('blockberg-media.options', ['floes' => [PrefixNames::class, new SlugNames()]]);

        $upload = $this->sendUpload('Ảnh Đẹp.PNG', Pictures::png(), ['folder' => ''], $this->token());

        self::assertSame('team-anh-dep.png', $upload->json('name'));
    }

    public function testNoFloesGiveNoChange(): void
    {
        $upload = $this->sendUpload('Ảnh Đẹp.PNG', Pictures::png(), ['folder' => ''], $this->token());

        self::assertSame('Ảnh Đẹp.png', $upload->json('name'));
    }

    public function testAClassNameThatIsNoFloeFails(): void
    {
        $this->app['config']->set('blockberg-media.options', ['floes' => [Prefix::class]]);

        $this->read('config')->assertStatus(500);
    }

    public function testFloesStayInTheCachedConfigurationAsClassNamesAndStillWork(): void
    {
        // A configuration file of the application, as a user writes it. The class name is what lets it be cached.
        $this->appSettings = $this->app->configPath('blockberg-media.php');
        file_put_contents($this->appSettings, "<?php\nreturn ['options' => ['floes' => [\\" . PrefixNames::class . "::class]]];\n");
        $this->skeletonSettings = $this->app->basePath('bootstrap/cache/testbench.yaml');
        file_put_contents($this->skeletonSettings, "providers:\n  - Blockberg\\Media\\Laravel\\MediaServiceProvider\n");

        self::assertSame(0, Artisan::call('config:cache'), Artisan::output());

        $cached = require $this->app->getCachedConfigPath();
        self::assertSame([PrefixNames::class], $cached['blockberg-media']['options']['floes']);
        // What an application that starts from the cache has in its configuration.
        $this->app['config']->set('blockberg-media', $cached['blockberg-media']);
        $this->app['config']->set('blockberg-media.folder', $this->media);
        $upload = $this->sendUpload('cat.png', Pictures::png(), ['folder' => ''], $this->token());

        $upload->assertOk();
        self::assertSame('team-cat.png', $upload->json('name'));
    }
}
