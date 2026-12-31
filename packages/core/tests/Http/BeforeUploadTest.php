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
use Blockberg\Media\Action\Upload\UploadFromUrl;
use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Exception\FloeException;
use Blockberg\Media\Exception\RefusedException;
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\ResizeImages;
use Blockberg\Media\Floe\SlugNames;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\MediaFile;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\AsksBefore;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\NamesWith;
use Blockberg\Media\Tests\Support\PhotosAsWebp;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** The floes that are asked before an uploaded file is stored. */
final class BeforeUploadTest extends MediaTestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script><rect width="5" height="5"/></svg>';

    private EventRecorder $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = new EventRecorder();
    }

    /** Uploads from an address, with the network replaced. */
    private function fromAddress(array $floes, string $body, string $url, string $folder = '', array $options = []): MediaFile
    {
        $services = $this->services(
            ['allowUrl' => true, 'floes' => $floes, 'events' => $this->events] + $options,
            new FakeFetcher([['status' => 200, 'body' => $body]]),
            new UrlGuard(static fn (): array => ['93.184.216.34']),
        );
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        return $runner->run(new UploadFromUrl(StoragePath::from($folder), $url));
    }

    // ---- null

    public function testStoresTheFileWhenTheFloeHasNothingToSay(): void
    {
        mkdir($this->root . '/sub');
        $floe = new AsksBefore();
        $this->useLibrary(['floes' => [$floe], 'events' => $this->events]);
        $picture = Images::png(8, 8);

        $response = $this->send(Requests::upload('sub', 'cat.png', $picture));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([['upload', 'sub/cat.png', 'image/png', strlen($picture)]], $floe->asked);
        self::assertStringEqualsFile($this->root . '/sub/cat.png', $picture);
        self::assertCount(1, $this->events->of(FileUploaded::class));
    }

    public function testStoresTheFileFromAnAddressWhenTheFloeHasNothingToSay(): void
    {
        $floe = new AsksBefore();
        $picture = Images::png(8, 8);

        $file = $this->fromAddress([$floe], $picture, 'http://example.com/cat.png');

        self::assertSame('cat.png', $file->path->value);
        self::assertSame([['upload', 'cat.png', 'image/png', strlen($picture)]], $floe->asked);
        self::assertCount(1, $this->events->of(FileUploaded::class));
    }

    // ---- what the floe is told

    public function testTellsTheNameTheFileWillHave(): void
    {
        $this->put('anh-dep.jpg', Images::jpeg());
        $floe = new AsksBefore();
        $this->useLibrary(['floes' => [$floe, new SlugNames()]]);

        $id = $this->decode($this->send(Requests::upload('', 'Ảnh Đẹp.JPG', Images::jpeg())))['id'];

        self::assertSame('anh-dep-2.jpg', $id);
        self::assertSame($id, $floe->asked[0][1]);
    }

    public function testTellsTheNameTheFileFromAnAddressWillHave(): void
    {
        $this->put('sub/anh-dep.png', Images::png());
        $floe = new AsksBefore();

        $file = $this->fromAddress([$floe, new SlugNames()], Images::png(), 'http://example.com/%E1%BA%A2nh%20%C4%90%E1%BA%B9p.PNG', 'sub');

        self::assertSame('sub/anh-dep-2.png', $file->path->value);
        self::assertSame(['sub/anh-dep-2.png', 'image/png'], [$floe->asked[0][1], $floe->asked[0][2]]);
    }

    public function testTellsTheNameThatAnotherFloeWrote(): void
    {
        $floe = new AsksBefore();
        $this->useLibrary(['floes' => [$floe, new NamesWith(static fn (string $name): string => 'dated-' . $name)]]);

        $this->send(Requests::upload('', 'cat.png', Images::png()));

        self::assertSame('dated-cat.png', $floe->asked[0][1]);
    }

    public function testTellsWhatTheFloesThatChangeUploadsMade(): void
    {
        $this->put('cat.webp', Images::webp());
        $floe = new AsksBefore();
        $this->useLibrary(['floes' => [$floe, new PhotosAsWebp(), new ResizeImages(40, 30)]]);
        $photo = Images::jpeg(80, 40);

        $response = $this->send(Requests::upload('', 'cat.jpg', $photo));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $stored = (string) file_get_contents($this->root . '/cat-2.webp');
        self::assertSame([40, 20], Images::size($stored));
        self::assertNotSame(strlen($photo), strlen($stored), 'The size did not change, so this proves nothing.');
        self::assertSame([['upload', 'cat-2.webp', 'image/webp', strlen($stored)]], $floe->asked);
    }

    /** Each file loses something when it is cleaned. */
    public static function cleanedFiles(): iterable
    {
        yield 'a photo with a location' => ['photo.jpg', Jpeg::withSegments(Images::jpeg(), Jpeg::exif(1, true)), 'image/jpeg'];
        yield 'an SVG with a script' => ['drawing.svg', self::SVG, 'image/svg+xml'];
    }

    #[DataProvider('cleanedFiles')]
    public function testTellsTheSizeAfterCleaning(string $name, string $bytes, string $mime): void
    {
        $floe = new AsksBefore();
        $this->useLibrary(['floes' => [$floe], 'allowSvg' => true]);

        self::assertSame(200, $this->send(Requests::upload('', $name, $bytes))->getStatusCode());

        $stored = (string) file_get_contents($this->root . '/' . $name);
        self::assertNotSame($bytes, $stored, 'Nothing was cleaned, so this proves nothing.');
        self::assertNotSame(strlen($bytes), strlen($stored));
        self::assertSame([['upload', $name, $mime, strlen($stored)]], $floe->asked);
    }

    #[DataProvider('cleanedFiles')]
    public function testTellsTheSizeAfterCleaningAFileFromAnAddress(string $name, string $bytes, string $mime): void
    {
        $floe = new AsksBefore();

        $this->fromAddress([$floe], $bytes, 'http://example.com/' . $name, options: ['allowSvg' => true]);

        $stored = (int) filesize($this->root . '/' . $name);
        self::assertNotSame(strlen($bytes), $stored);
        self::assertSame([['upload', $name, $mime, $stored]], $floe->asked);
    }

    // ---- a refusal

    public function testARefusedUploadStoresNothingAndSendsNoEvent(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary(['floes' => [new AsksBefore(Answer::refuse('Ảnh phải nhỏ hơn 1 MB.'))], 'events' => $this->events]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'new.png', Images::png(8, 8)));

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['error' => 'Ảnh phải nhỏ hơn 1 MB.', 'code' => 'refused'], $this->decode($response));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->events->events);
    }

    public function testARefusedUploadFromAnAddressStoresNothingAndSendsNoEvent(): void
    {
        $before = $this->snapshot();

        try {
            $this->fromAddress([new AsksBefore(Answer::refuse('Not this one.'))], Images::png(), 'http://example.com/cat.png');
            self::fail('A refused file was stored.');
        } catch (RefusedException $error) {
            self::assertSame(['Not this one.', 'refused'], [$error->getMessage(), $error->errorCode()]);
        }

        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->events->events);
    }

    public function testConfirmedDoesNotHelpARefusedUpload(): void
    {
        $this->useLibrary(['floes' => [new AsksBefore(Answer::refuse('No.'))]]);
        $before = $this->snapshot();
        $request = Requests::upload('', 'new.png', Images::png());

        $response = $this->send($request->withParsedBody(['confirmed' => '1'] + (array) $request->getParsedBody()));

        $this->assertError($response, 409, 'refused');
        self::assertSame($before, $this->snapshot());
    }

    public function testTheFirstRefusalWinsAndAllAreAsked(): void
    {
        $floes = [new AsksBefore(), new AsksBefore(Answer::refuse('The first no.')), new AsksBefore(Answer::refuse('The second no.'))];
        $this->useLibrary(['floes' => $floes]);

        $response = $this->send(Requests::upload('', 'new.png', Images::png()));

        self::assertSame('The first no.', $this->decode($response)['error']);
        self::assertSame([1, 1, 1], array_map(static fn (AsksBefore $floe): int => count($floe->asked), $floes));
    }

    // ---- a question is a mistake of the floe

    public function testAQuestionBeforeAnUploadThrowsAndStoresNothing(): void
    {
        $this->useLibrary(['floes' => [new AsksBefore(Answer::ask('Sure?'))], 'events' => $this->events]);
        $before = $this->snapshot();

        try {
            $this->send(Requests::upload('', 'new.png', Images::png()));
            self::fail('A question before an upload was let through.');
        } catch (FloeException $error) {
            self::assertStringContainsString(AsksBefore::class, $error->getMessage(), 'It names the floe.');
        }

        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->events->events);
    }

    public function testAQuestionBeforeAnUploadFromAnAddressThrowsAndStoresNothing(): void
    {
        $before = $this->snapshot();

        try {
            $this->fromAddress([new AsksBefore(Answer::ask('Sure?'))], Images::png(), 'http://example.com/cat.png');
            self::fail('A question before an upload was let through.');
        } catch (FloeException) {
            self::assertSame($before, $this->snapshot());
            self::assertSame([], $this->events->events);
        }
    }

    // ---- when nobody is asked

    public static function uploadsThatCannotBe(): iterable
    {
        yield 'a script' => ['x.php', '<?php', 415, 'file_type'];
        yield 'a picture that is none' => ['x.png', '<?php', 415, 'file_type'];
        yield 'an empty file' => ['x.png', '', 415, 'file_type'];
        yield 'too many pixels' => ['x.png', Images::claimingSize('png', 20000, 20000), 413, 'too_large'];
    }

    #[DataProvider('uploadsThatCannotBe')]
    public function testAsksNobodyAboutAFileThatIsNotAllowed(string $name, string $bytes, int $status, string $code): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useLibrary(['floes' => [$floe]]);

        $this->assertError($this->send(Requests::upload('', $name, $bytes)), $status, $code);

        self::assertSame([], $floe->asked);
    }
}
