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

namespace Blockberg\Media\Tests\Security;

use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class ServerFilesTest extends MediaTestCase
{
    public function testWritesAnHtaccessThatTurnsScriptsOffInTheMediaFolder(): void
    {
        $this->useLibrary();
        $this->send(Requests::get('items', ['folder' => '']));

        $rules = (string) file_get_contents($this->root . '/.htaccess');

        self::assertStringContainsString('php_flag engine off', $rules);
        self::assertStringContainsString('SetHandler default-handler', $rules);
        self::assertStringContainsString('nosniff', $rules);
        self::assertStringContainsString('Content-Security-Policy', $rules);
    }

    public function testKeepsAnExistingHtaccess(): void
    {
        $this->put('.htaccess', "# mine\n");

        new LocalStorage($this->root);
        $this->useLibrary();
        $this->send(Requests::get('items', ['folder' => '']));

        self::assertSame("# mine\n", file_get_contents($this->root . '/.htaccess'));
    }

    public function testClosesTheDataFolderTheFirstTimeItIsUsed(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();

        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => '']));

        $rules = (string) file_get_contents($this->root . '/.blockberg/.htaccess');
        self::assertStringContainsString('Require all denied', $rules);
        self::assertStringNotContainsString('Allow from', $rules);
    }

    public function testKeepsAnExistingHtaccessInTheDataFolder(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('.blockberg/.htaccess', "# own rules\n");
        $this->useLibrary();

        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => '']));

        self::assertSame("# own rules\n", file_get_contents($this->root . '/.blockberg/.htaccess'));
    }

    public function testClosesADataFolderThatIsSetElsewhere(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary(['dataFolder' => $this->base . '/private']);

        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => '']));

        self::assertFileExists($this->base . '/private/.htaccess');
        self::assertDirectoryDoesNotExist($this->root . '/.blockberg');
    }

    public static function pathsInTheDataFolder(): iterable
    {
        yield 'the folder' => ['.blockberg'];
        yield 'its rules' => ['.blockberg/.htaccess'];
        yield 'the texts of a folder' => ['.blockberg/details/.details.json'];
        yield 'a thumbnail' => ['.blockberg/thumbnails/cat.png/.160-1-1'];
        yield 'the lock' => ['.blockberg/.lock'];
        yield 'the rules of the media folder' => ['.htaccess'];
    }

    #[DataProvider('pathsInTheDataFolder')]
    public function testTheApiCannotReachTheDataFolderOrTheRules(string $path): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'Secret alt', 'caption' => '']));
        $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));
        $before = $this->snapshot();

        $responses = [
            $this->send(Requests::get('items', ['folder' => $path])),
            $this->send(Requests::get('folders', ['folder' => $path])),
            $this->send(Requests::get('download', ['path' => $path])),
            $this->send(Requests::post('delete', ['paths' => [$path]])),
            $this->send(Requests::post('rename', ['path' => $path, 'name' => 'visible.txt'])),
            $this->send(Requests::post('move', ['paths' => [$path], 'target' => ''])),
            $this->send(Requests::post('copy', ['paths' => [$path], 'target' => ''])),
            $this->send(Requests::upload($path, 'a.png', Images::png())),
        ];

        foreach ($responses as $response) {
            $this->assertError($response, 422, 'invalid_path');
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testNothingPrivateAppearsInTheListings(): void
    {
        $this->put('cat.png', Images::png());
        mkdir($this->root . '/sub');
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'Secret alt', 'caption' => '']));
        $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));
        $folders = $this->decode($this->send(Requests::get('folders', ['folder' => ''])));
        $search = $this->decode($this->send(Requests::get('items', ['folder' => '', 'search' => 'details'])));

        self::assertSame(['sub'], array_column($items['folders'], 'name'));
        self::assertSame(['sub'], array_column($folders['folders'], 'name'));
        self::assertSame(['cat.png'], array_column($items['files'], 'name'));
        self::assertSame([], $search['files']);
        self::assertSame([], $search['folders']);
    }

    public function testASearchDoesNotWalkIntoTheDataFolder(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));
        $this->put('.blockberg/thumbnails/stray.png', Images::png());

        $search = $this->decode($this->send(Requests::get('items', ['folder' => '', 'search' => 'png'])));

        self::assertSame(['cat.png'], array_column($search['files'], 'name'));
    }
}
