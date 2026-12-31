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

namespace Blockberg\Media\S3\Tests;

use Blockberg\Media\S3\S3Files;
use Blockberg\Media\S3\Tests\Support\S3TestCase;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ServerRequestInterface;

/** The whole library over its HTTP routes, with everything in two buckets and no folder on this server. */
final class LibraryTest extends S3TestCase
{
    private string $files;

    private string $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = $this->newBucket();
        $this->data = $this->newBucket();
        $this->nextRequest();
    }

    /** A new library with the same buckets. */
    private function nextRequest(array $options = []): void
    {
        $this->useLibrary($options + ['folder' => '', 'url' => 'https://media.example.com', 'floes' => [new S3Files($this->s3, $this->files, $this->data)]]);
        $this->http->requests = [];
    }

    private function ask(ServerRequestInterface $request): array
    {
        $response = $this->send($request);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->decode($response);
    }

    /** @return array<string, array{string, ?int, ?int}> alt text, width and height by path, of everything below the folder */
    private function pictures(string $folder = ''): array
    {
        $pictures = [];
        foreach ($this->ask(Requests::get('items', ['folder' => $folder, 'search' => '.png']))['files'] as $file) {
            $pictures[$file['id']] = [$file['alt'], $file['width'], $file['height']];
        }
        ksort($pictures);

        return $pictures;
    }

    /** @return list<string> the keys in the data bucket, without the sizes, which are only a help */
    private function dataKeys(): array
    {
        return array_values(preg_grep('#^sizes/#', $this->objectKeys($this->data), PREG_GREP_INVERT));
    }

    private function makeThumbnails(string $path): void
    {
        foreach (['160', '320', '640'] as $size) {
            $response = $this->send(Requests::get('thumbnail', ['path' => $path, 'size' => $size]));
            self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        }
    }

    public function testUploadsAndListsAPicture(): void
    {
        $file = $this->ask(Requests::upload('', 'Con mèo 1.png', Images::png(8, 4)));

        self::assertSame(['Con mèo 1.png', 'https://media.example.com/Con%20m%C3%A8o%201.png', 8, 4], [$file['id'], $file['url'], $file['width'], $file['height']]);
        self::assertEqualsWithDelta(time(), $file['modified'], 60);
        self::assertEquals([$file], $this->ask(Requests::get('items', ['folder' => '']))['files']);
        self::assertSame(['Con mèo 1.png'], $this->objectKeys($this->files));
    }

    public function testAnUploadThatIsRefusedNeverReachesTheBucket(): void
    {
        $response = $this->send(Requests::upload('', 'cat.png', '<?php echo 1;'));

        self::assertGreaterThanOrEqual(400, $response->getStatusCode());
        self::assertSame([], $this->requestsWith('PUT'));
        self::assertSame([], $this->objectKeys($this->files));
    }

    public function testASecondUploadWithTheSameNameGetsANameOfItsOwn(): void
    {
        $this->ask(Requests::upload('', 'cat.png', Images::png(8, 4)));

        $second = $this->ask(Requests::upload('', 'cat.png', Images::png(4, 8)));

        self::assertSame(['cat-2.png', 4, 8], [$second['id'], $second['width'], $second['height']]);
    }

    public function testKeepsThumbnailsAndTextsInTheDataBucketOnly(): void
    {
        $this->ask(Requests::upload('', 'cat.png', Images::png(400, 200)));

        $thumbnail = $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => 'On a sofa']));

        self::assertSame([160, 80], Images::size((string) $thumbnail->getBody()));
        self::assertSame(['cat.png'], $this->objectKeys($this->files));
        $keys = $this->objectKeys($this->data);
        self::assertCount(2, $keys);
        self::assertSame('details/cat.png/.details.json', $keys[0]);
        self::assertStringStartsWith('thumbnails/cat.png/', $keys[1]);
    }

    public function testAThumbnailThatIsMadeAlreadyDoesNotReadThePicture(): void
    {
        $this->ask(Requests::upload('', 'cat.png', Images::png(400, 200)));
        $first = (string) $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']))->getBody();
        $this->nextRequest();

        $second = (string) $this->send(Requests::get('thumbnail', ['path' => 'cat.png', 'size' => '160']))->getBody();

        self::assertSame($first, $second);
        self::assertSame([], array_filter($this->requestsWith('GET'), fn (array $request): bool => str_contains($request['url'], '/' . $this->files . '/cat.png')));
    }

    public function testEditsAPictureInPlaceAndAsACopy(): void
    {
        $this->ask(Requests::upload('', 'cat.png', Images::png(80, 40)));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));

        $copy = $this->ask(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => '1']));
        self::assertSame(['cat-2.png' => ['A cat', 40, 80], 'cat.png' => ['A cat', 80, 40]], $this->pictures());
        $edited = $this->ask(Requests::post('image/edit', ['path' => 'cat.png', 'maxWidth' => '20']));

        self::assertSame(['cat-2.png', 40, 80], [$copy['id'], $copy['width'], $copy['height']]);
        self::assertSame([20, 10], [$edited['width'], $edited['height']]);
        self::assertSame(['cat-2.png' => ['A cat', 40, 80], 'cat.png' => ['A cat', 20, 10]], $this->pictures());
    }

    public static function names(): iterable
    {
        yield 'an ampersand' => ['a & b'];
        yield 'a plus' => ['a+b'];
        yield 'a percent sign' => ['50% off'];
        yield 'something that looks encoded' => ['a%20b%2Bc'];
        yield 'spaces' => ['a b  c'];
        yield 'Vietnamese' => ['Ảnh Đẹp ở Huế'];
        yield 'an XML entity' => ['a &amp; b &#38; c'];
        yield 'an apostrophe and a hash' => ["it's #1"];
        yield 'all of them' => ['Ảnh & a+b 100% &amp; #1'];
    }

    /** A folder and files with this name, each file with three thumbnails and texts, through everything that can be done. */
    #[DataProvider('names')]
    public function testNamesWithSpecialCharactersWorkEverywhere(string $name): void
    {
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => $name]));
        // An upload would get a simpler name: this one was in the bucket already.
        $path = $name . '/' . $name . '.png';
        $this->putObject($this->files, $path, Images::png(800, 400));
        $file = $this->ask(Requests::post('details', ['path' => $path, 'alt' => 'Alt of ' . $name]));
        self::assertSame($path, $file['id']);
        $this->makeThumbnails($path);
        self::assertCount(4, $this->dataKeys());

        $renamed = $this->ask(Requests::post('rename', ['path' => $path, 'name' => 'new ' . $name . '.png']))['id'];
        self::assertSame($name . '/new ' . $name . '.png', $renamed);
        self::assertSame(['details/' . $renamed . '/.details.json'], $this->dataKeys());
        $this->makeThumbnails($renamed);

        $this->ask(Requests::post('image/edit', ['path' => $renamed, 'rotate' => '90']));
        self::assertSame(['details/' . $renamed . '/.details.json'], $this->dataKeys());
        $this->makeThumbnails($renamed);

        $other = 'to ' . $name;
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => $other]));
        $this->ask(Requests::post('copy', ['paths' => [$renamed], 'target' => $other]));
        $this->ask(Requests::post('move', ['paths' => [$name], 'target' => $other]));

        $alt = 'Alt of ' . $name;
        self::assertEqualsCanonicalizing(
            [$other . '/new ' . $name . '.png' => [$alt, 400, 800], $other . '/' . $renamed => [$alt, 400, 800]],
            $this->pictures(),
        );
        self::assertSame($other . '/' . $renamed, array_key_first($this->pictures($other . '/' . $name)));
        $this->makeThumbnails($other . '/' . $renamed);
        $download = $this->send(Requests::get('download', ['path' => $other . '/' . $renamed]));
        self::assertSame([400, 800], Images::size((string) $download->getBody()));

        $this->ask(Requests::post('delete', ['paths' => [$other . '/' . $renamed]]));
        self::assertSame(['details/' . $other . '/new ' . $name . '.png/.details.json'], $this->dataKeys());
        $this->ask(Requests::post('delete', ['paths' => [$other]]));

        self::assertSame([], $this->objectKeys($this->files));
        self::assertSame([], $this->dataKeys());
    }

    public function testANewFileAtAnOldPathHasNoOldTexts(): void
    {
        $this->ask(Requests::upload('', 'cat.png', Images::png()));
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'The first']));
        $this->ask(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));
        $this->ask(Requests::upload('', 'cat.png', Images::png()));
        self::assertSame(['cat.png' => ['', 4, 4], 'dog.png' => ['The first', 4, 4]], $this->pictures());

        // Deleted by somebody else, not through the library.
        $this->s3->deleteObject(['Bucket' => $this->files, 'Key' => 'dog.png'])->resolve();
        $this->ask(Requests::post('rename', ['path' => 'cat.png', 'name' => 'dog.png']));

        self::assertSame(['dog.png' => ['', 4, 4]], $this->pictures());
    }

    public function testDownloadsAFile(): void
    {
        $content = random_bytes(500_000);
        $this->putObject($this->files, 'data.pdf', $content);

        $response = $this->send(Requests::get('download', ['path' => 'data.pdf']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(sha1($content), sha1((string) $response->getBody()));
    }

    public function testNothingIsKeptOnThisServer(): void
    {
        gc_collect_cycles();
        $before = [$this->snapshot(), scandir(sys_get_temp_dir()), scandir('/')];

        $this->ask(Requests::upload('', 'cat.png', Images::png(400, 200)));
        $this->ask(Requests::upload('', 'dog.png', Images::png(400, 200)));
        $this->makeThumbnails('cat.png');
        $this->ask(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat']));
        $this->ask(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));
        $this->pictures();
        gc_collect_cycles();

        self::assertSame($before, [$this->snapshot(), scandir(sys_get_temp_dir()), scandir('/')]);
    }

    // ---- how much is asked

    public function testTheNextListingOfAFolderNeedsFourCallsHoweverManyPicturesItHas(): void
    {
        for ($number = 1; $number <= 12; ++$number) {
            $this->putObject($this->files, 'album/' . $number . '.png', Images::png(8, 4));
        }
        $first = $this->ask(Requests::get('items', ['folder' => 'album']));
        self::assertSame(array_fill(0, 12, 8), array_column($first['files'], 'width'));
        $this->nextRequest();

        self::assertSame($first, $this->ask(Requests::get('items', ['folder' => 'album'])));

        self::assertLessThanOrEqual(4, count($this->http->requests), print_r(array_column($this->http->requests, 'url'), true));
    }

    /** @return array<string, int> how often each address was written or deleted alone, the most often first */
    private function writesByKey(): array
    {
        $writes = array_filter($this->http->requests, static fn (array $request): bool => in_array($request['method'], ['PUT', 'DELETE'], true));
        $count = array_count_values(array_map(static fn (array $request): string => explode('?', $request['url'])[0], $writes));
        arsort($count);

        return $count;
    }

    /** R2 refuses more than about one write a second to one key. */
    public function testUploadingAndDeletingManyFilesWritesNoKeyAgainAndAgain(): void
    {
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => 'album']));
        $this->http->requests = [];
        for ($number = 1; $number <= 20; ++$number) {
            $this->ask(Requests::upload('album', $number . '.png', Images::png(8, 4)));
        }
        self::assertCount(20, $this->writesByKey());
        self::assertSame(1, max($this->writesByKey()), print_r($this->writesByKey(), true));
        $this->ask(Requests::get('items', ['folder' => 'album']));

        $this->http->requests = [];
        for ($number = 1; $number <= 20; ++$number) {
            $this->ask(Requests::post('delete', ['paths' => ['album/' . $number . '.png']]));
        }

        self::assertGreaterThanOrEqual(20, count($this->writesByKey()));
        self::assertSame(1, max($this->writesByKey()), print_r($this->writesByKey(), true));
    }

    /** The folder has no object of its own: the first of them makes it. */
    public function testDeletingManyFilesAtOnceMakesTheirFolderOnce(): void
    {
        $paths = array_map(static fn (int $number): string => 'album/' . $number . '.txt', range(1, 20));
        foreach ($paths as $path) {
            $this->putObject($this->files, $path);
        }
        $this->http->requests = [];

        $this->ask(Requests::post('delete', ['paths' => $paths]));

        self::assertSame(1, max($this->writesByKey()), print_r($this->writesByKey(), true));
        self::assertSame(['album/'], $this->objectKeys($this->files));
    }

    public function testAGuestAsksTheBucketNothing(): void
    {
        $this->nextRequest(['access' => static fn (): bool => false]);

        foreach (['items', 'thumbnail', 'upload', 'delete', 'details'] as $route) {
            $this->assertError($this->send(Requests::valid($route)), 403, 'access_denied');
        }

        self::assertSame([], $this->http->requests);
    }

    /** With the HTTP client the floe makes for itself. */
    public function testWorksWithTheClientOfTheFloe(): void
    {
        $floe = S3Files::compatible(self::endpoint(), $this->files, self::KEY, self::SECRET, $this->data);
        $this->useLibrary(['folder' => '', 'floes' => [$floe]]);
        $this->ask(Requests::post('folder/create', ['folder' => '', 'name' => 'album']));
        for ($number = 1; $number <= 30; ++$number) {
            $this->putObject($this->files, 'album/' . $number . '.png', Images::png(8, 4));
        }

        $this->ask(Requests::post('rename', ['path' => 'album', 'name' => 'trip']));

        self::assertCount(30, $this->pictures());
        self::assertSame(['', 8, 4], $this->pictures()['trip/30.png']);
    }
}
