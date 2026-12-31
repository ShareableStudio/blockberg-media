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
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

final class OptionsTest extends TestCase
{
    public function testSlugNamesReachesConfig(): void
    {
        $client = $this->client(['options' => ['slugNames' => true]]);
        $this->login($client);

        $this->sendUpload($client, 'Ảnh Đẹp Đà Lạt.PNG', Pictures::png(), ['folder' => ''], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertSame('anh-dep-da-lat.png', $this->json($client)['name']);
        self::assertFileExists($this->media() . '/anh-dep-da-lat.png');
    }

    public function testSlugNamesAlsoApplyToANewFolder(): void
    {
        $client = $this->client(['options' => ['slugNames' => true]]);
        $this->login($client);

        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'Hình ảnh 2026'], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertDirectoryExists($this->media() . '/hinh-anh-2026');
    }

    public function testExtensionsReachConfig(): void
    {
        $client = $this->client(['options' => ['extensions' => ['png']]]);
        $this->login($client);
        $token = $this->token($client);

        $this->sendUpload($client, 'photo.jpg', Pictures::jpeg(), ['folder' => ''], $token);
        self::assertResponseStatusCodeSame(415);
        self::assertSame('file_type', $this->json($client)['code']);
        self::assertFileDoesNotExist($this->media() . '/photo.jpg');

        $this->sendUpload($client, 'photo.png', Pictures::png(), ['folder' => ''], $token);
        self::assertResponseIsSuccessful();
        self::assertFileExists($this->media() . '/photo.png');
    }

    /** As docs/configuration.md writes it for YAML, where the names need numbers. */
    public function testMoreTypesReachConfig(): void
    {
        $client = $this->client(['options' => ['moreTypes' => [0 => 'rtf', 1 => 'zip', 'dwg' => ['mime' => 'image/vnd.dwg']]]]);
        $this->login($client);
        $token = $this->token($client);

        $this->sendUpload($client, 'letter.rtf', '{\rtf1 Hello}', ['folder' => ''], $token);
        self::assertResponseIsSuccessful();
        $this->sendUpload($client, 'house.dwg', 'AC1015' . str_repeat("\0", 120), ['folder' => ''], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('image/vnd.dwg', $this->json($client)['mime']);
        $this->sendUpload($client, 'all.rar', "Rar!\x1A\x07\x00", ['folder' => ''], $token);
        self::assertResponseStatusCodeSame(415);
        self::assertFileDoesNotExist($this->media() . '/all.rar');
    }

    public function testMaxBytesReachesConfig(): void
    {
        $client = $this->client(['options' => ['maxBytes' => 100]]);
        $this->login($client);

        $this->sendUpload($client, 'photo.png', Pictures::png(64, 64), ['folder' => ''], $this->token($client));

        self::assertResponseStatusCodeSame(413);
        self::assertSame('too_large', $this->json($client)['code']);
        self::assertFileDoesNotExist($this->media() . '/photo.png');
    }

    public function testTheLookReachesThePage(): void
    {
        $client = $this->client(['options' => ['styles' => ['/css/a.css?v=2', '/css/b.css'], 'title' => 'Our pictures', 'logo' => '/images/logo.svg', 'locale' => 'vi']]);
        $this->login($client);

        $this->read($client, 'app', ['locale' => 'en']);

        self::assertResponseIsSuccessful();
        $html = $this->body($client);
        self::assertStringContainsString('<html lang="vi" data-locale="vi">', $html);
        self::assertStringContainsString('<title>Our pictures</title>', $html);
        self::assertStringContainsString('"><link rel="stylesheet" href="/css/a.css?v=2"><link rel="stylesheet" href="/css/b.css"><script', $html);
        self::assertStringContainsString('<div id="app" data-title="Our pictures" data-logo="/images/logo.svg" data-fixed-locale></div>', $html);
    }

    public function testAnEmptyTitleStaysAnEmptyTitle(): void
    {
        $client = $this->client(['options' => ['title' => '']]);
        $this->login($client);

        $this->read($client, 'app');

        self::assertStringContainsString('<div id="app" data-title=""></div>', $this->body($client));
    }

    public function testAnUnknownOptionFailsAndNamesTheOption(): void
    {
        $client = $this->client(['options' => ['slugNamse' => true]]);
        $this->login($client);
        $client->catchExceptions(false);

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('slugNamse');

        $this->read($client, 'config');
    }

    public function testAnUnknownOptionIsNotSilentlyIgnoredWithTheNormalErrorHandling(): void
    {
        $client = $this->client(['options' => ['slugNamse' => true]]);
        $this->login($client);

        $this->read($client, 'config');

        self::assertResponseStatusCodeSame(500);
    }

    public function testAnEmptyAddressIsRefusedWhenTheKernelBoots(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->client(['url' => '']);
    }
}
