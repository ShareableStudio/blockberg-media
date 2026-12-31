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

use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Symfony\Tests\Support\EventLog;
use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** An autoconfigured service that is asked before something is changed, through the route of Symfony. */
final class BeforeHooksTest extends TestCase
{
    private function application(): KernelBrowser
    {
        $client = $this->client(['keepsUsedFiles' => true, 'listen' => true]);
        $this->login($client);

        return $client;
    }

    public function testAQuestionReachesTheUserAndConfirmedGoesOn(): void
    {
        $client = $this->application();
        $this->putFile('used.png', Pictures::png());
        $before = $this->tree();

        $this->sendJson($client, 'delete', ['paths' => ['used.png'], 'confirmed' => false], $this->token($client));

        self::assertResponseStatusCodeSame(409);
        self::assertSame('needs_confirmation', $this->json($client)['code']);
        self::assertSame([[
            'text' => 'alice, trang này đang dùng nó:',
            'lines' => [['text' => 'Trang chủ', 'url' => '/pages/1']],
            'button' => 'Vẫn xoá',
        ]], $this->json($client)['questions']);
        self::assertSame($before, $this->tree());
        self::assertSame([], EventLog::$heard);

        $this->sendJson($client, 'delete', ['paths' => ['used.png'], 'confirmed' => true], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertFileDoesNotExist($this->media() . '/used.png');
        self::assertCount(1, EventLog::$heard);
        self::assertInstanceOf(ItemDeleted::class, EventLog::$heard[0]);
    }

    public function testARefusalReachesTheUserAlsoWhenConfirmed(): void
    {
        $client = $this->application();
        $this->putFile('logo.png', Pictures::png());

        $this->sendJson($client, 'delete', ['paths' => ['logo.png'], 'confirmed' => true], $this->token($client));

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'Không xoá được logo.', 'code' => 'refused'], $this->json($client));
        self::assertFileExists($this->media() . '/logo.png');
        self::assertSame([], EventLog::$heard);
    }

    public function testARefusedUploadIsNotStored(): void
    {
        $client = $this->application();

        $this->sendUpload($client, 'notes.txt', 'Some notes.', ['folder' => ''], $this->token($client));

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'Chỉ nhận ảnh PNG.', 'code' => 'refused'], $this->json($client));
        self::assertSame([], $this->tree());
        self::assertSame([], EventLog::$heard);
    }

    public function testConfirmedInTheAddressIsIgnored(): void
    {
        $client = $this->application();
        $this->putFile('used.png', Pictures::png());

        $this->sendJson($client, 'delete&confirmed=1', ['paths' => ['used.png']], $this->token($client));

        self::assertResponseStatusCodeSame(409);
        self::assertFileExists($this->media() . '/used.png');
    }
}
