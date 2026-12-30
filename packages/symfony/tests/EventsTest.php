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

namespace Blockberg\Media\Symfony\Tests;

use Blockberg\Media\Event\FileUploaded;
use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Event\ItemMoved;
use Blockberg\Media\Symfony\Tests\Support\EventLog;
use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;

final class EventsTest extends TestCase
{
    public function testAnUploadReachesAListenerOfSymfony(): void
    {
        $client = $this->client(['listen' => true]);
        $this->login($client);

        $this->sendUpload($client, 'photo.png', Pictures::png(), ['folder' => ''], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertCount(1, EventLog::$heard);
        self::assertInstanceOf(FileUploaded::class, EventLog::$heard[0]);
        self::assertSame('photo.png', EventLog::$heard[0]->file->path->value);
    }

    public function testARenameReachesAListenerOfSymfony(): void
    {
        $client = $this->client(['listen' => true]);
        $this->login($client);
        $this->putFile('old.png', Pictures::png());

        $this->sendJson($client, 'rename', ['path' => 'old.png', 'name' => 'new.png'], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertCount(1, EventLog::$heard);
        self::assertInstanceOf(ItemMoved::class, EventLog::$heard[0]);
        self::assertSame('old.png', (string) EventLog::$heard[0]->from);
        self::assertSame('new.png', (string) EventLog::$heard[0]->to);
    }

    public function testADeleteReachesAListenerOfSymfony(): void
    {
        $client = $this->client(['listen' => true]);
        $this->login($client);
        $this->putFile('gone.png', Pictures::png());

        $this->sendJson($client, 'delete', ['paths' => ['gone.png']], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertCount(1, EventLog::$heard);
        self::assertInstanceOf(ItemDeleted::class, EventLog::$heard[0]);
        self::assertSame('gone.png', (string) EventLog::$heard[0]->path);
    }

    public function testARefusedRequestSendsNoEvent(): void
    {
        $client = $this->client(['listen' => true, 'deniedPermissions' => ['Delete']]);
        $this->login($client);
        $this->putFile('stays.png', Pictures::png());

        $this->sendJson($client, 'delete', ['paths' => ['stays.png']], $this->token($client));

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], EventLog::$heard);
        self::assertFileExists($this->media() . '/stays.png');
    }
}
