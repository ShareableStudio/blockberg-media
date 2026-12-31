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
use Blockberg\Media\Config;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Floe\Floe;
use Blockberg\Media\Floe\SlugNames;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\DatedNames;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\NamesWith;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class FloesTest extends MediaTestCase
{
    /** Three ways to the same names: the option, the floe, and both. */
    public static function wayToSlugNames(): iterable
    {
        yield 'the option slugNames' => [['slugNames' => true]];
        yield 'the floe SlugNames' => [['floes' => [new SlugNames()]]];
        yield 'both' => [['slugNames' => true, 'floes' => [new SlugNames()]]];
    }

    // ---- SlugNames is slugNames

    #[DataProvider('wayToSlugNames')]
    public function testWritesCleanNamesForUploadsFoldersAndRenames(array $options): void
    {
        mkdir($this->root . '/Old Folder');
        $this->put('cat.png', Images::png());
        $this->useLibrary($options);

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
    }

    #[DataProvider('wayToSlugNames')]
    public function testTheConfigAnswerSaysThatNamesAreSlugged(array $options): void
    {
        $this->useLibrary($options);

        self::assertTrue($this->decode($this->send(Requests::get('config')))['slugNames']);
    }

    public function testTheConfigAnswerSaysNoWithoutThem(): void
    {
        $this->useLibrary(['floes' => [new NamesWith(static fn (string $name): string => $name)]]);

        self::assertFalse($this->decode($this->send(Requests::get('config')))['slugNames']);
    }

    #[DataProvider('wayToSlugNames')]
    public function testWritesACleanNameForAFileFromAnAddress(array $options): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png()]]);
        $services = $this->services(['allowUrl' => true] + $options, $fetcher, new UrlGuard(static fn (): array => ['93.184.216.34']));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        $file = $runner->run(new UploadFromUrl(StoragePath::root(), 'http://example.com/%E1%BA%A2nh%20%C4%90%E1%BA%B9p.PNG'));

        self::assertSame('anh-dep.png', $file->path->value);
        self::assertFileExists($this->root . '/anh-dep.png');
    }

    public function testThereIsOnlyOneSlugNamesWhenTheOptionAndTheFloeAreBoth(): void
    {
        $mine = new SlugNames();

        $config = $this->config(['slugNames' => true, 'floes' => [$mine]]);

        self::assertSame([$mine], $config->floes);
    }

    public function testTheOptionAloneMakesOneSlugNames(): void
    {
        $config = $this->config(['slugNames' => true]);

        self::assertCount(1, $config->floes);
        self::assertInstanceOf(SlugNames::class, $config->floes[0]);
        self::assertTrue($config->slugNames);
    }

    public function testWithoutBothThereAreNoFloesAndNoSlugs(): void
    {
        $config = $this->config();

        self::assertSame([], $config->floes);
        self::assertFalse($config->slugNames);
    }

    public function testNamesStayAsSentWithoutFloes(): void
    {
        $this->useLibrary();

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())));

        self::assertSame('Ảnh Đẹp.jpg', $upload['id']);
    }

    // ---- order

    public function testSlugNamesFromTheOptionRunsAfterTheOtherFloes(): void
    {
        $this->useLibrary([
            'slugNames' => true,
            'floes' => [new NamesWith(static fn (string $name): string => 'Báo Cáo ' . $name, static fn (string $name): string => 'Báo Cáo ' . $name)],
        ]);

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh.png', Images::png())));
        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Mới'])));

        self::assertSame('bao-cao-anh.png', $upload['id']);
        self::assertSame('bao-cao-moi', $folder['id']);
    }

    public function testSlugNamesInTheListRunsWhereItStands(): void
    {
        $this->useLibrary(['floes' => [new SlugNames(), new NamesWith(static fn (string $name): string => 'Báo Cáo ' . $name)]]);

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh.png', Images::png())));

        self::assertSame('Báo Cáo anh.png', $upload['id']);
    }

    public function testSeveralFloesRunInOrderAndEachGetsTheResultBeforeIt(): void
    {
        $first = new NamesWith(static fn (string $name): string => str_replace('.png', '-a.png', $name), static fn (string $name): string => $name . '-a');
        $second = new NamesWith(static fn (string $name): string => str_replace('.png', '-b.png', $name), static fn (string $name): string => $name . '-b');
        $this->put('old.png', Images::png());
        $this->useLibrary(['floes' => [$first, $second]]);

        $upload = $this->decode($this->send(Requests::upload('', 'x.png', Images::png())));
        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'f'])));
        $renamed = $this->decode($this->send(Requests::post('rename', ['path' => 'old.png', 'name' => 'new.png'])));

        self::assertSame('x-a-b.png', $upload['id']);
        self::assertSame('f-a-b', $folder['id']);
        self::assertSame('new-a-b.png', $renamed['id']);
        self::assertSame(['file:x.png', 'folder:f', 'file:new.png'], $first->asked);
        self::assertSame(['file:x-a.png', 'folder:f-a', 'file:new-a.png'], $second->asked);
    }

    public function testAFloeThatIsOnlyAFloeChangesNothing(): void
    {
        $nothing = new class () implements Floe {
        };
        $this->put('old.png', Images::png());
        $this->useLibrary(['floes' => [$nothing]]);

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())));
        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'Tài Liệu'])));
        $renamed = $this->decode($this->send(Requests::post('rename', ['path' => 'old.png', 'name' => 'Mèo.PNG'])));

        self::assertSame(['Ảnh Đẹp.jpg', 'Tài Liệu', 'Mèo.PNG'], [$upload['id'], $folder['id'], $renamed['id']]);
    }

    public function testAFloeThatIsOnlyAFloeDoesNotStopTheOneAfterIt(): void
    {
        $nothing = new class () implements Floe {
        };
        $this->useLibrary(['floes' => [$nothing, new SlugNames()]]);

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())));

        self::assertSame('anh-dep.jpg', $upload['id']);
    }

    // ---- what is no floe

    public static function notFloes(): iterable
    {
        yield 'an object of another kind' => [new \stdClass()];
        yield 'a class name' => [SlugNames::class];
        yield 'a closure' => [static fn (string $name): string => $name];
        yield 'null' => [null];
        yield 'a number' => [1];
    }

    #[DataProvider('notFloes')]
    public function testSomethingThatIsNoFloeIsAConfigException(mixed $notAFloe): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('floe');

        new Config(folder: $this->root, url: '/uploads', floes: [new SlugNames(), $notAFloe]);
    }

    // ---- a floe cannot get around the checks

    public static function harmfulFileNames(): iterable
    {
        yield 'a script extension' => ['x.php', 415, 'file_type'];
        yield 'a script extension in upper case' => ['x.PHP', 415, 'file_type'];
        yield 'another script extension' => ['x.phtml', 415, 'file_type'];
        yield 'a path' => ['sub/x.png', 422, 'invalid_path'];
        yield 'a path up' => ['../x.png', 422, 'invalid_path'];
        yield 'two dots' => ['..', 422, 'invalid_path'];
        yield 'one dot' => ['.', 422, 'invalid_path'];
        yield 'an empty name' => ['', 422, 'invalid_path'];
        yield 'htaccess' => ['.htaccess', 422, 'invalid_path'];
        yield 'a back slash' => ['..\\x.png', 422, 'invalid_path'];
        yield 'another type of file' => ['x.exe', 415, 'file_type'];
    }

    #[DataProvider('harmfulFileNames')]
    public function testAnUploadWithAHarmfulNameFromAFloeIsRefusedAndNothingIsWritten(string $written, int $status, string $code): void
    {
        mkdir($this->root . '/sub');
        $this->useLibrary(['extensions' => ['png', 'jpg'], 'floes' => [new NamesWith(static fn (): string => $written)]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'cat.png', Images::png()));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('harmfulFileNames')]
    public function testARenameWithAHarmfulNameFromAFloeIsRefusedAndNothingChanges(string $written, int $status, string $code): void
    {
        mkdir($this->root . '/sub');
        $this->put('cat.png', Images::png());
        $this->useLibrary(['extensions' => ['png', 'jpg'], 'floes' => [new NamesWith(static fn (): string => $written)]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot());
    }

    public static function harmfulFolderNames(): iterable
    {
        yield 'a path' => ['sub/x', 422, 'invalid_path'];
        yield 'a path up' => ['../x', 422, 'invalid_path'];
        yield 'two dots' => ['..', 422, 'invalid_path'];
        yield 'an empty name' => ['', 422, 'invalid_path'];
        yield 'a back slash' => ['..\\x', 422, 'invalid_path'];
        yield 'a script extension' => ['x.php', 415, 'file_type'];
    }

    #[DataProvider('harmfulFolderNames')]
    public function testANewFolderWithAHarmfulNameFromAFloeIsRefusedAndNothingIsWritten(string $written, int $status, string $code): void
    {
        mkdir($this->root . '/sub');
        $this->useLibrary(['floes' => [new NamesWith(static fn (string $name): string => $name, static fn (): string => $written)]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'docs']));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('harmfulFolderNames')]
    public function testAFolderRenamedWithAHarmfulNameFromAFloeIsRefusedAndNothingChanges(string $written, int $status, string $code): void
    {
        mkdir($this->root . '/sub');
        mkdir($this->root . '/docs');
        $this->useLibrary(['floes' => [new NamesWith(static fn (string $name): string => $name, static fn (): string => $written)]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => 'docs', 'name' => 'files']));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot());
    }

    public function testNothingLeavesTheMediaFolderWhateverAFloeWrites(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary(['floes' => [new NamesWith(static fn (): string => '../outside/x.png', static fn (): string => '../outside/f')]]);

        $this->send(Requests::upload('', 'cat.png', Images::png()));
        $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));
        $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'f']));

        self::assertSame([], glob($this->outside . '/*'));
        self::assertSame([], glob($this->base . '/*.png'));
    }

    // ---- the permission is asked for the name the floe wrote

    public function testAsksTheFolderPermissionForTheNameTheFloeWrote(): void
    {
        $asked = [];
        $this->useLibrary([
            'floes' => [new NamesWith(static fn (string $name): string => $name, static fn (string $name): string => 'dated-' . $name)],
            'access' => static function (Permission $permission, StoragePath $path) use (&$asked): bool {
                $asked[] = [$permission, $path->value];

                return true;
            },
        ]);

        $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'docs']));

        self::assertContains([Permission::CreateFolder, 'dated-docs'], $asked);
        self::assertNotContains([Permission::CreateFolder, 'docs'], $asked);
    }

    public function testAsksTheRenamePermissionForTheNameTheFloeWrote(): void
    {
        $this->put('cat.png', Images::png());
        $asked = [];
        $this->useLibrary([
            'floes' => [new NamesWith(static fn (string $name): string => 'dated-' . $name)],
            'access' => static function (Permission $permission, StoragePath $path) use (&$asked): bool {
                $asked[] = [$permission, $path->value];

                return true;
            },
        ]);

        $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));

        self::assertContains([Permission::Rename, 'cat.png'], $asked);
        self::assertContains([Permission::Rename, 'dated-dog.png'], $asked);
        self::assertNotContains([Permission::Rename, 'dog.png'], $asked);
    }

    public function testRefusesAFolderWhoseWrittenNameIsAPathTheUserMayNotCreate(): void
    {
        $this->useLibrary([
            'floes' => [new NamesWith(static fn (string $name): string => $name, static fn (): string => 'private')],
            'access' => self::denying(Permission::CreateFolder, 'private'),
        ]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'docs']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    public function testRefusesARenameWhoseWrittenNameIsAPathTheUserMayNotUse(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary([
            'floes' => [new NamesWith(static fn (): string => 'locked.png')],
            'access' => self::denying(Permission::Rename, 'locked.png'),
        ]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    // ---- the example of docs/floes.md

    public function testDatedNamesPutsTheDateInFrontOfAnUpload(): void
    {
        $this->useLibrary(['floes' => [new DatedNames()]]);

        $upload = $this->decode($this->send(Requests::upload('', 'cat.png', Images::png())));

        self::assertSame(date('Y-m-d') . '-cat.png', $upload['id']);
        self::assertFileExists($this->root . '/' . date('Y-m-d') . '-cat.png');
    }

    public function testDatedNamesPutsTheDateInFrontOfARenamedFileOnce(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary(['floes' => [new DatedNames()]]);

        $renamed = $this->decode($this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png'])));
        $again = $this->decode($this->send(Requests::post('rename', ['path' => $renamed['id'], 'name' => $renamed['id']])));

        self::assertSame(date('Y-m-d') . '-dog.png', $renamed['id']);
        self::assertFileExists($this->root . '/' . date('Y-m-d') . '-dog.png');
        self::assertFileDoesNotExist($this->root . '/cat.png');
        self::assertSame($renamed['id'], $again['id']);
    }

    public function testDatedNamesLeavesAFolderAlone(): void
    {
        $this->useLibrary(['floes' => [new DatedNames()]]);

        $folder = $this->decode($this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'docs'])));

        self::assertSame('docs', $folder['id']);
    }

    public function testDatedNamesWithSlugNamesAfterIt(): void
    {
        $this->useLibrary(['floes' => [new DatedNames()], 'slugNames' => true]);

        $upload = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())));

        self::assertSame(date('Y-m-d') . '-anh-dep.jpg', $upload['id']);
    }
}
