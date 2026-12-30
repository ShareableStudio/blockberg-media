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

use Blockberg\Media\Config;
use Blockberg\Media\Yii3\ConfigFactory;
use Blockberg\Media\Yii3\Tests\Support\FixedCsrf;
use Blockberg\Media\Yii3\Tests\Support\Pictures;
use Blockberg\Media\Yii3\Tests\Support\TestCase;
use Blockberg\Media\Yii3\Tests\Support\YiiApp;
use Yiisoft\User\CurrentUser;

final class ReplacingConfigTest extends TestCase
{
    /** The application's own ConfigFactory: a folder for each user, access for any signed-in user. */
    private function appWithAFolderForEachUser(): YiiApp
    {
        return $this->app(['permission' => null], static fn (YiiApp $app): array => [
            ConfigFactory::class => static fn (CurrentUser $user): ConfigFactory => new class ($user, $app->root) implements ConfigFactory {
                public function __construct(
                    private readonly CurrentUser $user,
                    private readonly string $root,
                ) {
                }

                public function create(): Config
                {
                    $user = $this->user;

                    return new Config(
                        folder: $this->root . '/users/' . $user->getId(),
                        url: '/files/' . $user->getId(),
                        access: static fn (): bool => !$user->isGuest(),
                        csrf: new FixedCsrf(),
                    );
                }
            },
        ]);
    }

    public function testUsesTheConfigOfTheApplication(): void
    {
        $app = $this->appWithAFolderForEachUser();
        $app->signIn('7');

        $response = $app->upload('photo.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('/files/7/photo.png', YiiApp::json($response)['url']);
        self::assertFileExists($app->root . '/users/7/photo.png');
    }

    public function testTheTokenComesFromTheConfigOfTheApplication(): void
    {
        $app = $this->appWithAFolderForEachUser();
        $app->signIn('7');

        self::assertSame(FixedCsrf::TOKEN, $app->token());
    }

    public function testTwoUsersInOneProcessEachGetTheirOwnFolder(): void
    {
        $app = $this->appWithAFolderForEachUser();

        $app->signIn('1');
        self::assertSame(200, $app->upload('mine.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN)->getStatusCode());
        $app->signOut();
        $app->signIn('2');
        self::assertSame(200, $app->upload('yours.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN)->getStatusCode());

        $second = YiiApp::json($app->get('items'));
        $app->signOut();
        $app->signIn('1');
        $first = YiiApp::json($app->get('items'));

        self::assertSame(['mine.png'], array_column($first['files'], 'name'));
        self::assertSame(['yours.png'], array_column($second['files'], 'name'));
        self::assertFileDoesNotExist($app->root . '/users/1/yours.png');
        self::assertFileExists($app->root . '/users/2/yours.png');
    }

    public function testTheFirstUserCannotReachTheFileOfTheSecond(): void
    {
        $app = $this->appWithAFolderForEachUser();
        $app->signIn('2');
        self::assertSame(200, $app->upload('secret.png', Pictures::png(), ['folder' => ''], FixedCsrf::TOKEN)->getStatusCode());
        $app->signOut();

        $app->signIn('1');

        self::assertSame(404, $app->get('download', ['path' => 'secret.png'])->getStatusCode());
        self::assertSame(404, $app->postJson('delete', ['paths' => ['secret.png']], FixedCsrf::TOKEN)->getStatusCode());
        self::assertFileExists($app->root . '/users/2/secret.png');
    }

    public function testAGuestOfTheApplicationsConfigIsRefused(): void
    {
        $app = $this->appWithAFolderForEachUser();

        self::assertSame(403, $app->get('config')->getStatusCode());
    }
}
