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

use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageEdit;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;

/** An AVIF file can be stored and shown, but no driver decodes it: its header may name another size than the one decoded. */
final class AvifTest extends MediaTestCase
{
    /** @var list<string> the MIME types the drivers were asked to read */
    private array $decoded = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('imageavif')) {
            self::markTestSkipped('GD without AVIF is needed to make the file.');
        }
        $this->put('photo.avif', Images::avif());
    }

    /** The real driver, watched: it has to be asked for nothing when the picture is AVIF. */
    private function watched(): ImageDriver
    {
        $decoded = &$this->decoded;
        $driver = new GdDriver();

        return new class ($driver, $decoded) implements ImageDriver {
            public function __construct(private readonly ImageDriver $driver, private array &$decoded)
            {
            }

            public function supports(string $mime): bool
            {
                return $this->driver->supports($mime);
            }

            public function edit(string $source, string $sourceMime, string $target, string $targetMime, ImageEdit $edit): void
            {
                $this->decoded[] = $sourceMime;
                $this->driver->edit($source, $sourceMime, $target, $targetMime, $edit);
            }
        };
    }

    public function testUploadingAnAvifFileStillWorks(): void
    {
        $this->useLibrary(['images' => $this->watched()]);

        $response = $this->send(Requests::upload('', 'new.avif', Images::avif(6, 6)));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/new.avif');
        self::assertSame([], $this->decoded);
    }

    public function testAvifIsNotOfferedForEditing(): void
    {
        $this->useLibrary();

        $config = $this->decode($this->send(Requests::get('config')));

        self::assertNotContains('image/avif', $config['editable']);
        self::assertContains('image/png', $config['editable']);
    }

    public function testNoThumbnailIsMadeOfAnAvifFile(): void
    {
        $this->useLibrary(['images' => $this->watched()]);

        $response = $this->send(Requests::get('thumbnail', ['path' => 'photo.avif', 'size' => '160']));

        $this->assertError($response, 422, 'image');
        self::assertStringContainsString('can\'t work with this kind of picture', $this->decode($response)['error']);
        self::assertSame([], $this->decoded);
    }

    public function testAnAvifFileCannotBeEdited(): void
    {
        $this->useLibrary(['images' => $this->watched()]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('image/edit', ['path' => 'photo.avif', 'rotate' => '90']));

        $this->assertError($response, 422, 'image');
        self::assertStringContainsString('can\'t work with this kind of picture', $this->decode($response)['error']);
        self::assertSame([], $this->decoded);
        self::assertSame($before, $this->snapshot());
    }

    public function testAnAvifFileCannotBeEditedAsACopyEither(): void
    {
        $this->useLibrary(['images' => $this->watched()]);

        $response = $this->send(Requests::post('image/edit', ['path' => 'photo.avif', 'rotate' => '90', 'asCopy' => '1']));

        $this->assertError($response, 422, 'image');
        self::assertFileDoesNotExist($this->root . '/photo-2.avif');
    }
}
