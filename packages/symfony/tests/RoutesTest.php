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

namespace Blockberg\Media\Symfony\Tests;

use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class RoutesTest extends TestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = $this->client();
        $this->login($this->client);
    }

    public function testConfigGivesTheSettingsAndTheToken(): void
    {
        $this->read($this->client, 'config');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertNotSame('', $this->json($this->client)['csrfToken']);
    }

    public function testItemsListsTheFilesOfAFolder(): void
    {
        $this->putFile('images/cat.jpg', Pictures::jpeg(8, 6));
        $this->putFile('images/logo.png', Pictures::png());
        $this->putFile('readme.txt', 'hello');

        $this->read($this->client, 'items', ['folder' => 'images']);

        self::assertResponseIsSuccessful();
        $answer = $this->json($this->client);
        $names = array_column($answer['files'], 'name');
        sort($names);
        self::assertSame(['cat.jpg', 'logo.png'], $names);
        self::assertSame('images', $answer['folder']);
        $cat = array_values(array_filter($answer['files'], static fn (array $item): bool => $item['name'] === 'cat.jpg'))[0];
        self::assertSame('images/cat.jpg', $cat['id']);
        self::assertSame('/files/images/cat.jpg', $cat['url']);
        self::assertSame(8, $cat['width']);
    }

    public function testItemsWithAnEmptyFolderListsTheMainFolder(): void
    {
        $this->putFile('top.txt', 'x');
        $this->putFile('sub/inner.txt', 'y');

        $this->read($this->client, 'items', ['folder' => '']);

        self::assertResponseIsSuccessful();
        $answer = $this->json($this->client);
        self::assertSame('', $answer['folder']);
        self::assertSame(['top.txt'], array_column($answer['files'], 'name'));
        self::assertSame(['sub'], array_column($answer['folders'], 'name'));
    }

    public function testCreatesAFolderFromAJsonBody(): void
    {
        $this->sendJson($this->client, 'folder/create', ['folder' => '', 'name' => 'Holidays'], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertDirectoryExists($this->media() . '/Holidays');
    }

    public function testCreatesAFolderInsideAnother(): void
    {
        $this->putFile('trips/a.txt', 'x');

        $this->sendJson($this->client, 'folder/create', ['folder' => 'trips', 'name' => 'Paris'], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertDirectoryExists($this->media() . '/trips/Paris');
    }

    public function testUploadsAFileToTheMainFolderWhenTheFolderIsEmpty(): void
    {
        $this->sendUpload($this->client, 'photo.png', Pictures::png(), ['folder' => ''], $this->token($this->client));

        self::assertResponseIsSuccessful();
        $answer = $this->json($this->client);
        self::assertSame('photo.png', $answer['name']);
        self::assertSame('image/png', $answer['mime']);
        self::assertFileExists($this->media() . '/photo.png');
    }

    public function testUploadsAFileToAFolder(): void
    {
        $this->putFile('images/x.txt', 'x');

        $this->sendUpload($this->client, 'photo.png', Pictures::png(), ['folder' => 'images'], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertSame('images/photo.png', $this->json($this->client)['id']);
        self::assertFileExists($this->media() . '/images/photo.png');
    }

    public function testKeepsAVietnameseFileName(): void
    {
        $this->sendUpload($this->client, 'Ảnh Đẹp Đà Lạt.png', Pictures::png(), ['folder' => ''], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertSame('Ảnh Đẹp Đà Lạt.png', $this->json($this->client)['name']);
        self::assertFileExists($this->media() . '/Ảnh Đẹp Đà Lạt.png');
    }

    public function testGivesAnUploadWithTheSameNameAFreeName(): void
    {
        $this->putFile('photo.png', Pictures::png());
        $before = md5_file($this->media() . '/photo.png');

        $this->sendUpload($this->client, 'photo.png', Pictures::png(16, 16), ['folder' => ''], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertSame('photo-2.png', $this->json($this->client)['name']);
        self::assertSame($before, md5_file($this->media() . '/photo.png'));
    }

    public function testShowsAThumbnail(): void
    {
        $this->putFile('cat.jpg', Pictures::jpeg(64, 48));

        $this->read($this->client, 'thumbnail', ['path' => 'cat.jpg', 'size' => '160']);

        self::assertResponseIsSuccessful();
        // WebP where the image library can write it, JPEG otherwise.
        self::assertContains($this->client->getResponse()->headers->get('Content-Type'), ['image/webp', 'image/jpeg']);
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertNotFalse(imagecreatefromstring($this->body($this->client)));
    }

    public function testDownloadsTheSameBytesWithTheHeadersOfTheLibrary(): void
    {
        $bytes = Pictures::png(32, 32);
        $this->putFile('Ảnh Đẹp.png', $bytes);

        $this->read($this->client, 'download', ['path' => 'Ảnh Đẹp.png']);

        self::assertResponseIsSuccessful();
        self::assertSame($bytes, $this->body($this->client));
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('Content-Length', (string) strlen($bytes));
        self::assertResponseHeaderSame('Content-Disposition', "attachment; filename*=UTF-8''" . rawurlencode('Ảnh Đẹp.png'));
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; sandbox");
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testRenamesAFile(): void
    {
        $bytes = Pictures::png();
        $this->putFile('old.png', $bytes);

        $this->sendJson($this->client, 'rename', ['path' => 'old.png', 'name' => 'new.png'], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertSame('new.png', $this->json($this->client)['name']);
        self::assertFileDoesNotExist($this->media() . '/old.png');
        self::assertSame($bytes, file_get_contents($this->media() . '/new.png'));
    }

    public function testDeletesAFile(): void
    {
        $this->putFile('gone.png', Pictures::png());
        $this->putFile('stays.png', Pictures::png());

        $this->sendJson($this->client, 'delete', ['paths' => ['gone.png']], $this->token($this->client));

        self::assertResponseIsSuccessful();
        self::assertSame(['deleted' => ['gone.png']], $this->json($this->client));
        self::assertFileDoesNotExist($this->media() . '/gone.png');
        self::assertFileExists($this->media() . '/stays.png');
    }

    public function testShowsTheAppPageWithItsSecurityHeaders(): void
    {
        $this->client->request('GET', self::PATH, ['r' => 'app']);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=utf-8');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
        self::assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; img-src 'self' blob: data:; media-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
        self::assertStringContainsString('<div id="app"></div>', (string) $this->client->getResponse()->getContent());
    }

    public function testServesThePickerScript(): void
    {
        $this->client->request('GET', self::PATH, ['r' => 'picker.js']);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/javascript; charset=utf-8');
        self::assertSame(file_get_contents(__DIR__ . '/../../core/dist/picker.js'), $this->body($this->client));
    }
}
