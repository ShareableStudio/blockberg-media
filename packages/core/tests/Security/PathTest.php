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

use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class PathTest extends MediaTestCase
{
    public static function hostilePaths(): iterable
    {
        yield 'parent' => ['..'];
        yield 'parent in front' => ['../secret.txt'];
        yield 'parent in the middle' => ['a/../../secret.txt'];
        yield 'parent behind' => ['a/..'];
        yield 'current folder' => ['.'];
        yield 'current folder in the middle' => ['a/./b'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'empty part' => ['a//b'];
        yield 'trailing slash' => ['a/'];
        yield 'backslash' => ['a\\b'];
        yield 'backslash parent' => ['..\\secret.txt'];
        yield 'windows drive' => ['C:\\Windows\\win.ini'];
        yield 'colon' => ['a:b'];
        yield 'nul byte' => ["a\0b.png"];
        yield 'nul byte before extension' => ["shell.php\0.png"];
        yield 'control character' => ["a\x01b"];
        yield 'new line' => ["a\nb"];
        yield 'tab' => ["a\tb"];
        yield 'delete character' => ["a\x7Fb"];
        yield 'right to left override' => ["photo\u{202E}gnp.exe"];
        yield 'left to right mark' => ["a\u{200E}b"];
        yield 'zero width space' => ["a\u{200B}b"];
        yield 'byte order mark' => ["\u{FEFF}a"];
        yield 'hidden file' => ['.hidden'];
        yield 'hidden folder' => ['a/.hidden/b'];
        yield 'htaccess' => ['.htaccess'];
        yield 'the data folder' => ['.blockberg/details/.details.json'];
        yield 'trailing dot' => ['a.'];
        yield 'trailing dot in a folder' => ['a./b'];
        yield 'trailing space' => ['a '];
        yield 'leading space' => [' a'];
        yield 'space around a folder' => ['a /b'];
        yield 'windows device' => ['CON'];
        yield 'windows device with extension' => ['con.txt'];
        yield 'windows device in a folder' => ['a/NUL'];
        yield 'windows device with number' => ['com1.png'];
        yield 'windows device upper case with space' => ['LPT9 .txt'];
        yield 'wildcard' => ['a*b'];
        yield 'question mark' => ['a?b'];
        yield 'quote' => ['a"b'];
        yield 'angle brackets' => ['a<b>'];
        yield 'pipe' => ['a|b'];
        yield 'invalid utf-8' => ["a\xFFb"];
        yield 'latin-1 text' => ["caf\xE9.png"];
        yield 'overlong utf-8' => ["a\xC0\xAFb"];
        yield 'name too long' => [str_repeat('a', 201)];
        yield 'path too long' => [implode('/', array_fill(0, 120, 'abcdefghi'))];
    }

    #[DataProvider('hostilePaths')]
    public function testStoragePathRefusesHostilePaths(string $path): void
    {
        $this->expectException(InvalidPathException::class);

        StoragePath::from($path);
    }

    #[DataProvider('hostilePaths')]
    public function testTryFromGivesNullForHostilePaths(string $path): void
    {
        self::assertNull(StoragePath::tryFrom($path));
    }

    public static function hostileNames(): iterable
    {
        foreach (self::hostilePaths() as $label => [$path]) {
            if (!str_contains($path, '/')) {
                yield $label => [$path];
            }
        }
    }

    #[DataProvider('hostileNames')]
    public function testChildRefusesAHostileName(string $path): void
    {
        $this->expectException(InvalidPathException::class);

        StoragePath::root()->child($path);
    }

    public static function fineNames(): iterable
    {
        yield 'plain' => ['images/cat.jpg'];
        yield 'spaces' => ['my photos/a b.png'];
        yield 'vietnamese' => ['Tiếng Việt/ảnh đẹp.png'];
        yield 'several dots' => ['a.b.c.txt'];
        yield 'dash and underscore' => ['a-b_c.png'];
        yield 'a dot inside a name' => ['v1.2/notes.txt'];
        yield 'at the longest name' => [str_repeat('a', 200)];
    }

    #[DataProvider('fineNames')]
    public function testStoragePathKeepsOrdinaryNamesAsTheyAre(string $path): void
    {
        self::assertSame($path, StoragePath::from($path)->value);
    }

    #[DataProvider('hostilePaths')]
    public function testTheApiRefusesHostilePathsAndChangesNothing(string $path): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $responses = [
            $this->send(Requests::get('items', ['folder' => $path])),
            $this->send(Requests::get('folders', ['folder' => $path])),
            $this->send(Requests::get('download', ['path' => $path])),
            $this->send(Requests::get('thumbnail', ['path' => $path])),
            $this->send(Requests::post('delete', ['paths' => [$path]])),
            $this->send(Requests::post('move', ['paths' => [$path], 'target' => 'sub'])),
            $this->send(Requests::post('copy', ['paths' => ['cat.png'], 'target' => $path])),
            $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => $path])),
            $this->send(Requests::post('folder/create', ['folder' => $path, 'name' => 'x'])),
            $this->send(Requests::upload($path, 'a.png', Images::png())),
        ];

        foreach ($responses as $response) {
            $this->assertError($response, 422, 'invalid_path');
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testAFileNamedWithTraversalInTheUploadNameLandsInTheFolderOnly(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::upload('sub', '../../outside/evil.png', Images::png()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('sub/evil.png', $this->decode($response)['id']);
        self::assertFileExists($this->root . '/sub/evil.png');
        self::assertSame([], glob($this->outside . '/*'));
    }

    public function testAWindowsStylePathInTheUploadNameLandsInTheFolderOnly(): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::upload('', 'C:\\fakepath\\..\\..\\evil.png', Images::png()));

        self::assertSame('evil.png', $this->decode($response)['id']);
    }

    // ---- symbolic links

    private function linkOutside(): void
    {
        $this->put('secret.txt', 'TOP SECRET', $this->outside);
        $this->put('secret.png', Images::png(), $this->outside);
        $this->put('folder/inner.txt', 'INNER SECRET', $this->outside);
        symlink($this->outside . '/secret.txt', $this->root . '/link-file.txt');
        symlink($this->outside . '/secret.png', $this->root . '/link-picture.png');
        symlink($this->outside . '/folder', $this->root . '/link-folder');
        mkdir($this->root . '/real');
        $this->put('real/own.txt', 'mine');
    }

    public function testDoesNotListSymbolicLinks(): void
    {
        $this->linkOutside();
        $this->useLibrary();

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));
        $folders = $this->decode($this->send(Requests::get('folders', ['folder' => ''])));
        $search = $this->decode($this->send(Requests::get('items', ['folder' => '', 'search' => 'secret'])));
        $inside = $this->send(Requests::get('items', ['folder' => 'link-folder']));

        self::assertSame([], $items['files']);
        self::assertSame(['real'], array_column($items['folders'], 'name'));
        self::assertSame(['real'], array_column($folders['folders'], 'name'));
        self::assertSame([], $search['files']);
        $this->assertError($inside, 404, 'not_found');
    }

    public static function linkedPaths(): iterable
    {
        yield 'a link to a file' => ['link-file.txt'];
        yield 'a link to a picture' => ['link-picture.png'];
        yield 'a file in a linked folder' => ['link-folder/inner.txt'];
    }

    #[DataProvider('linkedPaths')]
    public function testCannotReadOrDownloadThroughASymbolicLink(string $path): void
    {
        $this->linkOutside();
        $this->useLibrary();

        $download = $this->send(Requests::get('download', ['path' => $path]));
        $thumbnail = $this->send(Requests::get('thumbnail', ['path' => $path, 'size' => '160']));
        $edit = $this->send(Requests::post('image/edit', ['path' => $path, 'rotate' => '90']));

        $this->assertError($download, 404, 'not_found');
        $this->assertError($thumbnail, 404, 'not_found');
        $this->assertError($edit, 404, 'not_found');
        self::assertStringNotContainsString('SECRET', (string) $download->getBody());
    }

    #[DataProvider('linkedPaths')]
    public function testCannotChangeAnythingThroughASymbolicLink(string $path): void
    {
        $this->linkOutside();
        $this->useLibrary();
        $before = $this->snapshot();

        $responses = [
            $this->send(Requests::post('delete', ['paths' => [$path]])),
            $this->send(Requests::post('rename', ['path' => $path, 'name' => 'other.txt'])),
            $this->send(Requests::post('move', ['paths' => [$path], 'target' => 'real'])),
            $this->send(Requests::post('copy', ['paths' => [$path], 'target' => 'real'])),
            $this->send(Requests::post('details', ['path' => $path, 'alt' => 'x', 'caption' => ''])),
        ];

        foreach ($responses as $response) {
            $this->assertError($response, 404, 'not_found');
        }
        self::assertSame($before, $this->snapshot(), 'A link was followed.');
        self::assertSame('TOP SECRET', file_get_contents($this->outside . '/secret.txt'));
    }

    public function testCannotWriteIntoALinkedFolder(): void
    {
        $this->linkOutside();
        $this->useLibrary();
        $before = $this->snapshot();

        $upload = $this->send(Requests::upload('link-folder', 'evil.png', Images::png()));
        $create = $this->send(Requests::post('folder/create', ['folder' => 'link-folder', 'name' => 'new']));
        $move = $this->send(Requests::post('move', ['paths' => ['real/own.txt'], 'target' => 'link-folder']));
        $copy = $this->send(Requests::post('copy', ['paths' => ['real/own.txt'], 'target' => 'link-folder']));

        foreach ([$upload, $create, $move, $copy] as $response) {
            $this->assertError($response, 404, 'not_found');
        }
        self::assertSame($before, $this->snapshot());
        self::assertSame(['inner.txt'], array_values(array_diff(scandir($this->outside . '/folder'), ['.', '..'])));
    }

    public function testCannotReplaceAFileThroughALinkWithTheSameName(): void
    {
        $this->linkOutside();
        $this->useLibrary();

        $response = $this->send(Requests::upload('', 'link-picture.png', Images::png(3, 3)));

        // Refused with a conflict, or stored under another name: either way the link's target stays as it was.
        self::assertContains($response->getStatusCode(), [200, 409], (string) $response->getBody());
        self::assertSame(Images::png(), file_get_contents($this->outside . '/secret.png'));
        self::assertTrue(is_link($this->root . '/link-picture.png'));
        self::assertCount(3, array_diff(scandir($this->outside), ['.', '..']));
    }

    public function testDeletingAFolderThatHoldsLinksLeavesTheirTargets(): void
    {
        $this->linkOutside();
        symlink($this->outside . '/secret.txt', $this->root . '/real/inner-link.txt');
        symlink($this->outside . '/folder', $this->root . '/real/inner-dir');
        $this->useLibrary();

        $response = $this->send(Requests::post('delete', ['paths' => ['real']]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertDirectoryDoesNotExist($this->root . '/real');
        self::assertSame('TOP SECRET', file_get_contents($this->outside . '/secret.txt'));
        self::assertSame('INNER SECRET', file_get_contents($this->outside . '/folder/inner.txt'));
    }

    public function testCopyingAFolderThatHoldsLinksDoesNotCopyWhatTheyPointTo(): void
    {
        $this->linkOutside();
        symlink($this->outside . '/secret.txt', $this->root . '/real/inner-link.txt');
        symlink($this->outside . '/folder', $this->root . '/real/inner-dir');
        $this->useLibrary();

        $response = $this->send(Requests::post('copy', ['paths' => ['real'], 'target' => '']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['own.txt'], array_values(array_diff(scandir($this->root . '/real-2'), ['.', '..'])));
    }

    public function testALinkAsTheMediaFolderItselfIsResolvedOnceAndItsContentsAreStillGuarded(): void
    {
        $this->put('secret.txt', 'TOP SECRET', $this->outside);
        symlink($this->outside . '/secret.txt', $this->outside . '/inside-link.txt');
        $this->useLibrary(['folder' => $this->outside]);

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));
        $download = $this->send(Requests::get('download', ['path' => 'inside-link.txt']));

        self::assertSame(['secret.txt'], array_column($items['files'], 'name'));
        $this->assertError($download, 404, 'not_found');
    }
}
