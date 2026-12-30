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

use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;

final class CsrfTest extends TestCase
{
    public function testATokenMadeByTheFrameworksTokenManagerIsAccepted(): void
    {
        $client = $this->client();
        $this->login($client);

        // What a form of the application would hold, made for the id the library uses.
        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'made'], $this->tokenFromTheApplication($client));

        self::assertResponseIsSuccessful();
        self::assertDirectoryExists($this->media() . '/made');
    }

    public function testTheTokenOfConfigWorksInTheHeader(): void
    {
        $client = $this->client();
        $this->login($client);

        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'made'], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertDirectoryExists($this->media() . '/made');
    }

    public function testTheTokenOfConfigWorksAsAFormField(): void
    {
        $client = $this->client();
        $this->login($client);
        $token = $this->token($client);

        $client->request('POST', self::PATH . '?r=folder/create', ['_token' => $token, 'folder' => '', 'name' => 'by-form'], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        self::assertDirectoryExists($this->media() . '/by-form');
    }

    public function testRefusesAMissingToken(): void
    {
        $client = $this->client();
        $this->login($client);
        $this->token($client);
        $this->putFile('cat.png', Pictures::png());
        $before = $this->tree();

        $sends = [
            fn () => $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'made'], null),
            fn () => $this->sendJson($client, 'delete', ['paths' => ['cat.png']], null),
            fn () => $this->sendJson($client, 'rename', ['path' => 'cat.png', 'name' => 'dog.png'], null),
            fn () => $this->sendUpload($client, 'dog.png', Pictures::png(), ['folder' => ''], null),
        ];

        foreach ($sends as $send) {
            $send();
            self::assertResponseStatusCodeSame(403);
            self::assertSame('csrf', $this->json($client)['code']);
        }
        self::assertSame($before, $this->tree());
    }

    public function testRefusesAWrongToken(): void
    {
        $client = $this->client();
        $this->login($client);
        $this->token($client);
        $before = $this->tree();

        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'made'], 'not-the-token');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf', $this->json($client)['code']);
        self::assertSame($before, $this->tree());
    }

    public function testRefusesATokenOfAnotherSession(): void
    {
        $other = $this->client();
        $this->login($other, 'bob');
        $foreign = $this->token($other);
        static::ensureKernelShutdown();

        $client = $this->client();
        $this->login($client);
        $this->token($client);
        $before = $this->tree();

        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'made'], $foreign);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($before, $this->tree());
    }

    public function testRefusesATokenGivenInTheAddress(): void
    {
        $client = $this->client();
        $this->login($client);
        $token = $this->token($client);
        $before = $this->tree();

        $client->request('POST', self::PATH . '?r=folder/create&_token=' . $token, ['folder' => '', 'name' => 'by-address'], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('csrf', $this->json($client)['code']);
        self::assertSame($before, $this->tree());
    }
}
