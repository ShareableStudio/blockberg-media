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

use Blockberg\Media\Symfony\Tests\Support\FixedCsrf;
use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;

final class ReplacingConfigTest extends TestCase
{
    public function testUsesTheConfigOfTheApplication(): void
    {
        $client = $this->client(['userFolders' => true, 'access' => null]);
        $this->login($client, 'alice');

        $this->sendUpload($client, 'photo.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN);

        self::assertResponseIsSuccessful();
        self::assertSame('/files/alice/photo.png', $this->json($client)['url']);
        self::assertFileExists($this->root . '/users/alice/photo.png');
    }

    public function testTwoUsersInOneProcessEachGetTheirOwnFolder(): void
    {
        $client = $this->client(['userFolders' => true, 'access' => null]);
        // Without a reboot, one container serves both, as a worker does.
        $client->disableReboot();

        $this->login($client, 'alice');
        $this->sendUpload($client, 'mine.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN);
        self::assertResponseIsSuccessful();
        $this->login($client, 'bob');
        $this->sendUpload($client, 'yours.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN);
        self::assertResponseIsSuccessful();

        $this->login($client, 'alice');
        $this->read($client, 'items');
        self::assertSame(['mine.png'], array_column($this->json($client)['files'], 'name'));
        $this->login($client, 'bob');
        $this->read($client, 'items');
        self::assertSame(['yours.png'], array_column($this->json($client)['files'], 'name'));
        self::assertFileDoesNotExist($this->root . '/users/alice/yours.png');
        self::assertFileExists($this->root . '/users/bob/yours.png');
    }

    public function testTheFirstUserCannotReachTheFileOfTheSecond(): void
    {
        $client = $this->client(['userFolders' => true, 'access' => null]);
        $this->login($client, 'bob');
        $this->sendUpload($client, 'secret.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN);
        self::assertResponseIsSuccessful();

        $this->login($client, 'alice');
        $this->read($client, 'download', ['path' => 'secret.png']);
        self::assertResponseStatusCodeSame(404);
        $this->sendJson($client, 'delete', ['paths' => ['secret.png']], FixedCsrf::TOKEN);
        self::assertResponseStatusCodeSame(404);

        self::assertFileExists($this->root . '/users/bob/secret.png');
    }

    public function testTheTokenComesFromTheConfigOfTheApplication(): void
    {
        $client = $this->client(['userFolders' => true, 'access' => null]);
        $this->login($client, 'alice');

        $this->read($client, 'config');

        self::assertSame(FixedCsrf::TOKEN, $this->json($client)['csrfToken']);
    }
}
