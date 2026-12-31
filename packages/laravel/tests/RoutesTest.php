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
use Orchestra\Testbench\Attributes\DefineEnvironment;

final class RoutesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->allowEverything();
        $this->signIn();
    }

    public function testConfigGivesTheSettingsAndTheToken(): void
    {
        $response = $this->read('config');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertNotSame('', $response->json('csrfToken'));
        self::assertSame($this->app['session.store']->token(), $response->json('csrfToken'));
    }

    public function testItemsListsTheFilesOfAFolder(): void
    {
        $this->putFile('images/cat.jpg', Pictures::jpeg(8, 6));
        $this->putFile('images/logo.png', Pictures::png());
        $this->putFile('readme.txt', 'hello');

        $response = $this->read('items', ['folder' => 'images']);

        $response->assertOk();
        $names = array_column($response->json('files'), 'name');
        sort($names);
        self::assertSame(['cat.jpg', 'logo.png'], $names);
        self::assertSame('images', $response->json('folder'));
        $cat = array_values(array_filter($response->json('files'), static fn (array $item): bool => $item['name'] === 'cat.jpg'))[0];
        self::assertSame('images/cat.jpg', $cat['id']);
        self::assertSame('/files/images/cat.jpg', $cat['url']);
        self::assertSame(8, $cat['width']);
    }

    public function testItemsTreatsAnEmptyFolderAsTheMainFolder(): void
    {
        $this->putFile('top.txt', 'x');
        $this->putFile('sub/inner.txt', 'y');

        // ConvertEmptyStringsToNull turns "folder=" into null before the library sees it.
        $response = $this->read('items', ['folder' => '']);

        $response->assertOk();
        self::assertSame('', $response->json('folder'));
        self::assertSame(['top.txt'], array_column($response->json('files'), 'name'));
        self::assertSame(['sub'], array_column($response->json('folders'), 'name'));
    }

    public function testCreatesAFolderFromAJsonBody(): void
    {
        $response = $this->sendJson('folder/create', ['folder' => '', 'name' => 'Holidays'], $this->token());

        $response->assertOk();
        self::assertDirectoryExists($this->media . '/Holidays');
    }

    public function testCreatesAFolderInsideAnother(): void
    {
        $this->putFile('trips/a.txt', 'x');

        $this->sendJson('folder/create', ['folder' => 'trips', 'name' => 'Paris'], $this->token())->assertOk();

        self::assertDirectoryExists($this->media . '/trips/Paris');
    }

    public function testUploadsAFileToTheMainFolderWhenTheFolderIsEmpty(): void
    {
        $response = $this->sendUpload('photo.png', Pictures::png(), ['folder' => ''], $this->token());

        $response->assertOk();
        self::assertSame('photo.png', $response->json('name'));
        self::assertFileExists($this->media . '/photo.png');
        self::assertSame('image/png', $response->json('mime'));
    }

    public function testUploadsAFileToAFolder(): void
    {
        $this->putFile('images/x.txt', 'x');

        $response = $this->sendUpload('photo.png', Pictures::png(), ['folder' => 'images'], $this->token());

        $response->assertOk();
        self::assertSame('images/photo.png', $response->json('id'));
        self::assertFileExists($this->media . '/images/photo.png');
    }

    public function testKeepsAVietnameseFileName(): void
    {
        $response = $this->sendUpload('Ảnh Đẹp Đà Lạt.png', Pictures::png(), ['folder' => ''], $this->token());

        $response->assertOk();
        self::assertSame('Ảnh Đẹp Đà Lạt.png', $response->json('name'));
        self::assertFileExists($this->media . '/Ảnh Đẹp Đà Lạt.png');
    }

    public function testGivesAnUploadWithTheSameNameAFreeName(): void
    {
        $this->putFile('photo.png', Pictures::png());
        $before = md5_file($this->media . '/photo.png');

        $response = $this->sendUpload('photo.png', Pictures::png(16, 16), ['folder' => ''], $this->token());

        $response->assertOk();
        self::assertSame('photo-2.png', $response->json('name'));
        self::assertSame($before, md5_file($this->media . '/photo.png'));
    }

    public function testShowsAThumbnail(): void
    {
        $this->putFile('cat.jpg', Pictures::jpeg(64, 48));

        $response = $this->read('thumbnail', ['path' => 'cat.jpg', 'size' => 160]);

        $response->assertOk();
        // WebP where the image library can write it, JPEG otherwise.
        self::assertContains($response->headers->get('Content-Type'), ['image/webp', 'image/jpeg']);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertNotFalse(imagecreatefromstring($this->bodyOf($response)));
    }

    public function testDownloadsTheSameBytesWithTheHeadersOfTheLibrary(): void
    {
        $bytes = Pictures::png(32, 32);
        $this->putFile('Ảnh Đẹp.png', $bytes);

        $response = $this->read('download', ['path' => 'Ảnh Đẹp.png']);

        $response->assertOk();
        self::assertSame($bytes, $this->bodyOf($response));
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('Content-Length', (string) strlen($bytes));
        $response->assertHeader('Content-Disposition', "attachment; filename*=UTF-8''" . rawurlencode('Ảnh Đẹp.png'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; sandbox");
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testRenamesAFile(): void
    {
        $bytes = Pictures::png();
        $this->putFile('old.png', $bytes);

        $response = $this->sendJson('rename', ['path' => 'old.png', 'name' => 'new.png'], $this->token());

        $response->assertOk();
        self::assertSame('new.png', $response->json('name'));
        self::assertFileDoesNotExist($this->media . '/old.png');
        self::assertSame($bytes, file_get_contents($this->media . '/new.png'));
    }

    public function testDeletesAFile(): void
    {
        $this->putFile('gone.png', Pictures::png());
        $this->putFile('stays.png', Pictures::png());

        $response = $this->sendJson('delete', ['paths' => ['gone.png']], $this->token());

        $response->assertOk();
        $response->assertJson(['deleted' => ['gone.png']]);
        self::assertFileDoesNotExist($this->media . '/gone.png');
        self::assertFileExists($this->media . '/stays.png');
    }

    public function testShowsTheAppPageWithItsSecurityHeaders(): void
    {
        $response = $this->call('GET', self::PATH, ['r' => 'app']);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');
        $response->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; img-src 'self' blob: data:; media-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
        self::assertStringContainsString('<div id="app"></div>', (string) $response->getContent());
    }

    public function testTheAssetAddressesOfTheAppPageStayBelowTheRoute(): void
    {
        $page = (string) $this->call('GET', self::PATH, ['r' => 'app', 'locale' => 'vi'])->getContent();

        self::assertSame(1, preg_match('/src="(\?r=asset&amp;[^"]+)"/', $page, $script));
        // A relative address keeps the path of the page, wherever Laravel put the route.
        parse_str(html_entity_decode(substr($script[1], 1)), $query);
        $asset = $this->call('GET', self::PATH, $query);

        $asset->assertOk();
        $asset->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
        self::assertSame(file_get_contents(__DIR__ . '/../../core/dist/app.js'), $this->bodyOf($asset));
    }

    protected function movedRoute($app): void
    {
        $app['config']->set('blockberg-media.path', 'admin/files');
    }

    #[DefineEnvironment('movedRoute')]
    public function testTheAssetAddressesWorkWhenTheRouteIsMoved(): void
    {
        $page = $this->call('GET', '/admin/files', ['r' => 'app']);

        $page->assertOk();
        self::assertSame(2, preg_match_all('/(?:href|src)="(\?r=asset&amp;[^"]+)"/', (string) $page->getContent(), $found));
        foreach ($found[1] as $address) {
            parse_str(html_entity_decode(substr($address, 1)), $query);
            $this->call('GET', '/admin/files', $query)->assertOk();
        }
    }

    public function testServesThePickerScript(): void
    {
        $response = $this->call('GET', self::PATH, ['r' => 'picker.js']);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
        self::assertSame(file_get_contents(__DIR__ . '/../../core/dist/picker.js'), $this->bodyOf($response));
    }
}
