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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** Who may not see an item may not get at it by copying, moving, renaming or editing a copy either. */
final class ViewIsNeededTest extends MediaTestCase
{
    private function seed(): void
    {
        $this->put('hidden/secret.png', Images::png(8, 4));
        $this->put('hidden/inner/note.txt', 'note');
        $this->put('open/photo.png', Images::png(8, 4));
        mkdir($this->root . '/target');
    }

    public static function requests(): iterable
    {
        yield 'copy a file' => ['copy', ['paths' => ['hidden/secret.png'], 'target' => 'target'], 'target/secret.png'];
        yield 'copy a folder' => ['copy', ['paths' => ['hidden/inner'], 'target' => 'target'], 'target/inner/note.txt'];
        yield 'move a file' => ['move', ['paths' => ['hidden/secret.png'], 'target' => 'target'], 'target/secret.png'];
        yield 'move a folder' => ['move', ['paths' => ['hidden/inner'], 'target' => 'target'], 'target/inner/note.txt'];
        yield 'rename a file' => ['rename', ['path' => 'hidden/secret.png', 'name' => 'seen.png'], 'hidden/seen.png'];
        yield 'rename a folder' => ['rename', ['path' => 'hidden/inner', 'name' => 'seen'], 'hidden/seen/note.txt'];
        yield 'edit as a copy' => ['image/edit', ['path' => 'hidden/secret.png', 'rotate' => '90', 'asCopy' => '1'], 'hidden/secret-2.png'];
    }

    #[DataProvider('requests')]
    public function testRefusesWithoutViewAndChangesNothing(string $route, array $fields, string $wouldAppear): void
    {
        $this->seed();
        // Everything is allowed except to see what is in "hidden": the other permissions are not the point.
        $this->useLibrary(['access' => self::denying(Permission::View, 'hidden')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post($route, $fields));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
        self::assertFileDoesNotExist($this->root . '/' . $wouldAppear);
    }

    #[DataProvider('requests')]
    public function testWorksWithViewAndTheOtherPermission(string $route, array $fields, string $wouldAppear): void
    {
        $this->seed();
        $this->useLibrary();

        $response = $this->send(Requests::post($route, $fields));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/' . $wouldAppear);
    }

    public function testRefusesWhenOnlyTheSourceCannotBeSeenAmongSeveral(): void
    {
        $this->seed();
        $this->useLibrary(['access' => self::denying(Permission::View, 'hidden/secret.png')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('copy', ['paths' => ['open/photo.png', 'hidden/secret.png'], 'target' => 'target']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
        self::assertFileDoesNotExist($this->root . '/target/photo.png');
    }

    public function testMovingWhatCanBeSeenStillWorksNextToWhatCannot(): void
    {
        $this->seed();
        $this->useLibrary(['access' => self::denying(Permission::View, 'hidden')]);

        $response = $this->send(Requests::post('move', ['paths' => ['open/photo.png'], 'target' => 'target']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/target/photo.png');
    }

    public function testEditingInPlaceDoesNotNeedView(): void
    {
        $this->seed();
        $this->useLibrary(['access' => self::denying(Permission::View, 'hidden')]);
        $original = (string) file_get_contents($this->root . '/hidden/secret.png');

        $response = $this->send(Requests::post('image/edit', ['path' => 'hidden/secret.png', 'rotate' => '90']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $edited = (string) file_get_contents($this->root . '/hidden/secret.png');
        self::assertNotSame($original, $edited);
        self::assertSame([4, 8], array_slice((array) getimagesizefromstring($edited), 0, 2));
    }

    public function testEditingInPlaceStillNeedsItsOwnPermission(): void
    {
        $this->seed();
        $this->useLibrary(['access' => self::denying(Permission::EditImage, 'hidden')]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('image/edit', ['path' => 'hidden/secret.png', 'rotate' => '90']));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame($before, $this->snapshot());
    }
}
