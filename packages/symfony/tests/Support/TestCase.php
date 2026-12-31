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

namespace Blockberg\Media\Symfony\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * A real Symfony kernel (TestKernel) driven by KernelBrowser, with a real media folder.
 *
 * @phpstan-import-type Settings from TestKernel
 */
abstract class TestCase extends WebTestCase
{
    protected const PATH = '/blockberg-media';

    protected string $root = '';

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel($options['settings']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/blockberg-media-symfony-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/media', 0o777, true);
        MediaVoter::$asked = [];
        EventLog::$heard = [];
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::remove($this->root);
    }

    protected function media(): string
    {
        return $this->root . '/media';
    }

    /** @param array<string, mixed> $settings Anything of TestKernel's settings to change. */
    protected function client(array $settings = []): KernelBrowser
    {
        return static::createClient(['settings' => $settings + [
            'folder' => $this->root,
            'url' => '/files',
            'access' => MediaVoter::ATTRIBUTE,
            'options' => [],
            'deniedPermissions' => [],
            'deniedFolders' => [],
            'listen' => false,
            'userFolders' => false,
            'protect' => false,
            'prefix' => '',
            'floes' => [],
            'resize' => null,
            'keepsUsedFiles' => false,
        ]]);
    }

    protected function login(KernelBrowser $client, string $name = 'alice'): void
    {
        $client->loginUser(new InMemoryUser($name, 'x', ['ROLE_EDITOR']), 'main');
    }

    /** @param array<string, string> $query */
    protected function read(KernelBrowser $client, string $route, array $query = [], string $path = self::PATH): void
    {
        $client->request('GET', $path, ['r' => $route] + $query, [], ['HTTP_ACCEPT' => 'application/json']);
    }

    /** @param array<string, mixed> $body */
    protected function sendJson(KernelBrowser $client, string $route, array $body, ?string $token, string $path = self::PATH): void
    {
        $client->request('POST', $path . '?r=' . $route, [], [], $this->postServer($token) + ['CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $fields */
    protected function sendUpload(KernelBrowser $client, string $name, string $bytes, array $fields, ?string $token, string $path = self::PATH): void
    {
        $temporary = tempnam(sys_get_temp_dir(), 'bbm-up-');
        file_put_contents($temporary, $bytes);

        $client->request('POST', $path . '?r=upload', $fields, ['file' => new UploadedFile($temporary, $name, null, null, true)], $this->postServer($token));
    }

    /** @return array<string, string> */
    private function postServer(?string $token): array
    {
        return ['HTTP_ACCEPT' => 'application/json'] + ($token === null ? [] : ['HTTP_X_CSRF_TOKEN' => $token]);
    }

    /** The token the screens get from "config". */
    protected function token(KernelBrowser $client): string
    {
        $this->read($client, 'config');
        self::assertResponseIsSuccessful();

        return (string) $this->json($client)['csrfToken'];
    }

    /** The token of the framework for the library, as a page of the application with a form would get it. */
    protected function tokenFromTheApplication(KernelBrowser $client): string
    {
        $client->request('GET', '/test-token');

        return (string) $client->getResponse()->getContent();
    }

    /** @return array<string, mixed> */
    protected function json(KernelBrowser $client): array
    {
        return json_decode($client->getInternalResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** The body as the browser received it: a streamed response was already sent into it. */
    protected function body(KernelBrowser $client): string
    {
        return (string) $client->getInternalResponse()->getContent();
    }

    protected function putFile(string $path, string $bytes): void
    {
        $file = $this->media() . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o777, true);
        }
        file_put_contents($file, $bytes);
    }

    /**
     * Every file and folder under the media folder, with a checksum. The ".htaccess" that turns scripts off is left
     * out: the library writes it for the first request that is allowed.
     *
     * @return list<string>
     */
    protected function tree(string $folder = ''): array
    {
        $folder = $folder === '' ? $this->media() : $folder;
        $found = [];
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            if ($item->getFilename() === '.htaccess' && $item->getPath() === $folder) {
                continue;
            }
            $found[] = substr($item->getPathname(), strlen($folder) + 1) . ($item->isFile() ? ' ' . md5_file($item->getPathname()) : '');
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
