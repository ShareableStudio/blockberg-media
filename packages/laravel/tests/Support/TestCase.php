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

namespace Blockberg\Media\Laravel\Tests\Support;

use Blockberg\Media\Laravel\MediaServiceProvider;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Testbench;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A real Laravel application (Testbench) with the package's route, a session and a real media folder. */
abstract class TestCase extends Testbench
{
    protected const PATH = '/blockberg-media';

    protected string $media = '';

    /** @var list<string> Folders of an application that was replaced during the test. */
    private array $leftovers = [];

    protected function getPackageProviders($app): array
    {
        return [MediaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->leftovers[] = $this->media;
        $this->media = sys_get_temp_dir() . '/blockberg-media-laravel-' . bin2hex(random_bytes(6));
        mkdir($this->media, 0o777, true);

        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('blockberg-media.folder', $this->media);
        $app['config']->set('blockberg-media.url', '/files');

        // A real application has these two on every request; Testbench's kernel has not.
        $kernel = $app->make(Kernel::class);
        $kernel->pushMiddleware(TrimStrings::class);
        $kernel->pushMiddleware(ConvertEmptyStringsToNull::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach ([...$this->leftovers, $this->media] as $folder) {
            self::remove($folder);
        }
    }

    protected function signIn(int $id = 1): static
    {
        return $this->actingAs(new GenericUser(['id' => $id, 'name' => 'User ' . $id]));
    }

    /** @param array<string, mixed> $query */
    protected function read(string $route, array $query = [], string $path = self::PATH): TestResponse
    {
        return $this->call('GET', $path, ['r' => $route] + $query, [], [], ['HTTP_ACCEPT' => 'application/json']);
    }

    /** @param array<string, mixed> $body */
    protected function sendJson(string $route, array $body, ?string $token, string $path = self::PATH): TestResponse
    {
        return $this->call('POST', $path . '?r=' . $route, [], [], [], $this->postServer($token) + ['CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $fields */
    protected function sendUpload(string $name, string $bytes, array $fields, ?string $token, string $path = self::PATH): TestResponse
    {
        $temporary = tempnam(sys_get_temp_dir(), 'bbm-up-');
        file_put_contents($temporary, $bytes);
        $file = new UploadedFile($temporary, $name, null, null, true);

        return $this->call('POST', $path . '?r=upload', $fields, [], ['file' => $file], $this->postServer($token));
    }

    /** @return array<string, string> */
    private function postServer(?string $token): array
    {
        return ['HTTP_ACCEPT' => 'application/json'] + ($token === null ? [] : ['HTTP_X_CSRF_TOKEN' => $token]);
    }

    /** The token the screens get from "config". */
    protected function token(): string
    {
        $response = $this->read('config');
        $response->assertOk();

        return (string) $response->json('csrfToken');
    }

    protected function allowEverything(): void
    {
        Gate::define('blockberg-media', static fn ($user): bool => true);
    }

    protected function bodyOf(TestResponse $response): string
    {
        return $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
    }

    protected function putFile(string $path, string $bytes): void
    {
        $file = $this->media . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o777, true);
        }
        file_put_contents($file, $bytes);
    }

    /**
     * Every file and folder under the media folder, with a checksum. The ".htaccess" that turns scripts off is
     * left out: the library writes it for the first request that is allowed.
     *
     * @return list<string>
     */
    protected function tree(): array
    {
        $found = [];
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->media, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            if ($item->getFilename() === '.htaccess' && $item->getPath() === $this->media) {
                continue;
            }
            $found[] = substr($item->getPathname(), strlen($this->media) + 1) . ($item->isFile() ? ' ' . md5_file($item->getPathname()) : '');
        }
        sort($found);

        return $found;
    }

    private static function remove(string $folder): void
    {
        if ($folder === '' || !is_dir($folder)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($folder);
    }
}
