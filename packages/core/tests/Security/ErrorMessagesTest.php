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

namespace Blockberg\Media\Tests\Security;

use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;

/** What an error says is shown to a user: it never gives away where the files are on the server. */
final class ErrorMessagesTest extends MediaTestCase
{
    /** Every way a path of this machine could show: the real folder, the temporary folder and its odd name. */
    private function assertNoPath(string $body): void
    {
        foreach ([$this->base, $this->root, $this->outside, sys_get_temp_dir(), 'bbm-test', '/app/', '/var/', '/tmp'] as $path) {
            self::assertStringNotContainsString($path, $body);
        }
    }

    public function testNoClientErrorMentionsAPath(): void
    {
        $this->seedStandard();
        $this->put('taken.png', Images::png());
        $this->put('pics/secret.txt', 'x');
        $this->put('huge.png', Images::claimingSize('png', 20000, 20000));
        $this->put('broken.png', 'not a picture');
        $this->put('sub/taken.png', Images::png());
        symlink($this->outside, $this->root . '/link');
        $this->useLibrary();

        $responses = [
            'unknown route' => $this->send(Requests::get('nothing')),
            'wrong method' => $this->send(Requests::get('delete')),
            'missing file' => $this->send(Requests::get('download', ['path' => 'missing.png'])),
            'missing folder' => $this->send(Requests::get('items', ['folder' => 'missing'])),
            'a link' => $this->send(Requests::get('download', ['path' => 'link/secret.txt'])),
            'a folder as a file' => $this->send(Requests::get('download', ['path' => 'sub'])),
            'a file as a folder' => $this->send(Requests::get('items', ['folder' => 'cat.png'])),
            'bad path' => $this->send(Requests::get('items', ['folder' => '../..'])),
            'absolute path' => $this->send(Requests::get('download', ['path' => $this->root . '/cat.png'])),
            'too large' => $this->send(Requests::get('thumbnail', ['path' => 'huge.png'])),
            'broken picture' => $this->send(Requests::get('thumbnail', ['path' => 'broken.png'])),
            'broken edit' => $this->send(Requests::post('image/edit', ['path' => 'broken.png', 'rotate' => '90'])),
            'conflict on rename' => $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'taken.png'])),
            'conflict on folder' => $this->send(Requests::post('folder/create', ['folder' => '', 'name' => 'sub'])),
            'conflict on move' => $this->send(Requests::post('move', ['paths' => ['taken.png'], 'target' => 'sub'])),
            'folder into itself' => $this->send(Requests::post('move', ['paths' => ['pics'], 'target' => 'pics'])),
            'file type' => $this->send(Requests::upload('', 'a.php', '<?php')),
            'wrong content' => $this->send(Requests::upload('', 'a.png', 'text')),
            'no token' => $this->send(Requests::valid('delete', null)),
            'invalid json' => $this->send(Requests::rawJson('delete', '{nope')),
            'wrong type' => $this->send(Requests::post('delete', ['paths' => 'cat.png'])),
            'disabled url upload' => $this->send(Requests::post('upload-url', ['folder' => '', 'url' => 'http://example.com/a.png'])),
            'refused url' => $this->send(Requests::post('upload-url', ['folder' => '', 'url' => 'file:///etc/passwd'])),
            'nobody allowed' => (new \Blockberg\Media\MediaLibrary($this->config(['access' => null])))->handle(Requests::get('items', ['folder' => ''])),
        ];

        foreach ($responses as $label => $response) {
            $status = $response->getStatusCode();
            self::assertGreaterThanOrEqual(400, $status, $label);
            self::assertLessThan(500, $status, $label);
            $this->assertNoPath((string) $response->getBody());
            foreach ($response->getHeaders() as $values) {
                $this->assertNoPath(implode(',', $values));
            }
        }
    }

    public function testADamagedDetailsFileIsReportedWithoutAnyServerPath(): void
    {
        $this->put('cat.png', Images::png());
        $this->put('.blockberg/details/.details.json', '{broken');
        $this->useLibrary();

        try {
            $this->send(Requests::get('items', ['folder' => '']));
            self::fail('A damaged details file was ignored.');
        } catch (\Blockberg\Media\Exception\StorageException $error) {
            $this->assertNoPath($error->getMessage());
        }
    }

    public function testErrorsAreJsonWithACodeAndSafeHeaders(): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::get('download', ['path' => 'missing.png']));

        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['error', 'code'], array_keys($this->decode($response)));
    }
}
