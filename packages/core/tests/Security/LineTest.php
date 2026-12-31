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

use Blockberg\Media\Exception\FloeException;
use Blockberg\Media\Floe\Line;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The address of a line becomes a link: it must not run a script, nor look like a path and leave the site. */
final class LineTest extends TestCase
{
    public static function goodAddresses(): iterable
    {
        yield 'a path' => ['/pages/12'];
        yield 'the main page' => ['/'];
        yield 'a path with a query and a fragment' => ['/pages?id=12&x=a//b#top'];
        yield 'a path with two slashes later' => ['/a//b'];
        yield 'an address in a query' => ['/go?to=https://example.com/'];
        yield 'https' => ['https://example.com/pages/12'];
        yield 'http' => ['http://example.com'];
        yield 'upper case' => ['HTTPS://EXAMPLE.COM/A'];
        yield 'a port' => ['http://localhost:8080/admin'];
        yield 'an IPv6 host' => ['http://[::1]:8080/'];
        yield 'letters with accents' => ['/trang/giới-thiệu'];
        yield 'an encoded space' => ['/pages/a%20b'];
        yield 'an @ in a path' => ['/users/@me'];
    }

    #[DataProvider('goodAddresses')]
    public function testKeepsAGoodAddressAsItIs(string $url): void
    {
        self::assertSame($url, (new Line('Home', $url))->url);
    }

    public function testNeedsNoAddress(): void
    {
        $line = new Line('Home');

        self::assertSame(['Home', null], [$line->text, $line->url]);
    }

    public static function badAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'another site without a scheme' => ['//evil.example/x'];
        yield 'three slashes' => ['///evil.example'];
        yield 'a slash and a back slash' => ['/\\evil.example'];
        yield 'a back slash and a slash' => ['\\/evil.example'];
        yield 'two back slashes' => ['\\\\evil.example'];
        yield 'a tab between two slashes' => ["/\t/evil.example"];
        yield 'a line break between two slashes' => ["/\n/evil.example"];
        yield 'a carriage return between two slashes' => ["/\r/evil.example"];
        yield 'a zero byte between two slashes' => ["/\0/evil.example"];
        yield 'a line break at the end' => ["/pages/12\n"];
        yield 'a line break at the end of https' => ["https://example.com\n"];
        yield 'a space in front' => [' /pages/12'];
        yield 'a space in front of a script' => [' javascript:alert(1)'];
        yield 'a space at the end' => ['/pages/12 '];
        yield 'a space inside' => ['/pages/a b'];
        yield 'a space that does not break' => ["/pages/a\u{A0}b"];
        yield 'a delete character' => ["/pages/\x7F"];
        yield 'a control character of Unicode' => ["/pages/\u{85}"];
        yield 'a script' => ['javascript:alert(1)'];
        yield 'a script in upper case' => ['JavaScript:alert(1)'];
        yield 'a script that looks like https' => ['javascript://example.com/%0Aalert(1)'];
        yield 'a script with a tab in it' => ["java\tscript:alert(1)"];
        yield 'a script on the second line' => ["x\njavascript:alert(1)"];
        yield 'https on the second line' => ["javascript:alert(1)\nhttps://example.com"];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'a file' => ['file:///etc/passwd'];
        yield 'ftp' => ['ftp://example.com/'];
        yield 'mail' => ['mailto:a@example.com'];
        yield 'a path that does not start with a slash' => ['pages/12'];
        yield 'a query only' => ['?id=12'];
        yield 'https without slashes' => ['https:example.com'];
        yield 'https with one slash' => ['https:/example.com'];
        yield 'https with back slashes' => ['https:\\\\example.com'];
        yield 'https without a host' => ['https://'];
        yield 'https with a third slash' => ['https:///evil.example'];
        yield 'https with a query for a host' => ['https://?x'];
        yield 'https with a fragment for a host' => ['https://#x'];
        yield 'https with a user and no host' => ['https://user@'];
        yield 'https with a user, no host and a path' => ['https://user:secret@/pages'];
        yield 'https with an empty user and no host' => ['https://@/pages'];
        yield 'https with a port and no host' => ['https://:443/pages'];
        yield 'a back slash that hides the real host' => ['https://evil.example\\@good.example/'];
        yield 'invalid UTF-8' => ["/pages/\xC3\x28"];
        yield 'invalid UTF-8 between two slashes' => ["/\xFF/evil.example"];
    }

    #[DataProvider('badAddresses')]
    public function testRefusesABadAddress(string $url): void
    {
        $this->expectException(FloeException::class);

        new Line('Home', $url);
    }
}
