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

use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Yii3\Tests\Support\KeepsUsedFiles;
use Blockberg\Media\Yii3\Tests\Support\Pictures;
use Blockberg\Media\Yii3\Tests\Support\Prefix;
use Blockberg\Media\Yii3\Tests\Support\TestCase;
use Blockberg\Media\Yii3\Tests\Support\YiiApp;
use Nyholm\Psr7\ServerRequest;

/** A floe of the application that is asked before something is changed, through the route of Yii3. */
final class BeforeHooksTest extends TestCase
{
    private function application(): YiiApp
    {
        $app = $this->app(
            ['permission' => 'media', 'options' => ['floes' => [KeepsUsedFiles::class]]],
            [Prefix::class => static fn (): Prefix => new Prefix('Alice')],
        );
        $app->signIn();

        return $app;
    }

    /** @return list<object> the events of the library */
    private static function heard(YiiApp $app): array
    {
        return array_values(array_filter(
            $app->events->getEvents(),
            static fn (object $event): bool => str_starts_with($event::class, 'Blockberg\\Media\\Event\\'),
        ));
    }

    public function testAQuestionReachesTheUserAndConfirmedGoesOn(): void
    {
        $app = $this->application();
        $app->putFile('used.png', Pictures::png());
        $before = $app->tree();

        $asked = $app->postJson('delete', ['paths' => ['used.png'], 'confirmed' => false], $app->token());

        self::assertSame(409, $asked->getStatusCode());
        self::assertSame('needs_confirmation', YiiApp::json($asked)['code']);
        self::assertSame([[
            'text' => 'Alice, trang này đang dùng nó:',
            'lines' => [['text' => 'Trang chủ', 'url' => '/pages/1']],
            'button' => 'Vẫn xoá',
        ]], YiiApp::json($asked)['questions']);
        self::assertSame($before, $app->tree());
        self::assertSame([], self::heard($app));

        $confirmed = $app->postJson('delete', ['paths' => ['used.png'], 'confirmed' => true], $app->token());

        self::assertSame(200, $confirmed->getStatusCode());
        self::assertFileDoesNotExist($app->media() . '/used.png');
        self::assertCount(1, self::heard($app));
        self::assertInstanceOf(ItemDeleted::class, self::heard($app)[0]);
    }

    public function testARefusalReachesTheUserAlsoWhenConfirmed(): void
    {
        $app = $this->application();
        $app->putFile('logo.png', Pictures::png());

        $response = $app->postJson('delete', ['paths' => ['logo.png'], 'confirmed' => true], $app->token());

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['error' => 'Không xoá được logo.', 'code' => 'refused'], YiiApp::json($response));
        self::assertFileExists($app->media() . '/logo.png');
        self::assertSame([], self::heard($app));
    }

    public function testARefusedUploadIsNotStored(): void
    {
        $app = $this->application();

        $response = $app->upload('notes.txt', 'Some notes.', ['folder' => ''], $app->token());

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['error' => 'Chỉ nhận ảnh PNG.', 'code' => 'refused'], YiiApp::json($response));
        self::assertSame([], $app->tree());
        self::assertSame([], self::heard($app));
    }

    public function testConfirmedInTheAddressIsIgnored(): void
    {
        $app = $this->application();
        $app->putFile('used.png', Pictures::png());

        $response = $app->handle((new ServerRequest('POST', YiiApp::PATH, ['X-CSRF-Token' => $app->token()]))
            ->withQueryParams(['r' => 'delete', 'confirmed' => '1'])
            ->withParsedBody(['paths' => ['used.png']]));

        self::assertSame(409, $response->getStatusCode());
        self::assertFileExists($app->media() . '/used.png');
    }
}
