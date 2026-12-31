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

use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Laravel\Tests\Support\KeepsUsedFiles;
use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\Prefix;
use Blockberg\Media\Laravel\Tests\Support\TestCase;
use Illuminate\Support\Facades\Event;

/** A floe of the application that is asked before something is changed, through the route of Laravel. */
final class BeforeHooksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->allowEverything();
        $this->signIn();
        $this->app->instance(Prefix::class, new Prefix('Alice'));
        $this->app['config']->set('blockberg-media.options', ['floes' => [KeepsUsedFiles::class]]);
        Event::fake([FileUploaded::class, ItemDeleted::class]);
    }

    public function testAQuestionReachesTheUserAndConfirmedGoesOn(): void
    {
        $this->putFile('used.png', Pictures::png());
        $before = $this->tree();

        $asked = $this->sendJson('delete', ['paths' => ['used.png'], 'confirmed' => false], $this->token());

        $asked->assertStatus(409);
        self::assertSame('needs_confirmation', $asked->json('code'));
        self::assertSame([[
            'text' => 'Alice, trang này đang dùng nó:',
            'lines' => [['text' => 'Trang chủ', 'url' => '/pages/1']],
            'button' => 'Vẫn xoá',
        ]], $asked->json('questions'));
        self::assertSame($before, $this->tree());
        Event::assertNotDispatched(ItemDeleted::class);

        $this->sendJson('delete', ['paths' => ['used.png'], 'confirmed' => true], $this->token())->assertOk();

        self::assertFileDoesNotExist($this->media . '/used.png');
        Event::assertDispatchedTimes(ItemDeleted::class, 1);
    }

    public function testARefusalReachesTheUserAlsoWhenConfirmed(): void
    {
        $this->putFile('logo.png', Pictures::png());

        $response = $this->sendJson('delete', ['paths' => ['logo.png'], 'confirmed' => true], $this->token());

        $response->assertStatus(409)->assertExactJson(['error' => 'Không xoá được logo.', 'code' => 'refused']);
        self::assertFileExists($this->media . '/logo.png');
        Event::assertNotDispatched(ItemDeleted::class);
    }

    public function testARefusedUploadIsNotStored(): void
    {
        $response = $this->sendUpload('notes.txt', 'Some notes.', ['folder' => ''], $this->token());

        $response->assertStatus(409)->assertExactJson(['error' => 'Chỉ nhận ảnh PNG.', 'code' => 'refused']);
        self::assertSame([], $this->tree());
        Event::assertNotDispatched(FileUploaded::class);
    }

    public function testConfirmedInTheAddressIsIgnored(): void
    {
        $this->putFile('used.png', Pictures::png());

        $this->sendJson('delete&confirmed=1', ['paths' => ['used.png']], $this->token())->assertStatus(409);

        self::assertFileExists($this->media . '/used.png');
    }
}
