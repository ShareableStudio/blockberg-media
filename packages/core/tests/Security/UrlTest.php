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
use Blockberg\Media\Details\Details;
use Blockberg\Media\Exception\DisabledException;
use Blockberg\Media\Exception\FileTypeException;
use Blockberg\Media\Exception\UrlRefusedException;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\UrlDownload;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Files;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Moving;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class UrlTest extends MediaTestCase
{
    private const PUBLIC_IP = '93.184.216.34';

    /** A resolver for names: unknown names are not found. Every call is recorded. */
    private function resolver(array $map = []): \Closure
    {
        $map += ['example.com' => [self::PUBLIC_IP], 'cdn.example.org' => ['8.8.4.4']];

        return function (string $host) use ($map): array {
            $this->asked[] = $host;

            return $map[$host] ?? [];
        };
    }

    /** @var list<string> */
    private array $asked = [];

    // ---- off by default

    public function testIsOffByDefault(): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('upload-url', ['folder' => '', 'url' => 'http://example.com/a.png']));
        $config = $this->decode($this->send(Requests::get('config')));

        $this->assertError($response, 403, 'disabled');
        self::assertFalse($config['uploadFromUrl']);
        self::assertSame($before, $this->snapshot());
    }

    public function testNothingIsRequestedWhileItIsOff(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png()]]);
        $services = $this->services([], $fetcher, new UrlGuard($this->resolver()));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        try {
            $runner->run(new UploadFromUrl(StoragePath::root(), 'http://example.com/a.png'));
            self::fail('The upload from an address ran while it was switched off.');
        } catch (DisabledException) {
            self::assertSame([], $fetcher->requests);
            self::assertSame([], $this->asked, 'The name was looked up while the feature is off.');
        }
    }

    // ---- which addresses are refused

    public static function refusedAddresses(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/a.png'];
        yield 'loopback with a port' => ['http://127.0.0.1:80/a.png'];
        yield 'the whole loopback range' => ['http://127.255.255.254/a.png'];
        yield 'localhost' => ['http://localhost/a.png'];
        yield 'zero address' => ['http://0.0.0.0/a.png'];
        yield 'this network' => ['http://0.1.2.3/a.png'];
        yield 'private 10' => ['http://10.0.0.1/a.png'];
        yield 'private 172.16' => ['http://172.16.5.5/a.png'];
        yield 'last of private 172.31' => ['http://172.31.255.255/a.png'];
        yield 'private 192.168' => ['http://192.168.1.1/a.png'];
        yield 'link-local, the cloud metadata address' => ['http://169.254.169.254/latest/meta-data/'];
        yield 'carrier grade nat' => ['http://100.64.0.1/a.png'];
        yield 'end of carrier grade nat' => ['http://100.127.255.255/a.png'];
        yield 'documentation range' => ['http://192.0.2.1/a.png'];
        yield 'benchmark range' => ['http://198.18.0.1/a.png'];
        yield 'multicast' => ['http://224.0.0.1/a.png'];
        yield 'reserved' => ['http://240.0.0.1/a.png'];
        yield 'broadcast' => ['http://255.255.255.255/a.png'];
        yield 'ipv6 loopback' => ['http://[::1]/a.png'];
        yield 'ipv6 unspecified' => ['http://[::]/a.png'];
        yield 'ipv6 mapped loopback' => ['http://[::ffff:127.0.0.1]/a.png'];
        yield 'ipv6 mapped loopback in hex' => ['http://[::ffff:7f00:1]/a.png'];
        yield 'ipv6 mapped private' => ['http://[::ffff:10.0.0.1]/a.png'];
        yield 'ipv6 unique local fc00' => ['http://[fc00::1]/a.png'];
        yield 'ipv6 unique local fd' => ['http://[fd12:3456::1]/a.png'];
        yield 'ipv6 link-local' => ['http://[fe80::1]/a.png'];
        yield 'ipv6 nat64 to loopback' => ['http://[64:ff9b::7f00:1]/a.png'];
        yield 'ipv6 6to4 to loopback' => ['http://[2002:7f00:1::]/a.png'];
        yield 'ipv6 6to4 to a public address' => ['http://[2002:808:808::]/a.png'];
        yield 'ipv6 teredo' => ['http://[2001:0:4136:e378:8000:63bf:3fff:fdd2]/a.png'];
        yield 'ipv6 documentation' => ['http://[2001:db8::1]/a.png'];
        yield 'ipv6 multicast' => ['http://[ff02::1]/a.png'];
        yield 'integer form of 127.0.0.1' => ['http://2130706433/a.png'];
        yield 'hex form' => ['http://0x7f000001/a.png'];
        yield 'dotted hex form' => ['http://0x7f.0x0.0x0.0x1/a.png'];
        yield 'hex with a dot' => ['http://0x7f.1/a.png'];
        yield 'short form 127.1' => ['http://127.1/a.png'];
        yield 'octal form' => ['http://0177.0.0.1/a.png'];
        yield 'long octal form' => ['http://017700000001/a.png'];
        yield 'mixed short form 10.1' => ['http://10.1/a.png'];
        yield 'name without a dot' => ['http://intranet/a.png'];
        yield 'name with an underscore trick' => ['http://exa mple.com/a.png'];
        yield 'name that is only digits and a tld' => ['http://1.2.3.4.5/a.png'];
        yield 'trailing dot name' => ['http://example.com./a.png'];
        yield 'ftp' => ['ftp://example.com/a.png'];
        yield 'file' => ['file:///etc/passwd'];
        yield 'gopher' => ['gopher://example.com/'];
        yield 'dict' => ['dict://example.com:11211/stats'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:image/png;base64,AAAA'];
        yield 'no scheme' => ['example.com/a.png'];
        yield 'scheme relative' => ['//example.com/a.png'];
        yield 'empty' => [''];
        yield 'a user name' => ['http://user@example.com/a.png'];
        yield 'a user name and password' => ['http://user:secret@example.com/a.png'];
        yield 'a user name that hides the real host' => ['http://example.com@127.0.0.1/a.png'];
        yield 'an alternative port' => ['http://example.com:8080/a.png'];
        yield 'ssh port' => ['http://example.com:22/a.png'];
        yield 'port on https' => ['https://example.com:8443/a.png'];
        yield 'port on an address' => ['http://8.8.8.8:6379/a.png'];
        yield 'a backslash' => ['http://example.com\\@127.0.0.1/a.png'];
        yield 'a new line' => ["http://example.com/a.png\r\nHost: 127.0.0.1"];
        yield 'a space' => ['http://example.com/a b.png'];
        yield 'a nul byte' => ["http://example.com/a\0.png"];
        yield 'a tab' => ["http://example.com/\ta.png"];
    }

    #[DataProvider('refusedAddresses')]
    public function testGuardRefusesTheAddress(string $url): void
    {
        $guard = new UrlGuard($this->resolver(['localhost' => ['127.0.0.1'], 'intranet' => ['10.0.0.5']]));

        $this->expectException(UrlRefusedException::class);

        $guard->check($url);
    }

    public function testGuardRefusesANameThatResolvesToAPrivateAddress(): void
    {
        $guard = new UrlGuard($this->resolver(['internal.example.net' => ['10.0.0.9'], 'rebind.example.net' => ['127.0.0.1']]));

        foreach (['http://internal.example.net/a.png', 'http://rebind.example.net/a.png', 'https://rebind.example.net/a.png'] as $url) {
            try {
                $guard->check($url);
                self::fail($url . ' was accepted.');
            } catch (UrlRefusedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public static function mixedAnswers(): iterable
    {
        yield 'public first, private second' => [[self::PUBLIC_IP, '10.0.0.5']];
        yield 'private first, public second' => [['10.0.0.5', self::PUBLIC_IP]];
        yield 'public ipv4, private ipv6' => [[self::PUBLIC_IP, 'fd00::1']];
        yield 'public ipv4, loopback ipv6' => [[self::PUBLIC_IP, '::1']];
        yield 'public ipv4, metadata address' => [[self::PUBLIC_IP, '169.254.169.254']];
        yield 'public ipv4, something that is not an address' => [[self::PUBLIC_IP, 'not-an-address']];
    }

    #[DataProvider('mixedAnswers')]
    public function testGuardRefusesANameWithOnePublicAndOnePrivateAddress(array $answers): void
    {
        $guard = new UrlGuard(static fn (): array => $answers);

        $this->expectException(UrlRefusedException::class);

        $guard->check('http://mixed.example.net/a.png');
    }

    public function testGuardRefusesANameThatCannotBeFound(): void
    {
        $guard = new UrlGuard($this->resolver());

        $this->expectException(UrlRefusedException::class);

        $guard->check('http://missing.example.net/a.png');
    }

    public function testGuardDoesNotAskTheResolverForAnAddressWrittenAsNumbers(): void
    {
        $guard = new UrlGuard($this->resolver());

        foreach (['http://8.8.8.8/a.png', 'http://[2606:4700:4700::1111]/a.png', 'http://127.0.0.1/a.png', 'http://2130706433/a.png'] as $url) {
            try {
                $guard->check($url);
            } catch (UrlRefusedException) {
            }
        }

        self::assertSame([], $this->asked);
    }

    public static function acceptedAddresses(): iterable
    {
        yield 'a name' => ['http://example.com/a.png', 'example.com', 80, self::PUBLIC_IP, 'http://example.com/a.png'];
        yield 'https' => ['https://example.com/a.png', 'example.com', 443, self::PUBLIC_IP, 'https://example.com/a.png'];
        yield 'default port written out' => ['http://example.com:80/a.png', 'example.com', 80, self::PUBLIC_IP, 'http://example.com/a.png'];
        yield 'https port written out' => ['https://example.com:443/a.png', 'example.com', 443, self::PUBLIC_IP, 'https://example.com/a.png'];
        yield 'upper case' => ['HTTP://EXAMPLE.COM/A.png', 'example.com', 80, self::PUBLIC_IP, 'http://example.com/A.png'];
        yield 'a query' => ['http://example.com/a.png?size=2&x=1', 'example.com', 80, self::PUBLIC_IP, 'http://example.com/a.png?size=2&x=1'];
        yield 'no path' => ['http://example.com', 'example.com', 80, self::PUBLIC_IP, 'http://example.com/'];
        yield 'a public number' => ['http://8.8.8.8/a.png', '8.8.8.8', 80, '8.8.8.8', 'http://8.8.8.8/a.png'];
        yield 'a public ipv6 number' => ['http://[2606:4700:4700::1111]/a.png', '2606:4700:4700::1111', 80, '2606:4700:4700::1111', 'http://[2606:4700:4700::1111]/a.png'];
        yield 'a subdomain' => ['https://cdn.example.org/img/a.png', 'cdn.example.org', 443, '8.8.4.4', 'https://cdn.example.org/img/a.png'];
    }

    #[DataProvider('acceptedAddresses')]
    public function testGuardAcceptsAPublicAddressAndGivesBackWhatWasChecked(string $url, string $host, int $port, string $ip, string $safe): void
    {
        $target = (new UrlGuard($this->resolver()))->check($url);

        self::assertSame($host, $target->host);
        self::assertSame($port, $target->port);
        self::assertSame($ip, $target->ip);
        self::assertSame($safe, $target->url);
    }

    public static function addressClasses(): iterable
    {
        yield 'public v4' => ['8.8.8.8', true];
        yield 'public v4 next to private 172.32' => ['172.32.0.1', true];
        yield 'public v4 just under CGNAT' => ['100.63.255.255', true];
        yield 'public v4 just over CGNAT' => ['100.128.0.1', true];
        yield 'public v6' => ['2606:4700:4700::1111', true];
        yield 'private v4' => ['10.1.2.3', false];
        yield 'last private 172' => ['172.31.0.1', false];
        yield 'loopback v6' => ['::1', false];
        yield 'mapped v6' => ['::ffff:8.8.8.8', false];
        yield 'text' => ['example.com', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('addressClasses')]
    public function testIsPublic(string $ip, bool $expected): void
    {
        self::assertSame($expected, UrlGuard::isPublic($ip));
    }

    // ---- the download: redirects and what the network sees

    private function download(FakeFetcher $fetcher, array $names = []): UrlDownload
    {
        return new UrlDownload(new UrlGuard($this->resolver($names)), $fetcher);
    }

    public function testNeverCallsTheFetcherForARefusedAddress(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => 'x']]);

        try {
            $this->download($fetcher)->fetch('http://169.254.169.254/latest/meta-data/', 1000);
            self::fail('The address was fetched.');
        } catch (UrlRefusedException) {
            self::assertSame([], $fetcher->requests);
        }
    }

    public function testFollowsARedirectToAPrivateAddressNoFurther(): void
    {
        $fetcher = new FakeFetcher([
            ['status' => 302, 'location' => 'http://169.254.169.254/latest/meta-data/'],
            ['status' => 200, 'body' => 'SECRET'],
        ]);

        try {
            $this->download($fetcher)->fetch('http://example.com/a.png', 1000);
            self::fail('The redirect was followed.');
        } catch (UrlRefusedException) {
            self::assertCount(1, $fetcher->requests);
            self::assertSame('example.com', $fetcher->requests[0]->host);
        }
    }

    public static function dangerousRedirects(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/admin'];
        yield 'localhost' => ['http://localhost/admin'];
        yield 'private network' => ['http://192.168.0.1/admin'];
        yield 'ipv6 loopback' => ['http://[::1]/admin'];
        yield 'integer loopback' => ['http://2130706433/'];
        yield 'another port' => ['http://example.com:6379/'];
        yield 'another scheme' => ['ftp://example.com/a.png'];
        yield 'file' => ['file:///etc/passwd'];
        yield 'gopher' => ['gopher://example.com/_x'];
        yield 'a name that resolves to a private address' => ['http://rebind.example.net/a.png'];
        yield 'a user name' => ['http://user@example.com/a.png'];
    }

    #[DataProvider('dangerousRedirects')]
    public function testRefusesARedirectToSomewhereItWouldRefuseDirectly(string $location): void
    {
        $fetcher = new FakeFetcher([['status' => 301, 'location' => $location], ['status' => 200, 'body' => 'SECRET']]);

        try {
            $this->download($fetcher, ['rebind.example.net' => ['10.0.0.1']])->fetch('http://example.com/a.png', 1000);
            self::fail('The redirect was followed.');
        } catch (UrlRefusedException) {
            self::assertCount(1, $fetcher->requests);
        }
    }

    public function testStopsARedirectLoop(): void
    {
        $fetcher = new FakeFetcher(always: static fn () => ['status' => 302, 'location' => 'http://example.com/again']);

        try {
            $this->download($fetcher)->fetch('http://example.com/start', 1000);
            self::fail('The loop never ended.');
        } catch (UrlRefusedException $error) {
            self::assertStringContainsString('redirects too often', $error->getMessage());
            self::assertLessThanOrEqual(10, count($fetcher->requests));
        }
    }

    public function testFollowsARelativeRedirect(): void
    {
        $fetcher = new FakeFetcher([
            ['status' => 302, 'location' => '/images/final.png'],
            ['status' => 200, 'body' => 'PIXELS'],
        ]);

        [$file, $name] = $this->download($fetcher)->fetch('http://example.com/start/here', 1000);

        self::assertSame('PIXELS', $file->content());
        self::assertSame('final.png', $name);
        self::assertSame('http://example.com/images/final.png', $fetcher->requests[1]->url);
    }

    public function testFollowsARedirectRelativeToTheFolderOfTheAddress(): void
    {
        $fetcher = new FakeFetcher([
            ['status' => 302, 'location' => 'next.png'],
            ['status' => 200, 'body' => 'PIXELS'],
        ]);

        $this->download($fetcher)->fetch('https://example.com/a/b/start.png', 1000);

        self::assertSame('https://example.com/a/b/next.png', $fetcher->requests[1]->url);
    }

    public static function relativeRedirects(): iterable
    {
        yield 'other values for the same page' => ['?size=large', 'https://example.com/a/b/photo.php?size=large'];
        yield 'values with an address in them' => ['?next=/c/d.png', 'https://example.com/a/b/photo.php?next=/c/d.png'];
        yield 'a file beside it' => ['next.png', 'https://example.com/a/b/next.png'];
        yield 'a file beside it, with values' => ['next.png?size=large', 'https://example.com/a/b/next.png?size=large'];
        yield 'a folder below' => ['c/next.png', 'https://example.com/a/b/c/next.png'];
        yield 'a path from the top' => ['/c/next.png', 'https://example.com/c/next.png'];
        yield 'another host' => ['//cdn.example.org/next.png', 'https://cdn.example.org/next.png'];
    }

    #[DataProvider('relativeRedirects')]
    public function testFollowsARedirectFromAPageWithValues(string $location, string $expected): void
    {
        $fetcher = new FakeFetcher([['status' => 302, 'location' => $location], ['status' => 200, 'body' => 'PIXELS']]);

        $this->download($fetcher)->fetch('https://example.com/a/b/photo.php?size=small&from=/x/y', 1000);

        self::assertSame($expected, $fetcher->requests[1]->url);
    }

    public function testFollowsARedirectToOtherValuesOfTheFirstPage(): void
    {
        $fetcher = new FakeFetcher([['status' => 302, 'location' => '?size=large'], ['status' => 200, 'body' => 'PIXELS']]);

        $this->download($fetcher)->fetch('http://example.com', 1000);

        self::assertSame('http://example.com/?size=large', $fetcher->requests[1]->url);
    }

    public function testFollowsARedirectToAnotherPublicHostAndChecksItAgain(): void
    {
        $fetcher = new FakeFetcher([
            ['status' => 307, 'location' => '//cdn.example.org/p/a.png'],
            ['status' => 200, 'body' => 'PIXELS'],
        ]);

        $this->download($fetcher)->fetch('http://example.com/a.png', 1000);

        self::assertSame('cdn.example.org', $fetcher->requests[1]->host);
        self::assertSame('8.8.4.4', $fetcher->requests[1]->ip);
        self::assertContains('cdn.example.org', $this->asked);
    }

    public function testHandsTheFetcherTheAddressThatWasCheckedAndTheSizeLimit(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => 'x']]);

        $this->download($fetcher)->fetch('http://example.com/a.png', 1234);

        self::assertSame(self::PUBLIC_IP, $fetcher->requests[0]->ip);
        self::assertSame(1234, $fetcher->lastMaxBytes);
    }

    public static function failedAnswers(): iterable
    {
        yield 'not found' => [404];
        yield 'server error' => [500];
        yield 'no content' => [204];
        yield 'not modified' => [304];
    }

    #[DataProvider('failedAnswers')]
    public function testRefusesAnAnswerThatIsNotAFile(int $status): void
    {
        $this->expectException(UrlRefusedException::class);

        $this->download(new FakeFetcher([['status' => $status, 'body' => 'x']]))->fetch('http://example.com/a.png', 1000);
    }

    public function testRefusesARedirectWithoutALocation(): void
    {
        $this->expectException(UrlRefusedException::class);

        $this->download(new FakeFetcher([['status' => 302]]))->fetch('http://example.com/a.png', 1000);
    }

    // ---- the whole upload, with the network replaced

    private function runUpload(FakeFetcher $fetcher, string $url, array $options = []): array
    {
        $services = $this->services($options + ['allowUrl' => true], $fetcher, new UrlGuard($this->resolver()));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);

        return (array) json_decode((string) json_encode($runner->run(new UploadFromUrl(StoragePath::root(), $url))), true);
    }

    public function testStoresAPictureFromAnAddress(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png(5, 3)]]);

        $file = $this->runUpload($fetcher, 'http://example.com/pics/cat.png');

        self::assertSame('cat.png', $file['id']);
        self::assertSame(5, $file['width']);
        self::assertFileExists($this->root . '/cat.png');
    }

    public function testGivesAPictureWithoutAnExtensionTheOneItsContentSays(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::jpeg()]]);

        $file = $this->runUpload($fetcher, 'http://example.com/photo');

        self::assertSame('photo.jpg', $file['id']);
    }

    public static function filesPhpNamesInItsOwnWay(): iterable
    {
        yield 'bmp' => ['bmp', static fn (): string => Images::bmp()];
        yield 'moving png, image/apng since PHP 8.6' => ['png', static fn (): string => Moving::png(40, 30)];
        yield 'rar' => ['rar', static fn (): string => Files::rar()];
    }

    /** PHP 8.2 calls them image/x-ms-bmp and application/x-rar, which are not the types they are sent with; PHP 8.5 uses those. */
    #[DataProvider('filesPhpNamesInItsOwnWay')]
    public function testGivesAFileThatPhpNamesInItsOwnWayItsExtension(string $extension, \Closure $content): void
    {
        $bytes = $content();
        $fetcher = new FakeFetcher([['status' => 200, 'body' => $bytes]]);

        $file = $this->runUpload($fetcher, 'http://example.com/download', ['moreTypes' => ['bmp', 'rar']]);

        self::assertSame('download.' . $extension, $file['id']);
        self::assertStringEqualsFile($this->root . '/download.' . $extension, $bytes);
    }

    public function testNamesAScriptAddressByWhatTheContentReallyIs(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png()]]);

        $file = $this->runUpload($fetcher, 'http://example.com/shell.php');

        self::assertSame('shell.png', $file['id']);
        self::assertFileDoesNotExist($this->root . '/shell.php');
    }

    public static function downloadedCode(): iterable
    {
        yield 'php from a php address' => ['http://example.com/shell.php', '<?php system($_GET["c"]);'];
        yield 'php from a picture address' => ['http://example.com/photo.jpg', '<?php system($_GET["c"]);'];
        yield 'php from an address without a name' => ['http://example.com/', '<?php system($_GET["c"]);'];
        yield 'html from a txt address' => ['http://example.com/page.txt', '<html><script>alert(1)</script></html>'];
    }

    #[DataProvider('downloadedCode')]
    public function testRefusesDownloadedCodeAndWritesNothing(string $url, string $body): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => $body]]);
        $this->services();
        $before = $this->snapshot();

        try {
            $this->runUpload($fetcher, $url);
            self::fail('Code from an address was stored.');
        } catch (FileTypeException) {
            self::assertSame($before, $this->snapshot());
        }
    }

    public function testAScriptDoubleExtensionOnTextContentIsStoredAsPlainTextOnly(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => 'just words']]);

        $file = $this->runUpload($fetcher, 'http://example.com/a.php.png');

        self::assertSame('a.txt', $file['id']);
        self::assertFileDoesNotExist($this->root . '/a.php.png');
    }

    public function testUsesTheFileNameTheServerSuggests(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png(), 'name' => 'holiday.png']]);

        $file = $this->runUpload($fetcher, 'http://example.com/download?id=7');

        self::assertSame('holiday.png', $file['id']);
    }

    public function testASuggestedNameWithAPathStaysInTheFolder(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png(), 'name' => '../../outside/evil.png']]);

        $file = $this->runUpload($fetcher, 'http://example.com/download?id=7');

        self::assertSame('evil.png', $file['id']);
        self::assertSame([], glob($this->outside . '/*'));
    }

    public function testRefusesAPictureOverTheSizeLimitFromAnAddress(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::claimingSize('png', 20000, 20000)]]);
        $this->services();
        $before = $this->snapshot();

        $this->expectException(\Blockberg\Media\Exception\FileTooLargeException::class);

        try {
            $this->runUpload($fetcher, 'http://example.com/huge.png');
        } finally {
            self::assertSame($before, $this->snapshot());
        }
    }

    public function testAFileFromAnAddressDoesNotGetTheTextsOfADeletedFileWithItsName(): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => Images::png()]]);
        $details = $this->services()->details;
        $details->set(StoragePath::from('cat.png'), new Details('Old cat', 'Long gone'));
        $details->set(StoragePath::from('dog.png'), new Details('A dog'));

        $file = $this->runUpload($fetcher, 'http://example.com/pics/cat.png');

        self::assertSame(['cat.png', '', ''], [$file['id'], $file['alt'], $file['caption']]);
        self::assertEquals(new Details(), $details->get(StoragePath::from('cat.png')));
        self::assertEquals(new Details('A dog'), $details->get(StoragePath::from('dog.png')));
    }
}
