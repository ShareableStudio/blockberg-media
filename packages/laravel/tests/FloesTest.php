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

use Blockberg\Media\Floe\ResizeImages;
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

    public function testResizeImagesGetsItsSizeFromABindingOfTheApplication(): void
    {
        $this->app->bind(ResizeImages::class, static fn (): ResizeImages => new ResizeImages(40, 30));
        $this->app['config']->set('blockberg-media.options', ['floes' => [ResizeImages::class]]);

        $upload = $this->sendUpload('cat.png', Pictures::png(800, 400), ['folder' => ''], $this->token());

        $upload->assertOk();
        self::assertSame([40, 20], [$upload->json('width'), $upload->json('height')]);
        self::assertSame([40, 20], array_slice((array) getimagesize($this->media . '/cat.png'), 0, 2));
    }

    public function testMoreTypesAndResizeImagesWorkFromTheCachedConfiguration(): void
    {
        $this->app->bind(ResizeImages::class, static fn (): ResizeImages => new ResizeImages(40, 30));
        $this->useCachedSettings([
            'moreTypes' => ['rtf', 'plan' => ['mime' => 'application/octet-stream', 'starts' => ["PLN\0"]]],
            'floes' => [ResizeImages::class],
        ]);
        $token = $this->token();

        $picture = $this->sendUpload('cat.png', Pictures::png(800, 400), ['folder' => ''], $token);
        $letter = $this->sendUpload('letter.rtf', '{\rtf1 Hello}', ['folder' => ''], $token);
        $plan = $this->sendUpload('house.plan', "PLN\0\x8f\x13\xa7\xc2\x04\x5e\x99\x01", ['folder' => ''], $token);
        $refused = $this->sendUpload('other.plan', "PLN1\x8f\x13\xa7\xc2\x04\x5e\x99\x01", ['folder' => ''], $token);

        $picture->assertOk();
        self::assertSame([40, 20], [$picture->json('width'), $picture->json('height')]);
        $letter->assertOk();
        self::assertSame('application/rtf', $letter->json('mime'));
        $plan->assertOk();
        self::assertSame('house.plan', $plan->json('name'));
        $refused->assertStatus(415);
        self::assertFileDoesNotExist($this->media . '/other.plan');
    }

    public function testFloesStayInTheCachedConfigurationAsClassNamesAndStillWork(): void
    {
        $cached = $this->useCachedSettings(['floes' => [PrefixNames::class]]);

        self::assertSame([PrefixNames::class], $cached['options']['floes']);
        $upload = $this->sendUpload('cat.png', Pictures::png(), ['folder' => ''], $this->token());

        $upload->assertOk();
        self::assertSame('team-cat.png', $upload->json('name'));
    }

    /**
     * Writes a configuration file of the application, as a user does, caches it, and starts from the cache.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed> the settings of the package in the cache
     */
    private function useCachedSettings(array $options): array
    {
        $this->appSettings = $this->app->configPath('blockberg-media.php');
        file_put_contents($this->appSettings, '<?php return ' . var_export(['options' => $options], true) . ';');
        $this->skeletonSettings = $this->app->basePath('bootstrap/cache/testbench.yaml');
        file_put_contents($this->skeletonSettings, "providers:\n  - Blockberg\\Media\\Laravel\\MediaServiceProvider\n");

        self::assertSame(0, Artisan::call('config:cache'), Artisan::output());

        $cached = (require $this->app->getCachedConfigPath())['blockberg-media'];
        // What an application that starts from the cache has in its configuration.
        $this->app['config']->set('blockberg-media', $cached);
        $this->app['config']->set('blockberg-media.folder', $this->media);

        return $cached;
    }
}
