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

namespace Blockberg\Media\Laravel\Tests;

use Blockberg\Media\Config;
use Blockberg\Media\Laravel\Tests\Support\FixedCsrf;
use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\TestCase;
use Illuminate\Support\Facades\Auth;

final class ReplacingConfigTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The application's own Config: a folder for each user, access for any signed-in user.
        $this->app->bind(Config::class, fn (): Config => new Config(
            folder: $this->media . '/user-' . Auth::id(),
            url: '/files/user-' . Auth::id(),
            access: static fn (): bool => Auth::check(),
            csrf: new FixedCsrf(),
        ));
    }

    public function testUsesTheConfigOfTheApplication(): void
    {
        $response = $this->signIn(7)->sendUpload('photo.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN);

        $response->assertOk();
        self::assertSame('/files/user-7/photo.png', $response->json('url'));
        self::assertFileExists($this->media . '/user-7/photo.png');
    }

    public function testTwoUsersInOneProcessEachGetTheirOwnFolder(): void
    {
        $this->signIn(1)->sendUpload('mine.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN)->assertOk();
        $this->signIn(2)->sendUpload('yours.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN)->assertOk();

        $first = $this->signIn(1)->read('items');
        $second = $this->signIn(2)->read('items');

        self::assertSame(['mine.png'], array_column($first->json('files'), 'name'));
        self::assertSame(['yours.png'], array_column($second->json('files'), 'name'));
        self::assertFileExists($this->media . '/user-1/mine.png');
        self::assertFileDoesNotExist($this->media . '/user-1/yours.png');
        self::assertFileExists($this->media . '/user-2/yours.png');
    }

    public function testTheFirstUserCannotReachTheFileOfTheSecond(): void
    {
        $this->signIn(2)->sendUpload('secret.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN)->assertOk();

        $this->signIn(1)->read('download', ['path' => 'secret.png'])->assertNotFound();
        $this->signIn(1)->sendJson('delete', ['paths' => ['secret.png']], FixedCsrf::TOKEN)->assertNotFound();

        self::assertFileExists($this->media . '/user-2/secret.png');
    }

    public function testTheTokenComesFromTheConfigOfTheApplication(): void
    {
        $response = $this->signIn(1)->read('config');

        self::assertSame(FixedCsrf::TOKEN, $response->json('csrfToken'));
    }
}
