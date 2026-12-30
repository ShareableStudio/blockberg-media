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
use Blockberg\Media\Event\ImageEdited;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class DetailsAndEditRoutesTest extends MediaTestCase
{
    // ---- details

    public function testSavesTheAltTextAndTheCaption(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();

        $response = $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'Con mèo', 'caption' => 'Trên ghế']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $file = $this->decode($response);
        self::assertSame(['Con mèo', 'Trên ghế'], [$file['alt'], $file['caption']]);
        $listed = $this->decode($this->send(Requests::get('items', ['folder' => ''])))['files'][0];
        self::assertSame(['Con mèo', 'Trên ghế'], [$listed['alt'], $listed['caption']]);
    }

    public function testTrimsTheTextsAndClearsThemWhenEmpty(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => '  padded  ', 'caption' => "\ncap\n"]));

        $kept = $this->decode($this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => '  padded  ', 'caption' => "\ncap\n"])));
        $cleared = $this->decode($this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => '   ', 'caption' => ''])));

        self::assertSame(['padded', 'cap'], [$kept['alt'], $kept['caption']]);
        self::assertSame(['', ''], [$cleared['alt'], $cleared['caption']]);
    }

    public function testAMissingTextMeansEmpty(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'x', 'caption' => 'y']));

        $file = $this->decode($this->send(Requests::post('details', ['path' => 'cat.png'])));

        self::assertSame(['', ''], [$file['alt'], $file['caption']]);
    }

    public function testKeepsTextThatLooksLikeMarkupExactlyAsTyped(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();
        $alt = '<script>alert("x")</script> & "quotes" \\ / é';

        $response = $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => $alt, 'caption' => '']));

        self::assertSame($alt, $this->decode($response)['alt']);
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
    }

    public function testAcceptsTwoThousandCharactersAndNotOneMore(): void
    {
        $this->put('cat.png', Images::png());
        $this->useLibrary();

        $ok = $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => str_repeat('ế', 2000), 'caption' => '']));
        $tooLong = $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => str_repeat('ế', 2001), 'caption' => '']));

        self::assertSame(200, $ok->getStatusCode(), (string) $ok->getBody());
        $this->assertError($tooLong, 422, 'invalid_input');
    }

    public function testDetailsOfAFolderOrAMissingFileAreNotFound(): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('details', ['path' => 'sub', 'alt' => 'x'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('details', ['path' => 'missing.png', 'alt' => 'x'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('details', ['alt' => 'x'])), 422, 'invalid_input');
    }

    public function testDetailsOfAFileInAFolderStayApartFromTheSameNameElsewhere(): void
    {
        $this->put('a/cat.png', Images::png());
        $this->put('b/cat.png', Images::png());
        $this->useLibrary();

        $this->send(Requests::post('details', ['path' => 'a/cat.png', 'alt' => 'In a']));

        $a = $this->decode($this->send(Requests::get('items', ['folder' => 'a'])))['files'][0];
        $b = $this->decode($this->send(Requests::get('items', ['folder' => 'b'])))['files'][0];
        self::assertSame(['In a', ''], [$a['alt'], $b['alt']]);
    }

    public function testADamagedDetailsFileIsNotOverwrittenByASave(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('.blockberg/details/.details.json', '{"cat.png":{"alt":"Rescue');
        $this->useLibrary();

        try {
            $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'New']));
            self::fail('The damaged file was written over.');
        } catch (\Blockberg\Media\Exception\StorageException) {
            self::assertSame('{"cat.png":{"alt":"Rescue', file_get_contents($this->root . '/.blockberg/details/.details.json'));
        }
    }

    // ---- image/edit

    private function dims(string $path): array
    {
        $size = getimagesize($this->root . '/' . $path);

        return [$size[0], $size[1]];
    }

    public function testRotatesAPictureInPlace(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $this->useLibrary();

        $response = $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $file = $this->decode($response);
        self::assertSame(['cat.png', 4, 8], [$file['id'], $file['width'], $file['height']]);
        self::assertSame([4, 8], $this->dims('cat.png'));
    }

    public function testAnEditAsACopyKeepsTheOriginal(): void
    {
        $original = Images::png(8, 4);
        $this->put('cat.png', $original);
        $this->useLibrary();
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => 'cap']));

        $response = $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => '1']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $file = $this->decode($response);
        self::assertSame(['cat-2.png', 'A cat', 'cap'], [$file['id'], $file['alt'], $file['caption']]);
        self::assertSame($original, file_get_contents($this->root . '/cat.png'));
        self::assertSame([4, 8], $this->dims('cat-2.png'));
    }

    public function testFlipsAndFitsInOneEditInTheDocumentedOrder(): void
    {
        $this->put('q.png', Images::quarters(80, 40));
        $this->useLibrary();

        $this->send(Requests::post('image/edit', ['path' => 'q.png', 'rotate' => '90', 'flipHorizontal' => '1', 'maxWidth' => '20']));

        $result = (string) file_get_contents($this->root . '/q.png');
        self::assertSame([20, 40], Images::size($result));
        self::assertSame('RB/GY', Images::layout($result));
    }

    public function testCropsWithAnObjectInJson(): void
    {
        $this->put('q.png', Images::quarters(80, 40));
        $this->useLibrary();

        $response = $this->send(Requests::json('image/edit', ['path' => 'q.png', 'crop' => ['x' => 40, 'y' => 0, 'width' => 40, 'height' => 20]]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([40, 20], $this->dims('q.png'));
        self::assertSame('G', Images::colorAt((string) file_get_contents($this->root . '/q.png'), 20, 10));
    }

    public function testCropsWithBracketFieldsInAForm(): void
    {
        $this->put('q.png', Images::quarters(80, 40));
        $this->useLibrary();

        $response = $this->send(Requests::post('image/edit', ['path' => 'q.png', 'crop' => ['x' => '0', 'y' => '20', 'width' => '40', 'height' => '20']]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('B', Images::colorAt((string) file_get_contents($this->root . '/q.png'), 20, 10));
    }

    public function testACropOutsideThePictureChangesNothing(): void
    {
        $this->put('q.png', Images::quarters(80, 40));
        $this->useLibrary();
        $before = $this->snapshot($this->root);

        $response = $this->send(Requests::post('image/edit', ['path' => 'q.png', 'crop' => ['x' => 70, 'y' => 0, 'width' => 20, 'height' => 20]]));

        $this->assertError($response, 422, 'image');
        $after = $this->snapshot($this->root);
        self::assertSame($before['q.png'], $after['q.png']);
        self::assertSame([], glob($this->root . '/q-*.png'));
    }

    public function testNothingToChangeIsAnInputError(): void
    {
        $this->put('q.png', Images::quarters(80, 40));
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'q.png'])), 422, 'invalid_input');
        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'q.png', 'rotate' => '0'])), 422, 'invalid_input');
    }

    public function testASmallerSizeNeverEnlarges(): void
    {
        $this->put('q.png', Images::png(10, 10));
        $this->useLibrary();

        $this->send(Requests::post('image/edit', ['path' => 'q.png', 'maxWidth' => '500', 'maxHeight' => '500']));

        self::assertSame([10, 10], $this->dims('q.png'));
    }

    public function testRefusesToEditWhatIsNotAPictureThatCanBeChanged(): void
    {
        $this->put('notes.txt', 'x');
        $this->put('movie.mp4', 'x');
        mkdir($this->root . '/sub');
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'notes.txt', 'rotate' => '90'])), 422, 'image');
        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'movie.mp4', 'rotate' => '90'])), 422, 'image');
        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'sub', 'rotate' => '90'])), 404, 'not_found');
        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'none.png', 'rotate' => '90'])), 404, 'not_found');
    }

    public function testRefusesAMovingGifBecauseItWouldStandStill(): void
    {
        $frame = "\x00\x21\xF9\x04\x00\x0A\x00\x00\x00\x2C";
        $gif = 'GIF89a' . pack('vv', 4, 4) . "\x80\x00\x00\xFF\xFF\xFF\x00\x00\x00" . $frame . $frame . "\x3B";
        $this->put('moving.gif', $gif);
        $this->useLibrary();

        $response = $this->send(Requests::post('image/edit', ['path' => 'moving.gif', 'rotate' => '90']));

        $this->assertError($response, 422, 'image');
        self::assertSame($gif, file_get_contents($this->root . '/moving.gif'));
    }

    public function testRefusesAPictureThatCannotBeRead(): void
    {
        $this->put('broken.png', 'not a picture');
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('image/edit', ['path' => 'broken.png', 'rotate' => '90'])), 422, 'image');
    }

    public function testEditingAJpegTurnsItUprightAndDropsTheLocation(): void
    {
        $this->put('turned.jpg', Jpeg::withSegments(Images::quarters(80, 40, 'jpeg'), Jpeg::exif(6, true)));
        $this->useLibrary();

        $this->send(Requests::post('image/edit', ['path' => 'turned.jpg', 'maxWidth' => '20']));

        $result = (string) file_get_contents($this->root . '/turned.jpg');
        self::assertSame('BR/YG', Images::layout($result));
        self::assertStringNotContainsString('SecretCam', $result);
        self::assertSame([20, 40], Images::size($result));
    }

    public function testEditingNeverLeavesATemporaryFileInTheFolder(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $this->useLibrary();

        $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));
        $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => '1']));

        self::assertSame(
            ['.blockberg', '.htaccess', 'cat-2.png', 'cat.png'],
            array_values(array_diff(scandir($this->root), ['.', '..'])),
        );
    }

    public function testDispatchesAnEventForAnEdit(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $events = new EventRecorder();
        $this->useLibrary(['events' => $events]);

        $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => '1']));
        $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '0']));

        $edited = $events->of(ImageEdited::class);
        self::assertCount(1, $edited);
        self::assertSame(['cat.png', 'cat-2.png'], [$edited[0]->source->value, $edited[0]->file->path->value]);
    }

    public function testAnEditNeedsAnImageDriver(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $none = new class () implements \Blockberg\Media\Image\ImageDriver {
            public function supports(string $mime): bool
            {
                return false;
            }

            public function edit(string $source, string $sourceMime, string $target, string $targetMime, \Blockberg\Media\Image\ImageEdit $edit): void
            {
                throw new \LogicException('Must not be called.');
            }
        };
        $this->useLibrary(['images' => $none]);

        $response = $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90']));
        $config = $this->decode($this->send(Requests::get('config')));

        $this->assertError($response, 422, 'image');
        self::assertSame([], $config['editable']);
    }

    // ---- image/edit: a copy is a copy

    /** Allows everything except the one permission on the one path, written exactly (not what is below it). */
    private static function refusing(Permission $permission, string $path): \Closure
    {
        return static fn (Permission $asked, StoragePath $on): bool => !($asked === $permission && $on->value === $path);
    }

    public static function copiesThatAreRefused(): iterable
    {
        yield 'no Copy on the file' => ['sub/cat.png', 'sub/cat.png'];
        yield 'no Copy on its folder' => ['sub/cat.png', 'sub'];
        yield 'no Copy on the main folder, for a file in it' => ['cat.png', ''];
    }

    #[DataProvider('copiesThatAreRefused')]
    public function testAnEditAsACopyNeedsCopyOnTheFileAndItsFolder(string $file, string $refused): void
    {
        $this->put($file, Images::png(8, 4));
        $this->useLibrary(['access' => self::refusing(Permission::Copy, $refused)]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('image/edit', ['path' => $file, 'rotate' => '90', 'asCopy' => '1']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    public function testAnEditAsACopyIsAllowedWithEditImageAndCopyOnTheFileAndItsFolder(): void
    {
        $this->put('sub/cat.png', Images::png(8, 4));
        $this->useLibrary(['access' => static fn (Permission $asked): bool => in_array($asked, [Permission::EditImage, Permission::Copy, Permission::View], true)]);

        $response = $this->send(Requests::post('image/edit', ['path' => 'sub/cat.png', 'rotate' => '90', 'asCopy' => '1']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/sub/cat-2.png');
    }

    public function testAnEditAsACopyStillNeedsEditImage(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $this->useLibrary(['access' => static fn (Permission $asked): bool => $asked !== Permission::EditImage]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => '1']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }

    public function testAnEditInPlaceNeedsOnlyEditImage(): void
    {
        $this->put('sub/cat.png', Images::png(8, 4));
        $this->useLibrary(['access' => static fn (Permission $asked): bool => $asked !== Permission::Copy]);

        $response = $this->send(Requests::post('image/edit', ['path' => 'sub/cat.png', 'rotate' => '90']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([4, 8], $this->dims('sub/cat.png'));
    }
}
