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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PHP lets one request at a time use a session. run() closes it once the permission was checked, so that the
 * thumbnails of a folder are made side by side. These tests use a real web server (php -S) and real sessions.
 */
final class SessionReleaseTest extends MediaTestCase
{
    private const NONE = 1;
    private const ACTIVE = 2;

    /** @var resource|null */
    private $server = null;
    private int $port = 0;
    private string $sessions;
    private string $log;
    private string $cookie = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('curl_init')) {
            self::markTestSkipped('The curl extension is needed to talk to the test server.');
        }
        $this->sessions = $this->base . '/sessions';
        mkdir($this->sessions);
        $this->log = $this->base . '/facts.log';
        touch($this->log);
        $this->put('cat.png', Images::png(8, 8));
        $this->put('dog.png', Images::png(9, 9));

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $this->server = proc_open(
            ['env', 'PHP_CLI_SERVER_WORKERS=8', PHP_BINARY, '-d', 'session.save_path=' . $this->sessions, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'html_errors=0',
                '-S', '127.0.0.1:' . $this->port, dirname(__DIR__) . '/Support/session-site.php'],
            [['pipe', 'r'], ['file', $this->base . '/server.out', 'w'], ['file', $this->base . '/server.out', 'a']],
            $pipes,
        );
        for ($try = 0; $try < 100; $try++) {
            if (@fsockopen('127.0.0.1', $this->port) !== false) {
                break;
            }
            usleep(50_000);
        }
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        parent::tearDown();
    }

    private function url(string $route, array $query = []): string
    {
        return 'http://127.0.0.1:' . $this->port . '/?' . http_build_query(['r' => $route, 'dir' => $this->root, 'log' => $this->log] + $query);
    }

    private function curl(string $url, ?array $post = null, array $headers = []): \CurlHandle
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIE => $this->cookie,
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
        ]);
        if ($post !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($post));
        }

        return $handle;
    }

    /** @return array{int, string} status and body; remembers the session cookie */
    private function call(string $url, ?array $post = null, array $headers = []): array
    {
        $handle = $this->curl($url, $post, $headers);
        $raw = (string) curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $body = substr($raw, (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE));
        if (preg_match('/^Set-Cookie: (PHPSESSID=[^;]+)/mi', $raw, $found) === 1) {
            $this->cookie = $found[1];
        }

        return [$status, $body];
    }

    private function signIn(): void
    {
        $this->call($this->url('items', ['login' => '1']));
        $this->truncate();
    }

    private function truncate(): void
    {
        file_put_contents($this->log, '');
    }

    /** @return list<string> */
    private function facts(): array
    {
        return array_values(array_filter(explode("\n", (string) file_get_contents($this->log))));
    }

    private function sessionAtTheEnd(string $route): int
    {
        // The server writes this line when it is done, which can be a moment after the client has the answer.
        for ($try = 0; $try < 100; $try++) {
            $ends = array_filter($this->facts(), static fn (string $line): bool => str_starts_with($line, 'end ' . $route . ' '));
            if ($ends !== []) {
                break;
            }
            usleep(20_000);
        }
        self::assertCount(1, $ends, implode("\n", $this->facts()));

        return (int) substr((string) end($ends), strlen('end ' . $route . ' '));
    }

    private function token(): string
    {
        [, $body] = $this->call($this->url('config'));

        return (string) json_decode($body, true)['csrfToken'];
    }

    public static function readRoutes(): iterable
    {
        yield 'items' => ['items', ['folder' => '']];
        yield 'folders' => ['folders', ['folder' => '']];
        yield 'thumbnail' => ['thumbnail', ['path' => 'cat.png', 'size' => '160']];
        yield 'download' => ['download', ['path' => 'cat.png']];
    }

    #[DataProvider('readRoutes')]
    public function testClosesTheSessionForAReadWhenItIsAllowed(string $route, array $query): void
    {
        $this->signIn();

        [$status] = $this->call($this->url($route, $query));

        self::assertSame(200, $status);
        self::assertSame(self::NONE, $this->sessionAtTheEnd($route));
    }

    public static function postRoutes(): iterable
    {
        yield 'folder/create' => ['folder/create', ['folder' => '', 'name' => 'fresh']];
        yield 'rename' => ['rename', ['path' => 'cat.png', 'name' => 'kitten.png']];
        yield 'delete' => ['delete', ['paths' => ['dog.png']]];
        yield 'details' => ['details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => '']];
    }

    #[DataProvider('postRoutes')]
    public function testClosesTheSessionForAPostWhenTokenAndPermissionAreRight(string $route, array $fields): void
    {
        $this->signIn();
        $token = $this->token();
        $this->truncate();

        [$status, $body] = $this->call($this->url($route), $fields + ['_token' => $token]);

        self::assertSame(200, $status, $body);
        self::assertSame(self::NONE, $this->sessionAtTheEnd($route));
    }

    public static function routesThatNeedTheToken(): iterable
    {
        yield 'config' => ['config'];
        yield 'app' => ['app'];
    }

    #[DataProvider('routesThatNeedTheToken')]
    public function testKeepsTheSessionOpenForTheSettingsAndThePage(string $route): void
    {
        $this->signIn();

        $this->call($this->url($route));

        self::assertSame(self::ACTIVE, $this->sessionAtTheEnd($route));
    }

    public function testATokenFromTheSettingsStillWorksInTheNextRequest(): void
    {
        $this->signIn();
        $token = $this->token();

        [$status, $body] = $this->call($this->url('folder/create'), ['folder' => '', 'name' => 'made', '_token' => $token]);
        [$again] = $this->call($this->url('folder/create'), ['folder' => '', 'name' => 'made-too'], ['X-CSRF-Token: ' . $token]);

        self::assertSame(200, $status, $body);
        self::assertSame(200, $again);
        self::assertDirectoryExists($this->root . '/made');
        self::assertDirectoryExists($this->root . '/made-too');
    }

    public function testARefusedPermissionDoesNotCloseTheSession(): void
    {
        [$status, $body] = $this->call($this->url('items', ['folder' => '']));

        self::assertSame(403, $status, $body);
        self::assertSame(self::ACTIVE, $this->sessionAtTheEnd('items'));
    }

    public function testAWrongTokenDoesNotCloseTheSession(): void
    {
        $this->signIn();
        $this->token();
        $this->truncate();

        [$status] = $this->call($this->url('delete'), ['paths' => ['cat.png'], '_token' => 'wrong']);

        self::assertSame(403, $status);
        self::assertSame(self::ACTIVE, $this->sessionAtTheEnd('delete'));
        self::assertFileExists($this->root . '/cat.png');
    }

    public function testAMissingTokenDoesNotCloseTheSession(): void
    {
        $this->signIn();
        $this->truncate();

        [$status] = $this->call($this->url('delete'), ['paths' => ['cat.png']]);

        self::assertSame(403, $status);
        self::assertSame(self::ACTIVE, $this->sessionAtTheEnd('delete'));
    }

    public function testAccessCanStillReadTheSessionForEveryItemOfAList(): void
    {
        $this->signIn();

        [$status, $body] = $this->call($this->url('items', ['folder' => '']));

        self::assertSame(200, $status, $body);
        self::assertCount(2, json_decode($body, true)['files']);
        $after = array_filter($this->facts(), static fn (string $line): bool => $line === 'access ' . self::NONE . ' user');
        self::assertNotEmpty($after, 'The access function was not asked after the session was closed:' . "\n" . implode("\n", $this->facts()));
        self::assertNotContains('access ' . self::NONE . ' guest', $this->facts());
    }

    public function testNothingIsPrintedWithoutASessionWhenTheOwnCsrfIsUsed(): void
    {
        foreach (['items' => ['folder' => ''], 'thumbnail' => ['path' => 'cat.png', 'size' => '160'], 'config' => [], 'app' => []] as $route => $query) {
            [$status, $body] = $this->call($this->url($route, $query + ['nosession' => '1']));

            self::assertSame(200, $status, $route . ': ' . $body);
            self::assertStringNotContainsStringIgnoringCase('warning', $body, $route);
            self::assertStringNotContainsStringIgnoringCase('notice', $body, $route);
        }
        self::assertStringNotContainsString('Warning', (string) file_get_contents($this->base . '/server.out'));
    }

    public function testTwoSlowRequestsOfOneSessionOverlap(): void
    {
        $this->signIn();
        $query = ['folder' => '', 'slow' => '1'];

        // php -S gives a worker every connection that is waiting when it wakes up, and a worker answers them one
        // after the other: two requests sent at the same moment can end up in one worker, whatever the session does.
        // So the second request is sent when the first is running, and its worker is busy and takes no more.
        $multi = curl_multi_init();
        $first = $this->curl($this->url('items', $query));
        $second = $this->curl($this->url('items', $query));
        curl_multi_add_handle($multi, $first);
        $secondAdded = false;
        $deadline = microtime(true) + 20;
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.02);
            if (!$secondAdded && $this->slowRuns() !== []) {
                curl_multi_add_handle($multi, $second);
                $secondAdded = true;
                $running = 1;
            }
        } while ($running > 0 && microtime(true) < $deadline);

        self::assertTrue($secondAdded, 'The first request never reached the slow part.');
        foreach ([$first, $second] as $handle) {
            self::assertSame(200, curl_getinfo($handle, CURLINFO_RESPONSE_CODE));
        }
        $runs = $this->slowRuns();
        self::assertCount(2, $runs, implode("\n", $this->facts()));
        // With the session held until the end, the second would start when the first is over.
        [, $end1] = $runs[0];
        [$start2] = $runs[1];
        self::assertLessThan($end1, $start2, 'The second request waited for the first.');
    }

    /** @return list<array{float, float}> start and end of each run of the slow part, in the order they started */
    private function slowRuns(): array
    {
        $starts = [];
        $ends = [];
        foreach ($this->facts() as $line) {
            $fields = explode(' ', $line);
            if (($fields[0] ?? '') === 'slow-start') {
                $starts[$fields[1]][] = (float) $fields[2];
            } elseif (($fields[0] ?? '') === 'slow-end') {
                $ends[$fields[1]][] = (float) $fields[2];
            }
        }
        $runs = [];
        foreach ($starts as $pid => $times) {
            foreach ($times as $index => $start) {
                $runs[] = [$start, $ends[$pid][$index] ?? PHP_FLOAT_MAX];
            }
        }
        usort($runs, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $runs;
    }

    public function testHandleNeverClosesTheSession(): void
    {
        $before = ini_set('session.save_path', $this->sessions);
        session_id('handlenever' . bin2hex(random_bytes(4)));
        session_start(['use_cookies' => false, 'cache_limiter' => '']);
        try {
            $library = $this->useLibrary(['csrf' => null, 'access' => static fn (): bool => true]);
            foreach (['items', 'config', 'thumbnail'] as $route) {
                $library->handle(Requests::get($route, ['folder' => '', 'path' => 'cat.png', 'size' => '160']));
                self::assertSame(PHP_SESSION_ACTIVE, session_status(), $route);
            }
            $library->handle(Requests::post('folder/create', ['folder' => '', 'name' => 'x', '_token' => $library->csrfToken()], null));
            self::assertSame(PHP_SESSION_ACTIVE, session_status());
            self::assertDirectoryExists($this->root . '/x');
        } finally {
            session_write_close();
            ini_set('session.save_path', $before === false ? '' : $before);
        }
    }
}
