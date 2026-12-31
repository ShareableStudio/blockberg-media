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

namespace Blockberg\Media\Tests\Unit;

use Blockberg\Media\Config;
use Blockberg\Media\Exception\ConfigException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The options `styles`, `title`, `logo` and `locale`: what Config takes and what it refuses. */
final class ConfigLookTest extends TestCase
{
    public function testHasNoLookOfItsOwnByDefault(): void
    {
        $config = $this->config();

        self::assertSame([], $config->styles);
        self::assertNull($config->title);
        self::assertNull($config->logo);
        self::assertNull($config->locale);
    }

    /** @return iterable<string, array{string}> */
    public static function localPaths(): iterable
    {
        yield 'a file' => ['/css/media-theme.css'];
        yield 'a version' => ['/css/media-theme.css?v=2'];
        yield 'several values' => ['/css/theme.css?a=1&b=2'];
        yield 'quotes' => ['/css/it\'s "ours".css'];
        yield 'two slashes further on' => ['/css//theme.css'];
        yield 'an address in a value' => ['/css.php?from=https://example.com/a.css'];
        yield 'other letters' => ['/giao-diện/màu.css'];
    }

    #[DataProvider('localPaths')]
    public function testTakesAStylesheetOnTheSameSite(string $path): void
    {
        self::assertSame([$path], $this->config(['styles' => [$path]])->styles);
    }

    #[DataProvider('localPaths')]
    public function testTakesALogoOnTheSameSite(string $path): void
    {
        self::assertSame($path, $this->config(['logo' => $path])->logo);
    }

    public function testKeepsSeveralStylesheetsInTheirOrderAsAList(): void
    {
        $config = $this->config(['styles' => ['b' => '/b.css', 'a' => '/a.css', 7 => '/c.css']]);

        self::assertSame(['/b.css', '/a.css', '/c.css'], $config->styles);
    }

    /** @return iterable<string, array{string}> */
    public static function addressesThatMayLeaveTheSite(): iterable
    {
        yield 'two slashes' => ['//evil.example/a.css'];
        yield 'three slashes' => ['///evil.example/a.css'];
        yield 'a slash and a backslash' => ['/\\evil.example/a.css'];
        yield 'a backslash and a slash' => ['\\/evil.example/a.css'];
        yield 'a backslash further on' => ['/css\\a.css'];
        yield 'a tab between two slashes' => ["/\t/evil.example/a.css"];
        yield 'a line feed between two slashes' => ["/\n/evil.example/a.css"];
        yield 'a carriage return between two slashes' => ["/\r/evil.example/a.css"];
        yield 'a null byte' => ["/a.css\0"];
        yield 'a line feed at the end' => ["/a.css\n"];
        yield 'a space first' => [' /a.css'];
        yield 'a relative path' => ['a.css'];
        yield 'a relative path with a dot' => ['./a.css'];
        yield 'empty' => [''];
        yield 'https' => ['https://evil.example/a.css'];
        yield 'http' => ['http://evil.example/a.css'];
        yield 'https without slashes' => ['https:evil.example/a.css'];
        yield 'data' => ['data:text/css,body{display:none}'];
        yield 'javascript' => ['javascript:alert(1)'];
    }

    #[DataProvider('addressesThatMayLeaveTheSite')]
    public function testRefusesAStylesheetThatMayLeaveTheSite(string $style): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('A stylesheet has to be on the same site');

        $this->config(['styles' => [$style]]);
    }

    #[DataProvider('addressesThatMayLeaveTheSite')]
    public function testRefusesALogoThatMayLeaveTheSite(string $logo): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('The logo has to be');

        $this->config(['logo' => $logo]);
    }

    public function testRefusesAStylesheetOnTheServerOfTheFilesToo(): void
    {
        $this->expectException(ConfigException::class);

        $this->config(['url' => 'https://cdn.example.com/media', 'styles' => ['https://cdn.example.com/a.css']]);
    }

    public function testRefusesABadStylesheetAfterAGoodOne(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('"//evil.example/b.css"');

        $this->config(['styles' => ['/a.css', '//evil.example/b.css']]);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function valuesThatAreNoText(): iterable
    {
        yield 'null' => [null, 'null'];
        yield 'a number' => [5, 'int'];
        yield 'true' => [true, 'bool'];
        yield 'a list' => [['/a.css'], 'array'];
        yield 'an object' => [new \stdClass(), 'stdClass'];
    }

    #[DataProvider('valuesThatAreNoText')]
    public function testRefusesAStylesheetThatIsNoTextAndNamesItsType(mixed $style, string $type): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage(sprintf('not "%s"', $type));

        $this->config(['styles' => [$style]]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function logosOnTheServerOfTheFiles(): iterable
    {
        yield 'the same server' => ['https://cdn.example.com/media', 'https://cdn.example.com/logo.svg'];
        yield 'outside the folder of the files' => ['https://cdn.example.com/a/b', 'https://cdn.example.com/c/logo.svg?v=2'];
        yield 'the same port' => ['http://cdn.example.com:8080/media', 'http://cdn.example.com:8080/logo.svg'];
        yield 'the name in upper case' => ['https://cdn.example.com/media', 'https://CDN.Example.COM/logo.svg'];
        yield 'the scheme in upper case' => ['https://cdn.example.com/media', 'HTTPS://cdn.example.com/logo.svg'];
        yield 'upper case in the address of the files' => ['HTTPS://CDN.example.com/media', 'https://cdn.example.com/logo.svg'];
        yield 'no path in the address of the files' => ['https://cdn.example.com', 'https://cdn.example.com/logo.svg'];
        yield 'a path, although the files are elsewhere' => ['https://cdn.example.com/media', '/images/logo.svg'];
    }

    #[DataProvider('logosOnTheServerOfTheFiles')]
    public function testTakesALogoOnTheServerOfTheFiles(string $url, string $logo): void
    {
        self::assertSame($logo, $this->config(['url' => $url, 'logo' => $logo])->logo);
    }

    /** @return iterable<string, array{string, string}> */
    public static function logosElsewhere(): iterable
    {
        $url = 'https://cdn.example.com/media';
        yield 'another port' => [$url, 'https://cdn.example.com:8443/logo.svg'];
        yield 'no port' => ['https://cdn.example.com:8443/media', 'https://cdn.example.com/logo.svg'];
        yield 'another scheme' => [$url, 'http://cdn.example.com/logo.svg'];
        yield 'another host' => [$url, 'https://evil.example/logo.svg'];
        yield 'the host as a user name' => [$url, 'https://cdn.example.com@evil.example/logo.svg'];
        yield 'the host and a port as a user name' => [$url, 'https://cdn.example.com:443@evil.example/logo.svg'];
        yield 'the host as the start of another' => [$url, 'https://cdn.example.com.evil.example/logo.svg'];
        yield 'the host as the end of another' => [$url, 'https://evil-cdn.example.com/logo.svg'];
        yield 'a parent of the host' => [$url, 'https://example.com/logo.svg'];
        yield 'the host as a folder' => [$url, 'https://evil.example/https://cdn.example.com/logo.svg'];
        yield 'a backslash after the host' => [$url, 'https://cdn.example.com\\@evil.example/logo.svg'];
        yield 'a line feed at the end' => [$url, "https://cdn.example.com/logo.svg\n"];
        yield 'a line feed after the host' => [$url, "https://cdn.example.com\n"];
        yield 'a query after the host' => [$url, 'https://cdn.example.com?@evil.example/logo.svg'];
        yield 'two slashes, the host' => [$url, '//cdn.example.com/logo.svg'];
        yield 'any address when the files are at a path' => ['/uploads', 'https://cdn.example.com/logo.svg'];
        yield 'a data address when the files are at a path' => ['/uploads', 'data:image/png;base64,AAAA'];
    }

    #[DataProvider('logosElsewhere')]
    public function testRefusesALogoOnAnyOtherServer(string $url, string $logo): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('The logo has to be');

        $this->config(['url' => $url, 'logo' => $logo]);
    }

    /** @return iterable<string, array{string}> */
    public static function locales(): iterable
    {
        yield 'english' => ['en'];
        yield 'vietnamese' => ['vi'];
    }

    #[DataProvider('locales')]
    public function testTakesALanguageThatIsOffered(string $locale): void
    {
        self::assertSame($locale, $this->config(['locale' => $locale])->locale);
    }

    /** @return iterable<string, array{string}> */
    public static function otherLocales(): iterable
    {
        yield 'french' => ['fr'];
        yield 'upper case' => ['EN'];
        yield 'with a country' => ['en-GB'];
        yield 'empty' => [''];
        yield 'a line feed at the end' => ["vi\n"];
        yield 'an attribute' => ['vi" onload="alert(1)'];
    }

    #[DataProvider('otherLocales')]
    public function testRefusesAnyOtherLanguage(string $locale): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('The locale has to be one of en, vi');

        $this->config(['locale' => $locale]);
    }

    /** @param array<string, mixed> $options */
    private function config(array $options = []): Config
    {
        return new Config(...$options + ['folder' => '/data/media', 'url' => '/uploads']);
    }
}
