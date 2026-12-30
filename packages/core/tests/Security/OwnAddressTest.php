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

use Blockberg\Media\Access\CallbackAccess;
use Blockberg\Media\Action\Upload\UploadFromUrl;
use Blockberg\Media\Exception\UrlRefusedException;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\UrlDownload;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** A web server trusts a visitor from its own address: an upload from an address must not reach it. */
final class OwnAddressTest extends MediaTestCase
{
    /** A public address, so only the check for the server itself can refuse it. */
    private const OWN_V4 = '93.184.216.40';
    private const OWN_V6 = '2606:2800:220:1:248:1893:25c8:1946';

    private function guard(array $names = [], array $own = [self::OWN_V4, self::OWN_V6]): UrlGuard
    {
        $names += ['example.com' => ['93.184.216.34'], 'www.example.net' => [self::OWN_V4]];

        return new UrlGuard(static fn (string $host): array => $names[$host] ?? [], $own);
    }

    public static function addressesOfTheServer(): iterable
    {
        yield 'its ipv4 address' => ['http://93.184.216.40/a.png'];
        yield 'its ipv4 address on port 80' => ['http://93.184.216.40:80/a.png'];
        yield 'its ipv4 address over https' => ['https://93.184.216.40/a.png'];
        yield 'its ipv6 address' => ['http://[2606:2800:220:1:248:1893:25c8:1946]/a.png'];
        yield 'its ipv6 address written in full' => ['http://[2606:2800:0220:0001:0248:1893:25c8:1946]/a.png'];
        yield 'its ipv6 address in capitals' => ['http://[2606:2800:220:1:248:1893:25C8:1946]/a.png'];
        yield 'its ipv6 address with leading zeros' => ['http://[2606:2800:0220:1:0248:1893:25c8:1946]/a.png'];
        yield 'a name that points to it' => ['http://www.example.net/a.png'];
    }

    #[DataProvider('addressesOfTheServer')]
    public function testRefusesTheAddressOfTheServerItself(string $url): void
    {
        try {
            $this->guard()->check($url);
            self::fail('The address of the server was allowed: ' . $url);
        } catch (UrlRefusedException $error) {
            self::assertStringContainsString('of this server', $error->getMessage());
        }
    }

    public function testRefusesAnIpv6AddressWrittenInAnotherWayThanTheOneGiven(): void
    {
        $guard = $this->guard([], ['2606:2800:0220:0001:0248:1893:25c8:1946']);

        $this->expectException(UrlRefusedException::class);

        $guard->check('http://[2606:2800:220:1::248:1893:25c8:1946]/a.png');
    }

    public function testRefusesAnAddressGivenInAnotherWayThanTheNameResolves(): void
    {
        $guard = $this->guard(['v6.example.net' => ['2606:2800:0220:0001:0248:1893:25C8:1946']]);

        $this->expectException(UrlRefusedException::class);

        $guard->check('http://v6.example.net/a.png');
    }

    public function testRefusesANameWithOneAddressOfTheServerAmongOthers(): void
    {
        $guard = $this->guard(['mixed.example.net' => ['93.184.216.34', self::OWN_V4]]);

        $this->expectException(UrlRefusedException::class);

        $guard->check('http://mixed.example.net/a.png');
    }

    public function testAllowsAPublicAddressThatIsNotTheServers(): void
    {
        $target = $this->guard()->check('http://example.com/a.png');

        self::assertSame('93.184.216.34', $target->ip);
        self::assertSame('93.184.216.41', $this->guard()->check('http://93.184.216.41/a.png')->ip);
    }

    public function testAnEmptyListOfOwnAddressesRefusesNothingMore(): void
    {
        self::assertSame(self::OWN_V4, $this->guard([], [])->check('http://' . self::OWN_V4 . '/a.png')->ip);
    }

    public function testIgnoresAnOwnAddressThatIsNotAnAddress(): void
    {
        $guard = $this->guard([], ['', 'not-an-address', self::OWN_V4]);

        $this->expectException(UrlRefusedException::class);

        $guard->check('http://' . self::OWN_V4 . '/a.png');
    }

    public function testAskedForNothingItKnowsTheAddressTheServerWasReachedAt(): void
    {
        $before = $_SERVER['SERVER_ADDR'] ?? null;
        $_SERVER['SERVER_ADDR'] = '93.184.216.77';
        try {
            $guard = new UrlGuard(static fn (): array => []);
            try {
                $guard->check('http://93.184.216.77/a.png');
                self::fail('SERVER_ADDR was allowed.');
            } catch (UrlRefusedException $error) {
                self::assertStringContainsString('of this server', $error->getMessage());
            }
        } finally {
            if ($before === null) {
                unset($_SERVER['SERVER_ADDR']);
            } else {
                $_SERVER['SERVER_ADDR'] = $before;
            }
        }
    }

    public function testAskedForNothingItStillAllowsOtherPublicAddresses(): void
    {
        $guard = new UrlGuard(static fn (): array => []);

        self::assertSame('93.184.216.34', $guard->check('http://93.184.216.34/a.png')->ip);
    }

    public function testRefusesARedirectToTheServerItself(): void
    {
        $fetcher = new FakeFetcher([
            ['status' => 302, 'location' => 'http://' . self::OWN_V4 . '/server-status'],
            ['status' => 200, 'body' => 'STATUS PAGE'],
        ]);

        try {
            (new UrlDownload($this->guard(), $fetcher))->fetch('http://example.com/a.png', 1000);
            self::fail('The redirect was followed.');
        } catch (UrlRefusedException $error) {
            self::assertStringContainsString('of this server', $error->getMessage());
            self::assertCount(1, $fetcher->requests);
        }
    }

    public function testRefusesARedirectToANameThatPointsToTheServer(): void
    {
        $fetcher = new FakeFetcher([['status' => 301, 'location' => 'http://www.example.net/server-status']]);

        $this->expectException(UrlRefusedException::class);

        (new UrlDownload($this->guard(), $fetcher))->fetch('http://example.com/a.png', 1000);
    }

    public function testAnUploadFromTheServerItselfRequestsNothingAndStoresNothing(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png()]]);
        $services = $this->services(['allowUrl' => true], $fetcher, $this->guard());
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);
        $before = $this->snapshot();

        try {
            $runner->run(new UploadFromUrl(StoragePath::root(), 'http://www.example.net/a.png'));
            self::fail('The upload from the server itself ran.');
        } catch (UrlRefusedException) {
            self::assertSame([], $fetcher->requests);
            self::assertSame($before, $this->snapshot());
        }
    }
}
