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

use Blockberg\Media\Laravel\Tests\Support\EnforcedForgeryCheck;
use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\TestCase;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\TrimStrings;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->allowEverything();
        $this->signIn();
    }

    public function testTheApplicationHasTheMiddlewaresOfARealOne(): void
    {
        $kernel = $this->app->make(Kernel::class);

        self::assertTrue($kernel->hasMiddleware(TrimStrings::class));
        self::assertTrue($kernel->hasMiddleware(ConvertEmptyStringsToNull::class));

        // A form field is trimmed before the library reads it.
        $response = $this->call('POST', self::PATH . '?r=folder/create', ['_token' => $this->token(), 'folder' => '', 'name' => '  Spaced  '], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertOk();
        self::assertDirectoryExists($this->media . '/Spaced');
    }

    public function testTheTokenOfConfigIsLaravelsOwnToken(): void
    {
        $token = $this->token();

        self::assertSame($this->app['session.store']->token(), $token);
    }

    public function testTheTokenOfConfigPassesLaravelsOwnCheckAndTheLibraryCheck(): void
    {
        $this->app->bind(PreventRequestForgery::class, EnforcedForgeryCheck::class);

        $response = $this->sendJson('folder/create', ['folder' => '', 'name' => 'made'], $this->token());

        $response->assertOk();
        self::assertDirectoryExists($this->media . '/made');
    }

    public function testLaravelsCheckAloneRefusesAMissingTokenWhenItIsOn(): void
    {
        $this->app->bind(PreventRequestForgery::class, EnforcedForgeryCheck::class);
        $before = $this->tree();

        $this->sendJson('folder/create', ['folder' => '', 'name' => 'made'], null)->assertStatus(419);

        self::assertSame($before, $this->tree());
    }

    public function testLaravelsCheckAloneRefusesAWrongTokenWhenItIsOn(): void
    {
        $this->app->bind(PreventRequestForgery::class, EnforcedForgeryCheck::class);
        $this->token();
        $before = $this->tree();

        $this->sendJson('folder/create', ['folder' => '', 'name' => 'made'], 'wrong')->assertStatus(419);

        self::assertSame($before, $this->tree());
    }

    public function testTheLibraryRefusesAMissingToken(): void
    {
        $this->token();
        $this->putFile('cat.png', Pictures::png());
        $before = $this->tree();

        $writes = [
            $this->sendJson('folder/create', ['folder' => '', 'name' => 'made'], null),
            $this->sendJson('delete', ['paths' => ['cat.png']], null),
            $this->sendJson('rename', ['path' => 'cat.png', 'name' => 'dog.png'], null),
            $this->sendUpload('dog.png', Pictures::png(), ['folder' => ''], null),
        ];

        foreach ($writes as $response) {
            $response->assertForbidden();
            $response->assertJson(['code' => 'csrf']);
        }
        self::assertSame($before, $this->tree());
    }

    public function testTheLibraryRefusesAWrongToken(): void
    {
        $this->token();
        $before = $this->tree();

        $response = $this->sendJson('folder/create', ['folder' => '', 'name' => 'made'], 'not-the-token');

        $response->assertForbidden();
        $response->assertJson(['code' => 'csrf']);
        self::assertSame($before, $this->tree());
    }

    public function testTheLibraryRefusesATokenFromAnotherSession(): void
    {
        $other = $this->token();
        $this->withSession(['_token' => 'a-different-session']);
        $before = $this->tree();

        $response = $this->sendJson('folder/create', ['folder' => '', 'name' => 'made'], $other);

        $response->assertForbidden();
        self::assertSame($before, $this->tree());
    }

    public function testTheLibraryAcceptsTheTokenAsAFormField(): void
    {
        $token = $this->token();

        $response = $this->call('POST', self::PATH . '?r=folder/create', ['_token' => $token, 'folder' => '', 'name' => 'by-form'], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertOk();
        self::assertDirectoryExists($this->media . '/by-form');
    }

    public function testTheLibraryRefusesATokenGivenInTheAddress(): void
    {
        $token = $this->token();
        $before = $this->tree();

        $response = $this->call('POST', self::PATH . '?r=folder/create&_token=' . $token, ['folder' => '', 'name' => 'by-address'], [], [], ['HTTP_ACCEPT' => 'application/json']);

        $response->assertForbidden();
        $response->assertJson(['code' => 'csrf']);
        self::assertSame($before, $this->tree());
    }

    public function testAReadNeedsNoToken(): void
    {
        $this->app->bind(PreventRequestForgery::class, EnforcedForgeryCheck::class);

        $this->read('items')->assertOk();
    }
}
