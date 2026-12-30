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

namespace Blockberg\Media\Tests\Http;

use Blockberg\Media\Access\CallbackAccess;
use Blockberg\Media\Access\Permission;
use Blockberg\Media\Action\Upload\UploadFromUrl;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;

final class SlugNamesTest extends MediaTestCase
{
    private const SCRIPT_PART = '/^(php\d*|phtml|phps|pht|phar|inc|cgi|pl|py|rb|sh|asp|aspx|jsp|shtml|html?|js|htaccess)$/i';

    /** No part of a name, between its dots, is the extension of something a server could run. */
    private function assertHarmless(string $name): void
    {
        foreach (array_slice(explode('.', $name), 1) as $part) {
            self::assertDoesNotMatchRegularExpression(self::SCRIPT_PART, $part, $name);
        }
    }

    // ---- off: names stay as they are sent

    public function testKeepsTheNamesAsSentWhenItIsOff(): void
    {
        mkdir($this->root . '/Old Folder');
        $this->put('Old Name.png', Images::png());
        $this->useLibrary();

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())));
        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Tài Liệu'])));
        $file = $this->decode($this->send(Requests::post('rename', ['path' => 'Old Name.png', 'name' => 'Mèo Con.PNG'])));
        $renamed = $this->decode($this->send(Requests::post('rename', ['path' => 'Old Folder', 'name' => 'Thư Mục'])));

        self::assertSame('Ảnh Đẹp.jpg', $upload['id']);
        self::assertSame('Tài Liệu', $folder['id']);
        self::assertSame('Mèo Con.PNG', $file['id']);
        self::assertSame('Thư Mục', $renamed['id']);
        self::assertFalse($this->decode($this->send(Requests::get('config')))['slugNames']);
    }

    // ---- on

    public function testWritesCleanNamesForUploadsFoldersAndRenames(): void
    {
        mkdir($this->root . '/Old Folder');
        $this->put('cat.png', Images::png());
        $this->useLibrary(['slugNames' => true]);

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())));
        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Tài Liệu 2026'])));
        $file = $this->decode($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'Mèo Con.PNG'])));
        $renamed = $this->decode($this->send(Requests::post('rename', ['path' => 'Old Folder', 'name' => 'Thư Mục'])));

        self::assertSame('anh-dep.jpg', $upload['id']);
        self::assertSame('/uploads/anh-dep.jpg', $upload['url']);
        self::assertSame(['tai-lieu-2026', 'tai-lieu-2026'], [$folder['id'], $folder['name']]);
        self::assertSame('meo-con.png', $file['id']);
        self::assertSame('thu-muc', $renamed['id']);
        self::assertFileExists($this->root . '/anh-dep.jpg');
        self::assertDirectoryExists($this->root . '/tai-lieu-2026');
        self::assertDirectoryExists($this->root . '/thu-muc');
        self::assertTrue($this->decode($this->send(Requests::get('config')))['slugNames']);
    }

    public function testSlugsAFolderCreatedInsideAFolder(): void
    {
        mkdir($this->root . '/docs');
        $this->useLibrary(['slugNames' => true]);

        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => 'docs', 'name' => 'Báo Cáo Năm'])));

        self::assertSame('docs/bao-cao-nam', $folder['id']);
    }

    public function testTwoUploadsThatEndInTheSameSlugGetNumbers(): void
    {
        $this->useLibrary(['slugNames' => true]);

        $first = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.jpg', Images::jpeg())));
        $second = $this->decode($this->send(Requests::upload('', 'Anh dep.JPG', Images::jpeg())));
        $third = $this->decode($this->send(Requests::upload('', 'ANH_DEP.jpg', Images::jpeg())));

        self::assertSame(['anh-dep.jpg', 'anh-dep-2.jpg', 'anh-dep-3.jpg'], [$first['id'], $second['id'], $third['id']]);
    }

    public function testARenameToAnExistingSlugIsAConflict(): void
    {
        $this->put('anh-dep.png', Images::png());
        $this->put('other.png', Images::png());
        $this->useLibrary(['slugNames' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => 'other.png', 'name' => 'Ảnh Đẹp.png']));

        $this->assertError($response, 409, 'conflict');
        self::assertSame($before, $this->snapshot());
    }

    public function testLeavesTheNamesOfExistingFilesAlone(): void
    {
        $this->put('Ảnh Đẹp.png', Images::png());
        mkdir($this->root . '/Tài Liệu');
        $this->useLibrary(['slugNames' => true]);

        $answer = $this->decode($this->send(Requests::get('items', ['folder' => ''])));

        self::assertSame(['Ảnh Đẹp.png'], array_column($answer['files'], 'name'));
        self::assertSame(['Tài Liệu'], array_column($answer['folders'], 'name'));
    }

    public function testAFolderNameWithNothingLeftIsAnInputError(): void
    {
        $this->seedStandard();
        $this->useLibrary(['slugNames' => true]);
        $before = $this->snapshot();

        foreach (['!!!', '...', '   ', '---', '@#$'] as $name) {
            $this->assertError($this->send(Requests::post('folder/create', ['folder' => '', 'name' => $name])), 422, 'invalid_path');
            $this->assertError($this->send(Requests::post('rename', ['path' => 'sub', 'name' => $name])), 422, 'invalid_path');
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testAFileWithNothingLeftOfItsNameKeepsItsExtension(): void
    {
        $this->useLibrary(['slugNames' => true]);

        $upload = $this->decode($this->send(Requests::upload('', '!!!.jpg', Images::jpeg())));

        self::assertSame('file.jpg', $upload['id']);
    }

    // ---- harmless

    public function testAScriptNameInsideAPictureNameIsNotKeptAsAnExtension(): void
    {
        $this->useLibrary(['slugNames' => true]);

        $response = $this->send(Requests::upload('', 'a.php.jpg', Images::jpeg()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $name = $this->decode($response)['id'];
        self::assertSame('a-php.jpg', $name);
        $this->assertHarmless($name);
        self::assertFileExists($this->root . '/' . $name);
    }

    public function testStillRefusesAScriptExtensionAtTheEndOfAnUpload(): void
    {
        $this->useLibrary(['slugNames' => true]);
        $before = $this->snapshot();

        foreach (['shell.php', 'shell.phtml', '.htaccess', 'x.jpg.php'] as $name) {
            $this->assertError($this->send(Requests::upload('', $name, '<?php system($_GET["c"]);')), 415, 'file_type');
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testARenameToAScriptNameStaysHarmless(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary(['slugNames' => true]);

        foreach (['x.php', 'x.phtml', 'x.php.png', 'a.PHP5', 'x.htaccess'] as $name) {
            $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => $name]));
            if ($response->getStatusCode() === 200) {
                $stored = $this->decode($response)['id'];
                $this->assertHarmless($stored);
                self::assertFileExists($this->root . '/' . $stored);
                $this->send(Requests::post('rename', ['path' => $stored, 'name' => 'cat.png']));
            } else {
                $this->assertError($response, 415, 'file_type');
            }
        }

        foreach (scandir($this->root) as $found) {
            if ($found[0] !== '.') {
                $this->assertHarmless($found);
            }
        }
    }

    public function testAFolderNamedLikeAScriptIsSlugged(): void
    {
        $this->useLibrary(['slugNames' => true]);

        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'x.php'])));

        self::assertSame('x-php', $folder['id']);
        $this->assertHarmless($folder['id']);
    }

    public function testRenamingAFolderToAScriptNameStaysHarmless(): void
    {
        mkdir($this->root . '/sub');
        $this->useLibrary(['slugNames' => true]);

        $response = $this->send(Requests::post('rename', ['path' => 'sub', 'name' => 'tools.php']));

        if ($response->getStatusCode() === 200) {
            $this->assertHarmless($this->decode($response)['id']);
        } else {
            $this->assertError($response, 415, 'file_type');
        }
        foreach (scandir($this->root) as $found) {
            if ($found[0] !== '.') {
                $this->assertHarmless($found);
            }
        }
    }

    public function testSlugsDoNotLetANameLeaveTheFolder(): void
    {
        mkdir($this->root . '/sub');
        $this->useLibrary(['slugNames' => true]);

        $upload = $this->decode($this->send(Requests::upload('sub', '../../outside/Ảnh.png', Images::png())));

        self::assertSame('sub/anh.png', $upload['id']);
        self::assertSame([], glob($this->outside . '/*'));
    }

    // ---- permission is asked for the path that is really written

    public function testAsksTheFolderPermissionForTheSluggedPath(): void
    {
        $asked = [];
        $this->useLibrary(['slugNames' => true, 'access' => static function (Permission $permission, StoragePath $path) use (&$asked): bool {
            $asked[] = [$permission, $path->value];

            return true;
        }]);

        $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Tài Liệu']));

        self::assertContains([Permission::CreateFolder, 'tai-lieu'], $asked);
        self::assertNotContains([Permission::CreateFolder, 'Tài Liệu'], $asked);
    }

    public function testAsksTheRenamePermissionForTheSluggedPath(): void
    {
        $this->put('cat.png', Images::png());
        $asked = [];
        $this->useLibrary(['slugNames' => true, 'access' => static function (Permission $permission, StoragePath $path) use (&$asked): bool {
            $asked[] = [$permission, $path->value];

            return true;
        }]);

        $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'Mèo Con.PNG']));

        self::assertContains([Permission::Rename, 'cat.png'], $asked);
        self::assertContains([Permission::Rename, 'meo-con.png'], $asked);
        self::assertNotContains([Permission::Rename, 'Mèo Con.PNG'], $asked);
    }

    public function testRefusesAFolderWhoseSlugIsAPathTheUserMayNotCreate(): void
    {
        $this->useLibrary(['slugNames' => true, 'access' => self::denying(Permission::CreateFolder, 'private')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Private']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    public function testRefusesARenameWhoseSlugIsAPathTheUserMayNotUse(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary(['slugNames' => true, 'access' => self::denying(Permission::Rename, 'locked.png')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'LOCKED.png']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    public function testWithoutSlugsTheSameNameIsAnotherPath(): void
    {
        $this->useLibrary(['access' => self::denying(Permission::CreateFolder, 'private')]);

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Private']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertDirectoryExists($this->root . '/Private');
    }

    // ---- upload from an address, with the network replaced

    public function testSlugsAFileThatCameFromAnAddress(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png()]]);
        $services = $this->services(['allowUrl' => true, 'slugNames' => true], $fetcher, new UrlGuard(static fn (): array => ['93.184.216.34']));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        $file = $runner->run(new UploadFromUrl(StoragePath::root(), 'http://example.com/%E1%BA%A2nh%20%C4%90%E1%BA%B9p.PNG'));

        self::assertSame('anh-dep.png', $file->path->value);
        self::assertFileExists($this->root . '/anh-dep.png');
    }

    public function testASluggedNameFromAnAddressIsStillNumberedWhenTaken(): void
    {
        $this->put('anh-dep.png', Images::png());
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png(), 'name' => 'Ảnh Đẹp.png']]);
        $services = $this->services(['allowUrl' => true, 'slugNames' => true], $fetcher, new UrlGuard(static fn (): array => ['93.184.216.34']));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        $file = $runner->run(new UploadFromUrl(StoragePath::root(), 'http://example.com/download'));

        self::assertSame('anh-dep-2.png', $file->path->value);
    }
}
