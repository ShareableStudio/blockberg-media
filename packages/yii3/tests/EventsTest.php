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

namespace Blockberg\Media\Yii3\Tests;

use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Event\ItemMoved;
use Blockberg\Media\Yii3\Tests\Support\Pictures;
use Blockberg\Media\Yii3\Tests\Support\TestCase;
use Blockberg\Media\Yii3\Tests\Support\YiiApp;

final class EventsTest extends TestCase
{
    /** @return list<object> */
    private static function heard(YiiApp $app): array
    {
        return array_values(array_filter(
            $app->events->getEvents(),
            static fn (object $event): bool => str_starts_with($event::class, 'Blockberg\\Media\\Event\\'),
        ));
    }

    public function testAnUploadReachesTheEventDispatcherOfTheApplication(): void
    {
        $app = $this->app();
        $app->signIn();

        $app->upload('photo.png', Pictures::png(), ['folder' => ''], $app->token());

        $heard = self::heard($app);
        self::assertCount(1, $heard);
        self::assertInstanceOf(FileUploaded::class, $heard[0]);
        self::assertSame('photo.png', $heard[0]->file->path->value);
    }

    public function testARenameReachesTheEventDispatcherOfTheApplication(): void
    {
        $app = $this->app();
        $app->signIn();
        $app->putFile('old.png', Pictures::png());

        $app->postJson('rename', ['path' => 'old.png', 'name' => 'new.png'], $app->token());

        $heard = self::heard($app);
        self::assertCount(1, $heard);
        self::assertInstanceOf(ItemMoved::class, $heard[0]);
        self::assertSame('old.png', (string) $heard[0]->from);
        self::assertSame('new.png', (string) $heard[0]->to);
    }

    public function testADeleteReachesTheEventDispatcherOfTheApplication(): void
    {
        $app = $this->app();
        $app->signIn();
        $app->putFile('gone.png', Pictures::png());

        $app->postJson('delete', ['paths' => ['gone.png']], $app->token());

        $heard = self::heard($app);
        self::assertCount(1, $heard);
        self::assertInstanceOf(ItemDeleted::class, $heard[0]);
        self::assertSame('gone.png', (string) $heard[0]->path);
    }

    public function testARefusedRequestSendsNoEvent(): void
    {
        $app = $this->app(rule: static fn (string $permission, array $parameters): bool => $parameters['permission']->name !== 'Delete');
        $app->signIn();
        $app->putFile('stays.png', Pictures::png());

        $response = $app->postJson('delete', ['paths' => ['stays.png']], $app->token());

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([], self::heard($app));
        self::assertFileExists($app->media() . '/stays.png');
    }
}
