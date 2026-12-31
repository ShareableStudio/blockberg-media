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
use Nyholm\Psr7\ServerRequest;
use Yiisoft\Router\UrlGeneratorInterface;

final class RoutesTest extends TestCase
{
    private YiiApp $app;

    protected function setUp(): void
    {
        $this->app = $this->app();
        $this->app->signIn();
    }

    public function testConfigGivesTheSettingsAndTheToken(): void
    {
        $response = $this->app->get('config');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertNotSame('', YiiApp::json($response)['csrfToken']);
    }

    public function testItemsListsTheFilesOfAFolderWithTheAddressOfTheAliases(): void
    {
        $this->app->putFile('images/cat.jpg', Pictures::jpeg(8, 6));
        $this->app->putFile('images/logo.png', Pictures::png());
        $this->app->putFile('readme.txt', 'hello');

        $response = $this->app->get('items', ['folder' => 'images']);

        self::assertSame(200, $response->getStatusCode());
        $answer = YiiApp::json($response);
        $names = array_column($answer['files'], 'name');
        sort($names);
        self::assertSame(['cat.jpg', 'logo.png'], $names);
        self::assertSame('images', $answer['folder']);
        $cat = array_values(array_filter($answer['files'], static fn (array $item): bool => $item['name'] === 'cat.jpg'))[0];
        self::assertSame('images/cat.jpg', $cat['id']);
        self::assertSame('/base/uploads/images/cat.jpg', $cat['url']);
        self::assertSame(8, $cat['width']);
    }

    public function testItemsWithAnEmptyFolderListsTheMainFolder(): void
    {
        $this->app->putFile('top.txt', 'x');
        $this->app->putFile('sub/inner.txt', 'y');

        $answer = YiiApp::json($this->app->get('items', ['folder' => '']));

        self::assertSame('', $answer['folder']);
        self::assertSame(['top.txt'], array_column($answer['files'], 'name'));
        self::assertSame(['sub'], array_column($answer['folders'], 'name'));
    }

    public function testCreatesAFolderFromAJsonBody(): void
    {
        $response = $this->app->postJson('folder/create', ['folder' => '', 'name' => 'Holidays'], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertDirectoryExists($this->app->media() . '/Holidays');
    }

    public function testCreatesAFolderInsideAnother(): void
    {
        $this->app->putFile('trips/a.txt', 'x');

        $response = $this->app->postJson('folder/create', ['folder' => 'trips', 'name' => 'Paris'], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertDirectoryExists($this->app->media() . '/trips/Paris');
    }

    public function testUploadsAFileToTheMainFolderWhenTheFolderIsEmpty(): void
    {
        $response = $this->app->upload('photo.png', Pictures::png(), ['folder' => ''], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        $answer = YiiApp::json($response);
        self::assertSame('photo.png', $answer['name']);
        self::assertSame('image/png', $answer['mime']);
        self::assertFileExists($this->app->media() . '/photo.png');
    }

    public function testUploadsAFileToAFolder(): void
    {
        $this->app->putFile('images/x.txt', 'x');

        $response = $this->app->upload('photo.png', Pictures::png(), ['folder' => 'images'], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('images/photo.png', YiiApp::json($response)['id']);
        self::assertFileExists($this->app->media() . '/images/photo.png');
    }

    public function testKeepsAVietnameseFileName(): void
    {
        $response = $this->app->upload('Ảnh Đẹp Đà Lạt.png', Pictures::png(), ['folder' => ''], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Ảnh Đẹp Đà Lạt.png', YiiApp::json($response)['name']);
        self::assertFileExists($this->app->media() . '/Ảnh Đẹp Đà Lạt.png');
    }

    public function testGivesAnUploadWithTheSameNameAFreeName(): void
    {
        $this->app->putFile('photo.png', Pictures::png());
        $before = md5_file($this->app->media() . '/photo.png');

        $response = $this->app->upload('photo.png', Pictures::png(16, 16), ['folder' => ''], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('photo-2.png', YiiApp::json($response)['name']);
        self::assertSame($before, md5_file($this->app->media() . '/photo.png'));
    }

    public function testShowsAThumbnail(): void
    {
        $this->app->putFile('cat.jpg', Pictures::jpeg(64, 48));

        $response = $this->app->get('thumbnail', ['path' => 'cat.jpg', 'size' => '160']);

        self::assertSame(200, $response->getStatusCode());
        // WebP where the image library can write it, JPEG otherwise.
        self::assertContains($response->getHeaderLine('Content-Type'), ['image/webp', 'image/jpeg']);
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertNotFalse(imagecreatefromstring((string) $response->getBody()));
    }

    public function testDownloadsTheSameBytesWithTheHeadersOfTheLibrary(): void
    {
        $bytes = Pictures::png(32, 32);
        $this->app->putFile('Ảnh Đẹp.png', $bytes);

        $response = $this->app->get('download', ['path' => 'Ảnh Đẹp.png']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($bytes, (string) $response->getBody());
        self::assertSame('image/png', $response->getHeaderLine('Content-Type'));
        self::assertSame((string) strlen($bytes), $response->getHeaderLine('Content-Length'));
        self::assertSame("attachment; filename*=UTF-8''" . rawurlencode('Ảnh Đẹp.png'), $response->getHeaderLine('Content-Disposition'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; frame-ancestors 'none'; sandbox", $response->getHeaderLine('Content-Security-Policy'));
        self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public function testRenamesAFile(): void
    {
        $bytes = Pictures::png();
        $this->app->putFile('old.png', $bytes);

        $response = $this->app->postJson('rename', ['path' => 'old.png', 'name' => 'new.png'], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('new.png', YiiApp::json($response)['name']);
        self::assertFileDoesNotExist($this->app->media() . '/old.png');
        self::assertSame($bytes, file_get_contents($this->app->media() . '/new.png'));
    }

    public function testDeletesAFile(): void
    {
        $this->app->putFile('gone.png', Pictures::png());
        $this->app->putFile('stays.png', Pictures::png());

        $response = $this->app->postJson('delete', ['paths' => ['gone.png']], $this->app->token());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['deleted' => ['gone.png']], YiiApp::json($response));
        self::assertFileDoesNotExist($this->app->media() . '/gone.png');
        self::assertFileExists($this->app->media() . '/stays.png');
    }

    public function testShowsTheAppPageWithItsSecurityHeaders(): void
    {
        $response = $this->app->get('app');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('same-origin', $response->getHeaderLine('Referrer-Policy'));
        self::assertSame("default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; img-src 'self' blob: data:; media-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'", $response->getHeaderLine('Content-Security-Policy'));
        self::assertStringContainsString('<div id="app"></div>', (string) $response->getBody());
    }

    public function testTheAssetAddressesWorkWhenTheRouteIsMoved(): void
    {
        $app = $this->app(['permission' => 'media', 'path' => '/admin/files']);
        $app->signIn();

        $page = $app->get('app', [], '/admin/files');

        self::assertSame(200, $page->getStatusCode());
        self::assertSame(2, preg_match_all('/(?:href|src)="(\?r=asset&amp;[^"]+)"/', (string) $page->getBody(), $found));
        foreach ($found[1] as $address) {
            parse_str(html_entity_decode(substr($address, 1)), $query);
            self::assertSame(200, $app->get('asset', $query, '/admin/files')->getStatusCode());
        }
        self::assertSame(404, $app->get('config')->getStatusCode(), 'the old address still answers');
    }

    public function testTheRouteIsNamedAfterThePackageAndAnswersGetAndPostOnly(): void
    {
        self::assertSame(YiiApp::PATH, $this->app->container->get(UrlGeneratorInterface::class)->generate('blockberg/media'));

        $response = $this->app->handle(new ServerRequest('PUT', YiiApp::PATH));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, POST', $response->getHeaderLine('Allow'));
    }

    public function testServesThePickerScript(): void
    {
        $response = $this->app->get('picker.js');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/javascript; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(file_get_contents(__DIR__ . '/../../core/dist/picker.js'), (string) $response->getBody());
    }
}
