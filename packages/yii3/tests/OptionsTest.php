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

final class OptionsTest extends TestCase
{
    public function testSlugNamesReachesConfig(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['slugNames' => true]]);
        $app->signIn();

        $response = $app->upload('Ảnh Đẹp Đà Lạt.PNG', Pictures::png(), ['folder' => ''], $app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('anh-dep-da-lat.png', YiiApp::json($response)['name']);
        self::assertFileExists($app->media() . '/anh-dep-da-lat.png');
    }

    public function testSlugNamesAlsoApplyToANewFolder(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['slugNames' => true]]);
        $app->signIn();

        $app->postJson('folder/create', ['folder' => '', 'name' => 'Hình ảnh 2026'], $app->token());

        self::assertDirectoryExists($app->media() . '/hinh-anh-2026');
    }

    public function testExtensionsReachConfig(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['extensions' => ['png']]]);
        $app->signIn();
        $token = $app->token();

        $refused = $app->upload('photo.jpg', Pictures::jpeg(), ['folder' => ''], $token);
        $accepted = $app->upload('photo.png', Pictures::png(), ['folder' => ''], $token);

        self::assertSame(415, $refused->getStatusCode());
        self::assertSame('file_type', YiiApp::json($refused)['code']);
        self::assertFileDoesNotExist($app->media() . '/photo.jpg');
        self::assertSame(200, $accepted->getStatusCode());
        self::assertFileExists($app->media() . '/photo.png');
    }

    public function testMoreTypesReachConfig(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['moreTypes' => ['rtf', 'dwg' => ['mime' => 'image/vnd.dwg']]]]);
        $app->signIn();
        $token = $app->token();

        $letter = $app->upload('letter.rtf', '{\rtf1 Hello}', ['folder' => ''], $token);
        $drawing = $app->upload('house.dwg', 'AC1015' . str_repeat("\0", 120), ['folder' => ''], $token);
        $archive = $app->upload('all.rar', "Rar!\x1A\x07\x00", ['folder' => ''], $token);

        self::assertSame([200, 200, 415], [$letter->getStatusCode(), $drawing->getStatusCode(), $archive->getStatusCode()]);
        self::assertSame('image/vnd.dwg', YiiApp::json($drawing)['mime']);
        self::assertFileDoesNotExist($app->media() . '/all.rar');
    }

    public function testMaxBytesReachesConfig(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['maxBytes' => 100]]);
        $app->signIn();

        $response = $app->upload('photo.png', Pictures::png(64, 64), ['folder' => ''], $app->token());

        self::assertSame(413, $response->getStatusCode());
        self::assertSame('too_large', YiiApp::json($response)['code']);
        self::assertFileDoesNotExist($app->media() . '/photo.png');
    }

    public function testTheLookReachesThePage(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['styles' => ['/css/a.css?v=2', '/css/b.css'], 'title' => 'Our pictures', 'logo' => '/images/logo.svg', 'locale' => 'vi']]);
        $app->signIn();

        $response = $app->get('app', ['locale' => 'en']);

        self::assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringContainsString('<html lang="vi" data-locale="vi">', $html);
        self::assertStringContainsString('<title>Our pictures</title>', $html);
        self::assertStringContainsString('"><link rel="stylesheet" href="/css/a.css?v=2"><link rel="stylesheet" href="/css/b.css"><script', $html);
        self::assertStringContainsString('<div id="app" data-title="Our pictures" data-logo="/images/logo.svg" data-fixed-locale></div>', $html);
    }

    public function testAnEmptyTitleStaysAnEmptyTitle(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['title' => '']]);
        $app->signIn();

        self::assertStringContainsString('<div id="app" data-title=""></div>', (string) $app->get('app')->getBody());
    }

    public function testAnUnknownOptionFailsAndNamesTheOption(): void
    {
        $app = $this->app(['permission' => 'media', 'options' => ['slugNamse' => true]]);
        $app->signIn();

        try {
            $app->get('config');
            self::fail('An option that does not exist was ignored.');
        } catch (\Throwable $error) {
            $messages = [];
            for ($next = $error; $next !== null; $next = $next->getPrevious()) {
                $messages[] = $next->getMessage();
            }
            self::assertStringContainsString('slugNamse', implode("\n", $messages));
        }
    }

    public function testTheFolderAndTheAddressComeFromTheParams(): void
    {
        $app = $this->app(['permission' => 'media', 'folder' => '@public/files', 'url' => 'https://cdn.example.com/files']);
        $app->signIn();
        $app->putFile('cat.png', Pictures::png(), $app->root . '/public/files');

        $answer = YiiApp::json($app->get('items'));

        self::assertSame(['cat.png'], array_column($answer['files'], 'name'));
        self::assertSame('https://cdn.example.com/files/cat.png', $answer['files'][0]['url']);
    }
}
