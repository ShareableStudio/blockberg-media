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

namespace Blockberg\Media\Tests\Support;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Config;
use Blockberg\Media\Details\JsonDetailsStore;
use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\Thumbnails;
use Blockberg\Media\Library\Services;
use Blockberg\Media\MediaLibrary;
use Blockberg\Media\Security\FileTypeGuard;
use Blockberg\Media\Security\HttpFetcher;
use Blockberg\Media\Security\UrlDownload;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\PrivateFiles;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A real temporary folder for each test, removed afterwards, with a media folder in it and a folder "outside" that
 * the library must never touch.
 */
abstract class MediaTestCase extends TestCase
{
    protected string $base;

    /** The media folder. */
    protected string $root;

    /** Beside the media folder: what a symbolic link or a path trick would aim at. */
    protected string $outside;

    private ?MediaLibrary $library = null;

    protected function setUp(): void
    {
        $parent = $this->parentFolder();
        if (!is_dir($parent)) {
            mkdir($parent, 0o755, true);
        }
        $this->base = realpath($parent) . '/bbm-test-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/media', 0o755, true);
        mkdir($this->base . '/outside', 0o755, true);
        $this->root = $this->base . '/media';
        $this->outside = $this->base . '/outside';
    }

    /** Where the folder of a test is made: the temporary folder of the system, unless a test needs another disk. */
    protected function parentFolder(): string
    {
        return sys_get_temp_dir();
    }

    protected function tearDown(): void
    {
        $this->remove($this->base);
    }

    /** Settings for tests: everything is allowed and the token is fixed, unless the test says otherwise. */
    protected function config(array $options = []): Config
    {
        return new Config(...array_merge([
            'folder' => $this->root,
            'url' => '/uploads',
            'access' => static fn (): bool => true,
            'csrf' => new ArrayCsrf(),
        ], $options));
    }

    protected function useLibrary(array $options = []): MediaLibrary
    {
        return $this->library = new MediaLibrary($this->config($options));
    }

    protected function send(ServerRequestInterface $request): ResponseInterface
    {
        return ($this->library ?? $this->useLibrary())->handle($request);
    }

    protected function decode(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        self::assertIsArray($data, 'The body is not JSON: ' . $body);

        return $data;
    }

    protected function assertError(ResponseInterface $response, int $status, string $code): void
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($code, $this->decode($response)['code']);
    }

    /** Services as MediaLibrary builds them, with the network replaced. */
    protected function services(array $options = [], ?HttpFetcher $fetcher = null, ?UrlGuard $guard = null): Services
    {
        $config = $this->config($options);
        $files = new PrivateFiles($config->dataFolder);
        $images = $config->images ?? new GdDriver();

        return new Services(
            $config,
            $config->storage ?? new LocalStorage($config->folder),
            $config->details ?? new JsonDetailsStore($files),
            new FileTypeGuard($config->extensions, $config->allowSvg, $config->maxPixels, $config->moreTypes),
            new UrlDownload($guard ?? new UrlGuard(), $fetcher ?? new FakeFetcher()),
            $images,
            new Thumbnails($files, $images),
            $config->access,
        );
    }

    /** A cat.png in the media folder and an empty folder "sub". */
    protected function seedStandard(): void
    {
        $this->put('cat.png', Images::png(8, 8));
        mkdir($this->root . '/sub');
    }

    protected function put(string $relative, string $content, ?string $base = null): void
    {
        $file = ($base ?? $this->root) . '/' . $relative;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o755, true);
        }
        file_put_contents($file, $content);
    }

    /**
     * Every file, folder and link below a folder, with a fingerprint of what it holds. The `.htaccess` the media
     * folder gets on the first allowed request is left out: tests of "nothing was written" are about uploads.
     */
    protected function snapshot(?string $folder = null): array
    {
        $folder ??= $this->base;
        $found = [];
        $walk = function (string $directory) use (&$walk, &$found, $folder): void {
            foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $name) {
                $path = $directory . '/' . $name;
                if ($path === $this->root . '/.htaccess') {
                    continue;
                }
                $key = substr($path, strlen($folder) + 1);
                if (is_link($path)) {
                    $found[$key] = 'link:' . readlink($path);
                } elseif (is_dir($path)) {
                    $found[$key] = 'dir';
                    $walk($path);
                } else {
                    $found[$key] = sha1((string) file_get_contents($path));
                }
            }
        };
        $walk($folder);
        ksort($found);

        return $found;
    }

    /** Access that allows everything except the permission and path prefixes given. */
    protected static function denying(Permission $permission, string ...$prefixes): \Closure
    {
        return static function (Permission $asked, $path) use ($permission, $prefixes): bool {
            if ($asked !== $permission) {
                return true;
            }
            foreach ($prefixes as $prefix) {
                if ($path->value === $prefix || str_starts_with($path->value, $prefix . '/')) {
                    return false;
                }
            }

            return true;
        };
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (is_dir($path)) {
            @chmod($path, 0o755);
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
                $this->remove($path . '/' . $name);
            }
            @rmdir($path);
        }
    }
}
