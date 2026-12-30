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
use Blockberg\Media\Event\ItemMoved;
use Blockberg\Media\Laravel\Tests\Support\Pictures;
use Blockberg\Media\Laravel\Tests\Support\TestCase;

final class EventsTest extends TestCase
{
    /** @var list<object> */
    private array $heard = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowEverything();
        $this->signIn();
        foreach ([FileUploaded::class, ItemMoved::class, ItemDeleted::class] as $event) {
            $this->app['events']->listen($event, function (object $heard): void {
                $this->heard[] = $heard;
            });
        }
    }

    public function testAnUploadReachesAListenerOfLaravel(): void
    {
        $this->sendUpload('photo.png', Pictures::png(), ['folder' => ''], $this->token())->assertOk();

        self::assertCount(1, $this->heard);
        self::assertInstanceOf(FileUploaded::class, $this->heard[0]);
        self::assertSame('photo.png', $this->heard[0]->file->path->value);
    }

    public function testARenameReachesAListenerOfLaravel(): void
    {
        $this->putFile('old.png', Pictures::png());

        $this->sendJson('rename', ['path' => 'old.png', 'name' => 'new.png'], $this->token())->assertOk();

        self::assertCount(1, $this->heard);
        self::assertInstanceOf(ItemMoved::class, $this->heard[0]);
        self::assertSame('old.png', (string) $this->heard[0]->from);
        self::assertSame('new.png', (string) $this->heard[0]->to);
        self::assertFalse($this->heard[0]->isFolder);
    }

    public function testADeleteReachesAListenerOfLaravel(): void
    {
        $this->putFile('gone.png', Pictures::png());

        $this->sendJson('delete', ['paths' => ['gone.png']], $this->token())->assertOk();

        self::assertCount(1, $this->heard);
        self::assertInstanceOf(ItemDeleted::class, $this->heard[0]);
        self::assertSame('gone.png', (string) $this->heard[0]->path);
    }

    public function testARefusedRequestSendsNoEvent(): void
    {
        $this->putFile('stays.png', Pictures::png());

        $this->sendJson('delete', ['paths' => ['stays.png']], 'wrong')->assertForbidden();

        self::assertSame([], $this->heard);
    }
}
