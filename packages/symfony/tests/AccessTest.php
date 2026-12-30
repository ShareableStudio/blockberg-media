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

use Blockberg\Media\Symfony\Tests\Support\MediaVoter;
use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccessTest extends TestCase
{
    private const NOT_CONFIGURED = 'Nobody may use this library yet. Give Config an access function that says who: access: fn () => isset($_SESSION[\'user_id\'])';

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function readRoutes(): iterable
    {
        yield 'config' => ['config', []];
        yield 'items' => ['items', ['folder' => '']];
        yield 'folders' => ['folders', ['folder' => '']];
        yield 'thumbnail' => ['thumbnail', ['path' => 'cat.jpg']];
        yield 'download' => ['download', ['path' => 'cat.jpg']];
    }

    #[DataProvider('readRoutes')]
    public function testRefusesEveryReadBeforeAccessIsConfigured(string $route, array $query): void
    {
        $client = $this->client(['access' => null]);
        $this->login($client);
        $this->putFile('cat.jpg', Pictures::jpeg());
        $before = $this->tree();

        $this->read($client, $route, $query);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => self::NOT_CONFIGURED, 'code' => 'access_denied'], $this->json($client));
        self::assertSame($before, $this->tree());
    }

    public function testRefusesEveryWriteBeforeAccessIsConfigured(): void
    {
        $client = $this->client(['access' => null]);
        $this->login($client);
        $this->putFile('cat.jpg', Pictures::jpeg());
        $before = $this->tree();
        $token = $this->tokenFromTheApplication($client);
        $writes = [
            'upload' => fn () => $this->sendUpload($client, 'dog.jpg', Pictures::jpeg(), ['folder' => ''], $token),
            'folder/create' => fn () => $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'new'], $token),
            'rename' => fn () => $this->sendJson($client, 'rename', ['path' => 'cat.jpg', 'name' => 'dog.jpg'], $token),
            'delete' => fn () => $this->sendJson($client, 'delete', ['paths' => ['cat.jpg']], $token),
        ];

        foreach ($writes as $route => $send) {
            $send();

            self::assertResponseStatusCodeSame(403, $route);
            self::assertSame(self::NOT_CONFIGURED, $this->json($client)['error'], $route);
            self::assertSame($before, $this->tree(), $route . ' wrote something');
        }
    }

    public function testRefusesAWriteWithAValidTokenAndTheMessageOfTheCore(): void
    {
        $client = $this->client(['access' => null]);
        $this->login($client);
        $before = $this->tree();
        $token = $this->tokenFromTheApplication($client);

        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'new'], $token);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => self::NOT_CONFIGURED, 'code' => 'access_denied'], $this->json($client));
        self::assertSame($before, $this->tree());
    }

    public function testRefusesAGuest(): void
    {
        $client = $this->client();
        $this->putFile('cat.jpg', Pictures::jpeg());

        $this->read($client, 'items');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('access_denied', $this->json($client)['code']);
        self::assertFileDoesNotExist($this->media() . '/.htaccess', 'A refused guest made the library write in the media folder.');
    }

    public function testRefusesAGuestAtTheFirewall(): void
    {
        $client = $this->client(['protect' => true]);

        $this->read($client, 'config');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAsksTheVoterWithThePermissionAndThePath(): void
    {
        $client = $this->client();
        $this->login($client);
        $this->putFile('images/cat.jpg', Pictures::jpeg());

        $this->read($client, 'items', ['folder' => 'images']);
        self::assertResponseIsSuccessful();
        self::assertContains(['View', 'images'], MediaVoter::$asked);

        $token = $this->token($client);
        MediaVoter::$asked = [];
        $this->sendJson($client, 'folder/create', ['folder' => 'images', 'name' => 'new'], $token);
        self::assertResponseIsSuccessful();
        self::assertContains(['CreateFolder', 'images'], MediaVoter::$asked);
        self::assertContains(['CreateFolder', 'images/new'], MediaVoter::$asked);

        MediaVoter::$asked = [];
        $this->sendJson($client, 'delete', ['paths' => ['images/cat.jpg']], $token);
        self::assertResponseIsSuccessful();
        self::assertSame([['Delete', 'images/cat.jpg']], MediaVoter::$asked);
    }

    public function testMayAllowViewingAndRefuseDeleting(): void
    {
        $client = $this->client(['deniedPermissions' => ['Delete']]);
        $this->login($client);
        $this->putFile('cat.jpg', Pictures::jpeg());
        $before = $this->tree();
        $token = $this->token($client);

        $this->read($client, 'items');
        self::assertResponseIsSuccessful();
        $this->sendJson($client, 'delete', ['paths' => ['cat.jpg']], $token);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'You are not allowed to do this.', 'code' => 'access_denied'], $this->json($client));
        self::assertSame($before, $this->tree());
    }

    public function testMayRefuseOneFolder(): void
    {
        $client = $this->client(['deniedFolders' => ['private']]);
        $this->login($client);
        $this->putFile('public/a.jpg', Pictures::jpeg());
        $this->putFile('private/b.jpg', Pictures::jpeg());

        $this->read($client, 'items', ['folder' => 'public']);
        self::assertResponseIsSuccessful();
        $this->read($client, 'items', ['folder' => 'private']);
        self::assertResponseStatusCodeSame(403);
        $this->read($client, 'download', ['path' => 'private/b.jpg']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testRefusesTheAppPageBeforeAccessIsConfiguredWithoutLosingItsHeaders(): void
    {
        $client = $this->client(['access' => null]);
        $this->login($client);

        $client->request('GET', self::PATH, ['r' => 'app']);

        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=utf-8');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString("default-src 'none'", (string) $client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertStringContainsString('Nobody may use this library yet.', (string) $client->getResponse()->getContent());
    }
}
