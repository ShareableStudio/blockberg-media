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

final class OptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->allowEverything();
        $this->signIn();
    }

    public function testSlugNamesReachesConfig(): void
    {
        $this->app['config']->set('blockberg-media.options', ['slugNames' => true]);

        $response = $this->sendUpload('Ảnh Đẹp Đà Lạt.PNG', Pictures::png(), ['folder' => ''], $this->token());

        $response->assertOk();
        self::assertSame('anh-dep-da-lat.png', $response->json('name'));
        self::assertFileExists($this->media . '/anh-dep-da-lat.png');
    }

    public function testSlugNamesAlsoApplyToANewFolder(): void
    {
        $this->app['config']->set('blockberg-media.options', ['slugNames' => true]);

        $this->sendJson('folder/create', ['folder' => '', 'name' => 'Hình ảnh 2026'], $this->token())->assertOk();

        self::assertDirectoryExists($this->media . '/hinh-anh-2026');
    }

    public function testExtensionsReachConfig(): void
    {
        $this->app['config']->set('blockberg-media.options', ['extensions' => ['png']]);
        $token = $this->token();
        $before = $this->tree();

        $refused = $this->sendUpload('photo.jpg', Pictures::jpeg(), ['folder' => ''], $token);
        $accepted = $this->sendUpload('photo.png', Pictures::png(), ['folder' => ''], $token);

        $refused->assertStatus(415);
        $refused->assertJson(['code' => 'file_type']);
        self::assertFileDoesNotExist($this->media . '/photo.jpg');
        $accepted->assertOk();
        self::assertNotSame($before, $this->tree());
    }

    public function testMoreTypesReachConfig(): void
    {
        $this->app['config']->set('blockberg-media.options', ['moreTypes' => ['rtf', 'dwg' => ['mime' => 'image/vnd.dwg']]]);
        $token = $this->token();

        $letter = $this->sendUpload('letter.rtf', '{\rtf1 Hello}', ['folder' => ''], $token);
        $drawing = $this->sendUpload('house.dwg', 'AC1015' . str_repeat("\0", 120), ['folder' => ''], $token);
        $archive = $this->sendUpload('all.rar', "Rar!\x1A\x07\x00", ['folder' => ''], $token);

        $letter->assertOk();
        $drawing->assertOk();
        self::assertSame('image/vnd.dwg', $drawing->json('mime'));
        $archive->assertStatus(415);
        self::assertFileDoesNotExist($this->media . '/all.rar');
    }

    public function testMaxBytesReachesConfig(): void
    {
        $this->app['config']->set('blockberg-media.options', ['maxBytes' => 100]);

        $response = $this->sendUpload('photo.png', Pictures::png(64, 64), ['folder' => ''], $this->token());

        $response->assertStatus(413);
        $response->assertJson(['code' => 'too_large']);
        self::assertFileDoesNotExist($this->media . '/photo.png');
    }

    public function testTheLookReachesThePage(): void
    {
        $this->app['config']->set('blockberg-media.options', ['styles' => ['/css/a.css?v=2', '/css/b.css'], 'title' => 'Our pictures', 'logo' => '/images/logo.svg', 'locale' => 'vi']);

        $response = $this->read('app', ['locale' => 'en']);

        $response->assertOk();
        $html = (string) $response->getContent();
        self::assertStringContainsString('<html lang="vi" data-locale="vi">', $html);
        self::assertStringContainsString('<title>Our pictures</title>', $html);
        self::assertStringContainsString('"><link rel="stylesheet" href="/css/a.css?v=2"><link rel="stylesheet" href="/css/b.css"><script', $html);
        self::assertStringContainsString('<div id="app" data-title="Our pictures" data-logo="/images/logo.svg" data-fixed-locale></div>', $html);
    }

    public function testAnEmptyTitleStaysAnEmptyTitle(): void
    {
        $this->app['config']->set('blockberg-media.options', ['title' => '']);

        self::assertStringContainsString('<div id="app" data-title=""></div>', (string) $this->read('app')->getContent());
    }

    public function testAnUnknownOptionFailsAndNamesTheOption(): void
    {
        $this->app['config']->set('blockberg-media.options', ['slugNamse' => true]);
        $this->withoutExceptionHandling();

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('slugNamse');

        $this->read('config');
    }

    public function testAnUnknownOptionIsNotSilentlyIgnoredWithTheNormalErrorHandling(): void
    {
        $this->app['config']->set('blockberg-media.options', ['slugNamse' => true]);

        $this->read('config')->assertStatus(500);
    }
}
