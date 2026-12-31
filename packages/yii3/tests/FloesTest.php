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

use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Floe\SlugNames;
use Blockberg\Media\Yii3\Tests\Support\Pictures;
use Blockberg\Media\Yii3\Tests\Support\Prefix;
use Blockberg\Media\Yii3\Tests\Support\PrefixNames;
use Blockberg\Media\Yii3\Tests\Support\TestCase;
use Blockberg\Media\Yii3\Tests\Support\YiiApp;

final class FloesTest extends TestCase
{
    /** @param list<mixed> $floes */
    private function appWith(array $floes, string $prefix = 'team-'): YiiApp
    {
        $app = $this->app(
            ['permission' => 'media', 'options' => ['floes' => $floes]],
            [Prefix::class => static fn (): Prefix => new Prefix($prefix)],
        );
        $app->signIn();

        return $app;
    }

    public function testAClassNameIsMadeByTheContainerWithItsDependency(): void
    {
        $app = $this->appWith([PrefixNames::class]);

        $upload = $app->upload('cat.png', Pictures::png(), ['folder' => ''], $app->token());
        $folder = $app->postJson('folder/create', ['folder' => '', 'name' => 'docs'], $app->token());

        self::assertSame(200, $upload->getStatusCode());
        self::assertSame('team-cat.png', YiiApp::json($upload)['name']);
        self::assertFileExists($app->media() . '/team-cat.png');
        self::assertSame(200, $folder->getStatusCode());
        self::assertDirectoryExists($app->media() . '/team-docs');
    }

    public function testTheDependencyIsTheOneTheContainerHas(): void
    {
        $app = $this->appWith([PrefixNames::class], 'other-');

        $upload = $app->upload('cat.png', Pictures::png(), ['folder' => ''], $app->token());

        self::assertSame('other-cat.png', YiiApp::json($upload)['name']);
    }

    public function testSeveralClassNamesRunInTheOrderOfTheList(): void
    {
        $app = $this->appWith([PrefixNames::class, SlugNames::class], 'Team ');

        $upload = $app->upload('Ảnh Đẹp.PNG', Pictures::png(), ['folder' => ''], $app->token());

        self::assertSame('team-anh-dep.png', YiiApp::json($upload)['name']);
    }

    public function testTheOrderOfTheListDecidesWhichRunsFirst(): void
    {
        $app = $this->appWith([SlugNames::class, PrefixNames::class], 'Team ');

        $upload = $app->upload('Ảnh Đẹp.PNG', Pictures::png(), ['folder' => ''], $app->token());

        self::assertSame('Team anh-dep.png', YiiApp::json($upload)['name']);
    }

    public function testNoFloesGiveNoChange(): void
    {
        $app = $this->app(['permission' => 'media']);
        $app->signIn();

        $upload = $app->upload('Ảnh Đẹp.PNG', Pictures::png(), ['folder' => ''], $app->token());

        self::assertSame('Ảnh Đẹp.png', YiiApp::json($upload)['name']);
    }

    public function testAClassNameThatIsNoFloeFails(): void
    {
        $app = $this->appWith([Prefix::class]);

        $this->expectException(\Throwable::class);
        $this->expectExceptionMessage('floe');

        $app->get('config');
    }

    public function testResizeImagesGetsItsSizeFromTheDefinitionsOfTheApplication(): void
    {
        $app = $this->app(
            ['permission' => 'media', 'options' => ['floes' => [ResizeImages::class]]],
            [ResizeImages::class => ['__construct()' => [40, 30]]],
        );
        $app->signIn();

        $upload = $app->upload('cat.png', Pictures::png(800, 400), ['folder' => ''], $app->token());

        self::assertSame(200, $upload->getStatusCode(), (string) $upload->getBody());
        self::assertSame([40, 20], [YiiApp::json($upload)['width'], YiiApp::json($upload)['height']]);
        self::assertSame([40, 20], array_slice((array) getimagesize($app->media() . '/cat.png'), 0, 2));
    }
}
