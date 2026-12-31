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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Details\Details;
use Blockberg\Media\Details\DetailsStore;
use Blockberg\Media\Details\ReadsManyDetails;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Storage\PrivateFiles;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\DataFloe;
use Blockberg\Media\Tests\Support\FilesAndDataFloe;
use Blockberg\Media\Tests\Support\FilesFloe;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\MemoryDataStorage;
use Blockberg\Media\Tests\Support\MemoryStorage;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ServerRequestInterface;

/** The whole API with the files, the data, or both kept by a floe. The clock of the storage stands still. */
final class StorageFloesTest extends MediaTestCase
{
    private MemoryStorage $files;

    private MemoryDataStorage $data;

    private int $now = 1_700_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = new MemoryStorage(fn (): int => $this->now);
        $this->data = new MemoryDataStorage();
        $this->useFloes();
    }

    /** A new library with the same files and data, as the next request would make it. */
    private function useFloes(array $options = []): void
    {
        $this->useLibrary($options + ['folder' => '', 'floes' => [new FilesAndDataFloe($this->files, $this->data)]]);
    }

    private function ask(ServerRequestInterface $request): array
    {
        $response = $this->send($request);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->decode($response);
    }

    /** Puts a file in the storage without the library, with the folders it needs. */
    private function store(string $path, string $content): void
    {
        $file = StoragePath::from($path);
        $missing = [];
        for ($folder = $file->parent(); $this->files->info($folder) === null; $folder = $folder->parent()) {
            array_unshift($missing, $folder);
        }
        array_map($this->files->createFolder(...), $missing);

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);
        $this->files->write($file, $stream, replace: true);
    }

    private function stored(string $path): ?string
    {
        if ($this->files->info(StoragePath::from($path)) === null) {
            return null;
        }
        $stream = $this->files->read(StoragePath::from($path));

        return (string) stream_get_contents($stream);
    }

    /** A picture of exactly so many bytes: what is behind the end of a PNG changes nothing. */
    private static function pngOf(int $width, int $height, int $bytes = 1000): string
    {
        return str_pad(Images::png($width, $height), $bytes, "\0");
    }

    /** @return array<string, array{?int, ?int}> width and height by path */
    private function listedSizes(string $folder = '', string $search = ''): array
    {
        $files = $this->ask(Requests::get('items', ['folder' => $folder, 'search' => $search]))['files'];
        $sizes = [];
        foreach ($files as $file) {
            $sizes[$file['id']] = [$file['width'], $file['height']];
        }
        ksort($sizes);

        return $sizes;
    }

    // ---- each route

    public function testUploadsIntoTheFloe(): void
    {
        $this->files->createFolder(StoragePath::from('sub'));
        $picture = Images::png(8, 4);

        $file = $this->ask(Requests::upload('sub', 'cat.png', $picture));

        self::assertSame(['sub/cat.png', '/uploads/sub/cat.png', 8, 4], [$file['id'], $file['url'], $file['width'], $file['height']]);
        self::assertSame($picture, $this->stored('sub/cat.png'));
    }

    public function testAnUploadThatIsRefusedStoresNothingInTheFloe(): void
    {
        $response = $this->send(Requests::upload('', 'cat.png', '<?php echo 1;'));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        self::assertSame([], $this->files->list(StoragePath::root()));
        self::assertSame([], $this->data->writes);
    }

    public function testListsTheFilesAndFoldersOfTheFloe(): void
    {
        $this->store('cat.png', Images::png(8, 4));
        $this->store('notes.txt', 'hello');
        $this->store('album/dog.png', Images::png());

        $items = $this->ask(Requests::get('items', ['folder' => '']));

        self::assertSame(['album'], array_column($items['folders'], 'id'));
        self::assertSame(['cat.png', 'notes.txt'], array_column($items['files'], 'id'));
        self::assertSame([[8, null], [4, null]], [array_column($items['files'], 'width'), array_column($items['files'], 'height')]);
        self::assertSame([$this->now, $this->now], array_column($items['files'], 'modified'));
    }

    public function testCreatesAndListsFoldersInTheFloe(): void
    {
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => 'new']));

        self::assertTrue($this->files->info(StoragePath::from('new'))?->isFolder);
        self::assertStringContainsString('"new"', (string) $this->send(Requests::get('folders', ['folder' => '']))->getBody());
    }

    public function testDownloadsAFileFromTheFloe(): void
    {
        $this->store('notes.txt', 'hello');

        $response = $this->send(Requests::get('download', ['path' => 'notes.txt']));

        self::assertSame([200, 'hello'], [$response->getStatusCode(), (string) $response->getBody()]);
    }

    public function testASearchKeepsPicturesWithTheSameNameApart(): void
    {
        foreach (['' => [1, 2], 'a/' => [3, 4], 'a/deep/' => [5, 6], 'b/' => [7, 8]] as $folder => $size) {
            $this->store($folder . 'cat.png', self::pngOf(...$size));
            $this->ask(Requests::post('details', ['path' => $folder . 'cat.png', 'alt' => 'In ' . $folder]));
        }
        $expected = ['a/cat.png' => [3, 4], 'a/deep/cat.png' => [5, 6], 'b/cat.png' => [7, 8], 'cat.png' => [1, 2]];

        self::assertSame($expected, $this->listedSizes(search: 'cat'));
        self::assertSame($expected, $this->listedSizes(search: 'cat'), 'The sizes that were remembered.');
        $alts = array_column($this->ask(Requests::get('items', ['folder' => '', 'search' => 'cat']))['files'], 'alt', 'id');
        ksort($alts);
        self::assertSame(['a/cat.png' => 'In a/', 'a/deep/cat.png' => 'In a/deep/', 'b/cat.png' => 'In b/', 'cat.png' => 'In'], $alts);
    }

    public function testKeepsTextsInTheDataOfTheFloe(): void
    {
        $this->store('cat.png', Images::png());

        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => 'On a sofa']));

        self::assertSame(['cat.png'], $this->data->paths('details'));
        $this->useFloes();
        $file = $this->ask(Requests::get('items', ['folder' => '']))['files'][0];
        self::assertSame(['A cat', 'On a sofa'], [$file['alt'], $file['caption']]);
    }

    public static function waysToAnotherPath(): iterable
    {
        yield 'rename' => ['rename', ['path' => 'cat.png', 'name' => 'dog.png'], 'dog.png', false];
        yield 'move' => ['move', ['paths' => ['cat.png'], 'target' => 'sub'], 'sub/cat.png', false];
        yield 'copy' => ['copy', ['paths' => ['cat.png'], 'target' => 'sub'], 'sub/cat.png', true];
    }

    #[DataProvider('waysToAnotherPath')]
    public function testAFileTakesItsContentTextsAndSizeAlong(string $route, array $fields, string $to, bool $keepsOriginal): void
    {
        $picture = Images::png(8, 4);
        $this->store('cat.png', $picture);
        $this->files->createFolder(StoragePath::from('sub'));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => 'On a sofa']));

        $this->ask(Requests::post($route, $fields));

        self::assertSame($picture, $this->stored($to));
        self::assertSame($keepsOriginal ? $picture : null, $this->stored('cat.png'));
        $files = $this->ask(Requests::get('items', ['folder' => '', 'search' => '.png']))['files'];
        self::assertCount($keepsOriginal ? 2 : 1, $files);
        foreach ($files as $file) {
            self::assertSame(['A cat', 'On a sofa', 8, 4], [$file['alt'], $file['caption'], $file['width'], $file['height']]);
        }
        self::assertContains($to, array_column($files, 'id'));
    }

    public function testDeletingAFileDeletesItsTextsAndThumbnails(): void
    {
        foreach (['cat.png', 'dog.png'] as $name) {
            $this->store($name, Images::png(200, 100));
            $this->ask(Requests::post('details', ['path' => $name, 'alt' => 'Text of ' . $name]));
            $this->send(Requests::get('thumbnail', ['path' => $name, 'size' => '160']));
        }
        self::assertSame(['cat.png', 'dog.png'], $this->data->paths('thumbnails'));

        $this->ask(Requests::post('delete', ['paths' => ['cat.png']]));

        self::assertNull($this->stored('cat.png'));
        self::assertNotNull($this->stored('dog.png'));
        self::assertSame(['dog.png'], $this->data->paths('thumbnails'));
        self::assertSame(['dog.png'], $this->data->paths('details'));
    }

    public function testDeletingAFolderDeletesAllDataOfIt(): void
    {
        foreach (['album/cat.png', 'album/deep/cat.png', 'keep/cat.png'] as $path) {
            $this->store($path, Images::png(200, 100));
            $this->ask(Requests::post('details', ['path' => $path, 'alt' => 'A cat']));
            $this->send(Requests::get('thumbnail', ['path' => $path, 'size' => '160']));
        }
        $this->listedSizes(search: 'cat');

        $this->ask(Requests::post('delete', ['paths' => ['album']]));

        self::assertSame([['keep'], ['keep/cat.png'], ['keep/cat.png']], array_map($this->data->paths(...), ['sizes', 'details', 'thumbnails']));
    }

    public function testMakesAThumbnailOnceAndKeepsItInTheDataOfTheFloe(): void
    {
        $this->store('cat.png', Images::png(400, 200));
        $first = (string) $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']))->getBody();
        self::assertSame([160, 80], Images::size($first));
        $this->files->opened = [];
        $this->useFloes();

        $second = (string) $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']))->getBody();

        self::assertSame($first, $second);
        self::assertSame([], $this->files->opened);
        self::assertSame(['cat.png'], $this->data->paths('thumbnails'));
    }

    public function testAnEditAsACopyIsStoredInTheFloe(): void
    {
        $original = Images::png(8, 4);
        $this->store('cat.png', $original);
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));

        $copy = $this->ask(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => '1']));

        self::assertSame(['cat-2.png', 'A cat', 4, 8], [$copy['id'], $copy['alt'], $copy['width'], $copy['height']]);
        self::assertSame($original, $this->stored('cat.png'));
        self::assertSame(['cat-2.png' => [4, 8], 'cat.png' => [8, 4]], $this->listedSizes());
    }

    public function testNothingIsWrittenOnTheDisk(): void
    {
        $places = [$this->base, sys_get_temp_dir(), '/', (string) getcwd()];
        $look = static fn (): array => array_map(static fn (string $place): array => scandir($place) ?: [], $places);
        $before = [$look(), $this->snapshot()];

        $this->ask(Requests::get('config'));
        $this->ask(Requests::upload('', 'cat.png', Images::png(400, 200)));
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => 'a']));
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => 'b']));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => 'x']));
        $this->ask(Requests::post('copy', ['paths' => ['cat.png'], 'target' => 'a']));
        $this->ask(Requests::post('move', ['paths' => ['cat.png'], 'target' => 'b']));
        $this->ask(Requests::post('rename', ['path' => 'b', 'name' => 'c']));
        $this->ask(Requests::post('image/edit', ['path' => 'c/cat.png', 'rotate' => '90']));
        self::assertSame(200, $this->send(Requests::get('thumbnail', ['path' => 'c/cat.png', 'size' => '320']))->getStatusCode());
        self::assertSame(['a/cat.png' => [400, 200], 'c/cat.png' => [200, 400]], $this->listedSizes(search: 'cat'));
        $this->ask(Requests::post('delete', ['paths' => ['a']]));

        self::assertSame(['c/cat.png' => [200, 400]], $this->listedSizes(search: 'cat'));
        self::assertSame($before, [$look(), $this->snapshot()]);
    }

    // ---- opening as little as possible

    public function testTheNextListingOpensNoPictureAndReadsAsLittleDataAsPossible(): void
    {
        foreach (['a/1.png', 'a/2.png', 'a/3.jpg', 'b/1.png', 'b/2.png'] as $path) {
            $this->store($path, str_ends_with($path, 'jpg') ? Images::jpeg(8, 4) : Images::png(8, 4));
        }
        $this->store('a/broken.png', 'not a picture');
        $first = $this->listedSizes(search: '.');
        self::assertCount(6, $this->files->opened);
        self::assertSame([[8, 4], [null, null]], [$first['a/3.jpg'], $first['a/broken.png']]);
        $this->files->opened = $this->data->reads = $this->data->writes = [];
        $this->useFloes();

        self::assertSame($first, $this->listedSizes(search: '.'));

        self::assertSame([], $this->files->opened);
        self::assertSame([], $this->data->writes);
        $reads = $this->data->reads;
        sort($reads);
        self::assertCount(3, $reads, 'The texts of all files at once, and the sizes of each folder.');
        self::assertSame(['sizes:a:sizes.json', 'sizes:b:sizes.json'], array_slice($reads, 1));
    }

    public function testOpensOnlyThePicturesOfThePageThatIsShown(): void
    {
        foreach (['1.png', '2.png', '3.png', 'notes.txt'] as $name) {
            $this->store($name, Images::png());
        }

        $this->ask(Requests::get('items', ['folder' => '', 'page' => '2', 'perPage' => '2']));

        self::assertSame(['3.png'], $this->files->opened);
    }

    public function testASearchNeverOpensAPictureInAClosedFolder(): void
    {
        $this->store('open/cat.png', Images::png());
        $this->store('open/cat-2.png', Images::png());
        $this->store('closed/cat.png', Images::png());
        $this->useFloes(['access' => self::denying(Permission::View, 'closed')]);

        self::assertSame(['open/cat-2.png' => [4, 4], 'open/cat.png' => [4, 4]], $this->listedSizes(search: 'cat'));

        self::assertEqualsCanonicalizing(['open/cat.png', 'open/cat-2.png'], $this->files->opened);
        self::assertSame(['open'], $this->data->paths('sizes'));
    }

    // ---- sizes that are remembered stay right

    /** Sizes are remembered for lists of more than one file. */
    private function storeAnotherPicture(): void
    {
        $this->store('another.png', Images::png(2, 2));
    }

    public function testMeasuresAPictureAgainThatWasReplaced(): void
    {
        $this->storeAnotherPicture();
        $this->store('cat.png', self::pngOf(8, 4));
        self::assertSame([8, 4], $this->listedSizes()['cat.png']);
        $this->files->opened = [];

        ++$this->now;
        $this->store('cat.png', self::pngOf(4, 8));

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [4, 8]], $this->listedSizes());
        self::assertSame(['cat.png'], $this->files->opened);
    }

    public function testMeasuresAPictureAgainAfterAnEdit(): void
    {
        $this->storeAnotherPicture();
        $this->store('cat.png', Images::png(80, 40));
        self::assertSame([80, 40], $this->listedSizes()['cat.png']);
        ++$this->now;

        $edited = $this->ask(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));

        self::assertSame([40, 80], [$edited['width'], $edited['height']]);
        self::assertSame([40, 80], $this->listedSizes()['cat.png']);
    }

    /** The time has whole seconds, and an edit can give as many bytes as there were. */
    public function testMeasuresAPictureAgainAfterAnEditInTheSameSecondWithTheSameNumberOfBytes(): void
    {
        $this->store('probe.png', Images::png(80, 40));
        $this->ask(Requests::post('image/edit', ['path' => 'probe.png', 'rotate' => '90']));
        $bytes = strlen((string) $this->stored('probe.png'));
        self::assertGreaterThanOrEqual(strlen(Images::png(80, 40)), $bytes, 'The picture can be made as long as the edited one.');
        $this->store('cat.png', self::pngOf(80, 40, $bytes));
        self::assertSame([80, 40], $this->listedSizes()['cat.png']);

        $edited = $this->ask(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));

        self::assertSame($bytes, strlen((string) $this->stored('cat.png')));
        self::assertSame([40, 80], [$edited['width'], $edited['height']]);
        self::assertSame([40, 80], $this->listedSizes()['cat.png']);
    }

    public function testMeasuresANewFileAgainAtThePathOfADeletedOneInTheSameSecond(): void
    {
        $this->storeAnotherPicture();
        $this->ask(Requests::upload('', 'cat.png', self::pngOf(8, 4)));
        self::assertSame([8, 4], $this->listedSizes()['cat.png']);
        $this->ask(Requests::post('delete', ['paths' => ['cat.png']]));

        $file = $this->ask(Requests::upload('', 'cat.png', self::pngOf(4, 8)));

        self::assertSame([4, 8], [$file['width'], $file['height']]);
        self::assertSame([4, 8], $this->listedSizes()['cat.png']);
    }

    public static function waysToLeaveAPath(): iterable
    {
        yield 'moved' => ['move', ['paths' => ['album'], 'target' => 'archive']];
        yield 'renamed' => ['rename', ['path' => 'album', 'name' => 'old']];
        yield 'deleted' => ['delete', ['paths' => ['album']]];
    }

    #[DataProvider('waysToLeaveAPath')]
    public function testAnotherFolderAtTheOldPathHasItsOwnSizes(string $route, array $fields): void
    {
        // The same names, times and numbers of bytes, and no versions: only the path tells them apart.
        $this->files = new MemoryStorage(fn (): int => $this->now, hasVersions: false);
        $this->useFloes();
        $this->files->createFolder(StoragePath::from('archive'));
        $this->store('album/cat.png', self::pngOf(8, 4));
        $this->store('album/deep/cat.png', self::pngOf(9, 5));
        $this->store('other/cat.png', self::pngOf(4, 8));
        $this->store('other/deep/cat.png', self::pngOf(5, 9));
        self::assertCount(4, $this->listedSizes(search: 'cat'));

        $this->ask(Requests::post($route, $fields));
        $this->ask(Requests::post('rename', ['path' => 'other', 'name' => 'album']));

        self::assertSame(['album/cat.png' => [4, 8], 'album/deep/cat.png' => [5, 9]], $this->listedSizes('album', 'cat'));
        $everything = $this->listedSizes(search: 'cat');
        if ($route === 'delete') {
            self::assertCount(2, $everything);
        } else {
            $moved = $route === 'move' ? 'archive/album' : 'old';
            self::assertSame([[8, 4], [9, 5]], [$everything[$moved . '/cat.png'], $everything[$moved . '/deep/cat.png']]);
        }
    }

    public function testDamagedSizesAreMadeAgain(): void
    {
        $this->storeAnotherPicture();
        $this->store('cat.png', Images::png(8, 4));
        $this->data->write('sizes', StoragePath::root(), 'sizes.json', '{"cat.png":');

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [8, 4]], $this->listedSizes());
    }

    public function testListsPicturesWhenTheirSizesCannotBeWritten(): void
    {
        $this->storeAnotherPicture();
        $this->store('cat.png', Images::png(8, 4));
        $this->data->brokenArea = 'sizes';

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [8, 4]], $this->listedSizes());
        self::assertSame([], $this->data->paths('sizes'));
    }

    public function testManyUploadsWriteNoSizes(): void
    {
        for ($number = 1; $number <= 5; ++$number) {
            $this->ask(Requests::upload('', $number . '.png', Images::png()));
        }

        self::assertSame([], $this->data->writes);
    }

    // ---- texts and names that are used again

    /** @return array<string, string> alt text by path */
    private function alts(): array
    {
        $alts = array_column($this->ask(Requests::get('items', ['folder' => '', 'search' => '.png']))['files'], 'alt', 'id');
        ksort($alts);

        return $alts;
    }

    #[DataProvider('waysToAnotherPath')]
    public function testANewFileAtAnOldPathHasNoOldTexts(string $route, array $fields, string $to, bool $keepsOriginal): void
    {
        $this->files->createFolder(StoragePath::from('sub'));
        $this->store('cat.png', Images::png());
        $this->store($to, Images::png());
        $this->ask(Requests::post('details', ['path' => $to, 'alt' => 'Left over']));
        // Deleted by somebody else, not through the library.
        $this->files->delete(StoragePath::from($to));

        $this->ask(Requests::post($route, $fields));

        $expected = $keepsOriginal ? ['cat.png' => '', $to => ''] : [$to => ''];
        ksort($expected);
        self::assertSame($expected, $this->alts());
    }

    public function testAnUploadAtThePathOfAMovedFileHasNoTexts(): void
    {
        $this->store('cat.png', Images::png());
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'The first']));
        $this->ask(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));

        $file = $this->ask(Requests::upload('', 'cat.png', Images::png()));

        self::assertSame('', $file['alt']);
        self::assertSame(['cat.png' => '', 'dog.png' => 'The first'], $this->alts());
    }

    // ---- which part is kept where

    public function testAFloeForTheFilesLeavesTheDataInTheDataFolder(): void
    {
        $this->useLibrary(['folder' => '', 'dataFolder' => $this->base . '/data', 'floes' => [new FilesFloe($this->files)]]);

        $this->ask(Requests::upload('', 'cat.png', Images::png(200, 100)));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));
        $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));
        $this->storeAnotherPicture();
        $this->listedSizes();

        self::assertNotNull($this->stored('cat.png'));
        self::assertFileExists($this->base . '/data/details/.details.json');
        self::assertFileExists($this->base . '/data/sizes/.sizes.json');
        self::assertDirectoryExists($this->base . '/data/thumbnails/cat.png');
        self::assertSame([], $this->snapshot($this->root));
    }

    public function testAFloeForTheDataLeavesTheFilesInTheFolder(): void
    {
        $this->useLibrary(['floes' => [new DataFloe($this->data)]]);

        $this->ask(Requests::upload('', 'cat.png', Images::png(200, 100)));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));
        $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));

        self::assertSame(['cat.png'], array_keys($this->snapshot($this->root)));
        self::assertSame([['cat.png'], ['cat.png']], [$this->data->paths('details'), $this->data->paths('thumbnails')]);
        self::assertSame([], $this->data->paths('sizes'), 'A picture on this server is simply opened.');
    }

    public function testAFloeWithoutADataStorageLeavesTheDataInTheDataFolder(): void
    {
        $this->useLibrary(['dataFolder' => $this->base . '/data', 'floes' => [new DataFloe(null)]]);

        $this->ask(Requests::upload('', 'cat.png', Images::png()));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));

        self::assertFileExists($this->base . '/data/details/.details.json');
    }

    public static function changes(): iterable
    {
        foreach (['delete', 'rename', 'upload', 'move', 'copy', 'details', 'image/edit', 'folder/create'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('changes')]
    public function testWithoutAPlaceForTheDataNoFileIsTouched(string $route): void
    {
        $picture = Images::png(8, 8);
        $this->store('cat.png', $picture);
        $this->files->createFolder(StoragePath::from('sub'));
        $this->useLibrary(['folder' => '', 'floes' => [new FilesFloe($this->files), new DataFloe(null)]]);
        $before = $this->files->list(StoragePath::root());
        $this->files->opened = [];
        ++$this->now;

        try {
            $this->send(Requests::valid($route));
            self::fail('A file was changed without a place for its data.');
        } catch (ConfigException $error) {
            self::assertStringContainsString('dataFolder', $error->getMessage());
        }

        self::assertSame([], $this->files->opened);
        self::assertEquals($before, $this->files->list(StoragePath::root()));
        self::assertSame([], $this->files->list(StoragePath::from('sub')));
        self::assertSame($picture, $this->stored('cat.png'));
    }

    public function testFilesAndDataCanBeInTwoFloes(): void
    {
        $this->useLibrary(['folder' => '', 'floes' => [new DataFloe($this->data), new FilesFloe($this->files)]]);

        $this->ask(Requests::upload('', 'cat.png', Images::png(8, 4)));
        $this->storeAnotherPicture();

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [8, 4]], $this->listedSizes());
        self::assertNotNull($this->stored('cat.png'));
        self::assertSame([''], $this->data->paths('sizes'));
    }

    /** @return iterable<string, array{\Closure(self): string}> */
    public static function dataFoldersThatCannotBeUsed(): iterable
    {
        yield 'it cannot be made' => [static function (self $test): string {
            $test->put('blocker', 'a file, not a folder', $test->base);

            return $test->base . '/blocker/data';
        }];
        yield 'it cannot be written any more' => [static function (self $test): string {
            if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
                self::markTestSkipped('The root user can write to any folder.');
            }
            (new PrivateFiles($test->base . '/data'))->write('details', StoragePath::from('sub'), 'details.json', '{}');
            chmod($test->base . '/data', 0o555);

            return $test->base . '/data';
        }];
    }

    /** As in 1.0.0: looking at files needs no data folder. */
    #[DataProvider('dataFoldersThatCannotBeUsed')]
    public function testTheOptionStorageListsWithoutADataFolder(\Closure $dataFolder): void
    {
        $this->useLibrary(['folder' => '', 'storage' => $this->files, 'dataFolder' => $dataFolder($this)]);
        $before = $this->snapshot();
        $this->storeAnotherPicture();

        $this->ask(Requests::upload('', 'cat.png', Images::png(8, 4)));

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [8, 4]], $this->listedSizes());
        self::assertSame($before, $this->snapshot());
    }

    /** Only slower the next time, as when the sizes can't be written anywhere else. */
    #[DataProvider('dataFoldersThatCannotBeUsed')]
    public function testAFloeForTheFilesListsWithoutADataFolder(\Closure $dataFolder): void
    {
        $this->useLibrary(['folder' => '', 'floes' => [new FilesFloe($this->files)], 'dataFolder' => $dataFolder($this)]);
        $this->storeAnotherPicture();
        $this->store('cat.png', Images::png(8, 4));

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [8, 4]], $this->listedSizes());
    }

    public function testTheOptionStorageWritesNoSizesAndKeepsTheTextsAsBefore(): void
    {
        $this->useLibrary(['storage' => $this->files, 'dataFolder' => $this->base . '/data']);
        $this->storeAnotherPicture();
        $this->store('cat.png', Images::png(8, 4));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));

        self::assertSame(['another.png' => [2, 2], 'cat.png' => [8, 4]], $this->listedSizes());
        $this->files->opened = [];
        $this->listedSizes();

        self::assertEqualsCanonicalizing(['another.png', 'cat.png'], $this->files->opened);
        self::assertDirectoryDoesNotExist($this->base . '/data/sizes');
        self::assertSame('{"cat.png":{"alt":"A cat"}}', file_get_contents($this->base . '/data/details/.details.json'));
    }

    public function testALibraryOnThisServerWritesNoSizes(): void
    {
        $this->useLibrary();
        $this->put('cat.png', Images::png(8, 4));
        $this->put('album/dog.png', Images::png(8, 4));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));

        self::assertSame(['album/dog.png' => [8, 4], 'cat.png' => [8, 4]], $this->listedSizes(search: '.png'));

        self::assertDirectoryExists($this->root . '/.blockberg/details');
        self::assertDirectoryDoesNotExist($this->root . '/.blockberg/sizes');
    }

    // ---- stores of details

    public function testADetailsStoreThatReadsOneByOneStillWorks(): void
    {
        $store = $this->createMock(DetailsStore::class);
        $store->method('get')->willReturnCallback(static fn (StoragePath $file): Details => new Details('Alt of ' . $file->value));
        self::assertNotInstanceOf(ReadsManyDetails::class, $store);
        $this->useFloes(['details' => $store]);
        $this->store('a/cat.png', Images::png());
        $this->store('cat.png', Images::png());

        $files = $this->ask(Requests::get('items', ['folder' => '', 'search' => 'cat']))['files'];

        $alts = array_column($files, 'alt', 'id');
        ksort($alts);
        self::assertSame(['a/cat.png' => 'Alt of a/cat.png', 'cat.png' => 'Alt of cat.png'], $alts);
        self::assertSame([], $this->data->paths('details'));
    }

    public function testADetailsStoreThatReadsManyIsAskedOnceForAPage(): void
    {
        $store = $this->createMock(ReadsManyDetails::class);
        $store->expects(self::never())->method('get');
        $store->expects(self::once())->method('getMany')->willReturnCallback(
            static fn (array $files): array => array_combine(
                array_map(strval(...), $files),
                array_map(static fn (StoragePath $file): Details => new Details('Alt of ' . $file->value), $files),
            ),
        );
        $this->useFloes(['details' => $store]);
        $this->store('cat.png', Images::png());
        $this->store('notes.txt', 'x');

        $files = $this->ask(Requests::get('items', ['folder' => '']))['files'];

        self::assertSame(['Alt of cat.png', 'Alt of notes.txt'], array_column($files, 'alt'));
    }
}
