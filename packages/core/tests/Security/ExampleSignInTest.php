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

use PHPUnit\Framework\TestCase;

/**
 * signIn() of the plain PHP example, run as a visitor would meet it: one PHP process for each attempt, with a folder
 * of its own for the lock files.
 */
final class ExampleSignInTest extends TestCase
{
    private const PASSWORD = 'a-long-example-password';

    private string $folder;

    /** @var list<resource> */
    private array $held = [];

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/bbm-signin-' . bin2hex(random_bytes(6));
        mkdir($this->folder . '/sessions', 0o755, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->held as $lock) {
            fclose($lock);
        }
        foreach (array_merge(glob($this->folder . '/sessions/*') ?: [], glob($this->folder . '/*') ?: []) as $path) {
            @unlink($path);
        }
        @rmdir($this->folder . '/sessions');
        @rmdir($this->folder);
    }

    /**
     * @return array{0: string, 1: float} what was printed, and the seconds it took
     */
    private function attempt(string $guess, ?string $address, string $configured = self::PASSWORD): array
    {
        $environment = ['PATH' => (string) getenv('PATH'), 'TMPDIR' => $this->folder, 'BLOCKBERG_MEDIA_PASSWORD' => $configured];
        if ($address !== null) {
            $environment['BBM_REMOTE_ADDR'] = $address;
        }
        $command = [
            PHP_BINARY, '-d', 'session.save_path=' . $this->folder . '/sessions', '-d', 'session.cache_limiter=',
            '-d', 'display_errors=1', '-d', 'error_reporting=-1',
            __DIR__ . '/../Support/sign-in.php', $guess,
        ];

        $start = hrtime(true);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        proc_close($process);
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertSame('', $err, 'The attempt printed an error.');

        return [$out, $seconds];
    }

    /** @return list<string> */
    private function lockFiles(): array
    {
        $files = glob($this->folder . '/blockberg-media-*.lock') ?: [];
        sort($files);

        return $files;
    }

    /** Holds the lock that an attempt from the address made, as a guess that is being checked would. */
    private function holdLockOf(string $address): void
    {
        $before = $this->lockFiles();
        $this->attempt(self::PASSWORD, $address);
        $made = array_values(array_diff($this->lockFiles(), $before));
        self::assertCount(1, $made, 'The attempt made no lock file, or more than one.');
        $lock = fopen($made[0], 'c');
        self::assertIsResource($lock);
        self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        $this->held[] = $lock;
    }

    public function testTheRightPasswordSignsIn(): void
    {
        [$answer, $seconds] = $this->attempt(self::PASSWORD, '203.0.113.7');

        self::assertSame('yes in', $answer);
        self::assertLessThan(0.9, $seconds, 'A right password waited.');
    }

    public function testAWrongPasswordIsRefusedAfterAWait(): void
    {
        [$answer, $seconds] = $this->attempt('not-the-password', '203.0.113.7');

        self::assertSame('no out', $answer);
        self::assertGreaterThanOrEqual(0.9, $seconds, 'A wrong password was answered at once.');
    }

    public function testAnEmptyPasswordIsNeverTheRightOne(): void
    {
        self::assertSame('no out', $this->attempt('', '203.0.113.7', '')[0]);
        self::assertSame('no out', $this->attempt('guess', '203.0.113.7', '')[0]);
        self::assertSame('no out', $this->attempt('', '203.0.113.8', self::PASSWORD)[0]);
    }

    public function testWhileTheLockOfAnAddressIsHeldTheRightPasswordIsRefusedAtOnce(): void
    {
        $this->holdLockOf('203.0.113.7');

        [$answer, $seconds] = $this->attempt(self::PASSWORD, '203.0.113.7');

        self::assertSame('no out', $answer);
        self::assertLessThan(0.9, $seconds, 'The attempt waited for the lock instead of being refused.');
    }

    public function testWhileTheLockOfAnAddressIsHeldAnotherAddressIsNotAffected(): void
    {
        $this->holdLockOf('203.0.113.7');

        [$answer, $seconds] = $this->attempt(self::PASSWORD, '203.0.113.8');

        self::assertSame('yes in', $answer);
        self::assertLessThan(0.9, $seconds);
    }

    public function testTwoAddressesOfOneIpv6NetworkShareTheLock(): void
    {
        $this->holdLockOf('2001:db8:1:2::1');

        [$answer, $seconds] = $this->attempt(self::PASSWORD, '2001:db8:1:2:aaaa:bbbb:cccc:dddd');

        self::assertSame('no out', $answer);
        self::assertLessThan(0.9, $seconds);
    }

    public function testAnotherIpv6NetworkIsNotAffected(): void
    {
        $this->holdLockOf('2001:db8:1:2::1');

        self::assertSame('yes in', $this->attempt(self::PASSWORD, '2001:db8:1:3::1')[0]);
        self::assertSame('yes in', $this->attempt(self::PASSWORD, '2001:db9:1:2::1')[0]);
    }

    public function testAnIpv4AddressAndAnIpv6OneThatLooksLikeItDoNotShareALock(): void
    {
        $this->holdLockOf('203.0.113.7');

        self::assertSame('yes in', $this->attempt(self::PASSWORD, '::ffff:203.0.113.8')[0]);
    }

    public function testAVisitorWithoutAnAddressStillCanSignInAndHasALockOfItsOwn(): void
    {
        self::assertSame('yes in', $this->attempt(self::PASSWORD, null)[0]);
        $this->holdLockOf('203.0.113.7');
        self::assertSame('yes in', $this->attempt(self::PASSWORD, null)[0]);
    }

    public function testWhileTheLockOfNoAddressIsHeldItIsRefusedAtOnce(): void
    {
        $before = $this->lockFiles();
        $this->attempt(self::PASSWORD, null);
        $made = array_values(array_diff($this->lockFiles(), $before));
        self::assertCount(1, $made);
        $lock = fopen($made[0], 'c');
        self::assertIsResource($lock);
        self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        $this->held[] = $lock;

        [$answer, $seconds] = $this->attempt(self::PASSWORD, null);

        self::assertSame('no out', $answer);
        self::assertLessThan(0.9, $seconds);
        self::assertSame('yes in', $this->attempt(self::PASSWORD, '203.0.113.7')[0]);
    }

    public function testNotAnAddressAtAllIsTreatedLikeNone(): void
    {
        self::assertSame('yes in', $this->attempt(self::PASSWORD, 'not an address')[0]);
    }

    public function testTheNameOfALockFileDoesNotShowTheAddressOrThePassword(): void
    {
        $this->attempt(self::PASSWORD, '203.0.113.7');
        $this->attempt(self::PASSWORD, '2001:db8:1:2::1');

        $files = $this->lockFiles();

        self::assertCount(2, $files);
        foreach ($files as $file) {
            self::assertMatchesRegularExpression('/^blockberg-media-[0-9a-f]{2}-[0-9a-f]{16}\.lock$/', basename($file));
        }
    }

    public function testEachAddressHasItsOwnLockFile(): void
    {
        foreach (['203.0.113.1', '203.0.113.2', '203.0.113.3'] as $address) {
            $this->attempt(self::PASSWORD, $address);
        }
        $this->attempt(self::PASSWORD, '203.0.113.1');

        self::assertCount(3, $this->lockFiles());
    }
}
