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

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** The Content Security Policy of the page: a theme, a title or a logo must not open it. */
final class PagePolicyTest extends MediaTestCase
{
    private const POLICY = "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; "
        . "img-src 'self'%1\$s blob: data:; media-src 'self'%1\$s; frame-ancestors 'self'; base-uri 'none'; form-action 'none'";

    /** @return iterable<string, array{array<string, mixed>, string}> the options, the server added for pictures */
    public static function looks(): iterable
    {
        $cdn = ['url' => 'https://cdn.example.com/media'];
        yield 'no options' => [[], ''];
        yield 'a stylesheet' => [['styles' => ['/theme.css', '/more.css?v=2']], ''];
        yield 'a stylesheet that looks like a directive' => [['styles' => ["/a.css; style-src 'unsafe-inline' *"]], ''];
        yield 'a title that looks like a directive' => [['title' => "x; script-src 'unsafe-inline' *"], ''];
        yield 'a logo' => [['logo' => '/logo.svg'], ''];
        yield 'a logo that looks like a directive' => [['logo' => "/logo.svg; img-src * 'unsafe-inline'"], ''];
        yield 'a fixed language' => [['locale' => 'vi'], ''];
        yield 'files on another server' => [$cdn, ' https://cdn.example.com'];
        yield 'files and the logo on another server' => [$cdn + ['logo' => 'https://cdn.example.com/logo.svg'], ' https://cdn.example.com'];
        yield 'the logo in other letters' => [$cdn + ['logo' => 'HTTPS://CDN.EXAMPLE.COM/logo.svg'], ' https://cdn.example.com'];
        yield 'files on another server, the logo here' => [$cdn + ['logo' => '/logo.svg'], ' https://cdn.example.com'];
        yield 'everything' => [$cdn + ['styles' => ['/a.css'], 'title' => 'Ours', 'logo' => '/logo.svg', 'locale' => 'en'], ' https://cdn.example.com'];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('looks')]
    public function testNoLookOpensThePolicy(array $options, string $server): void
    {
        $this->useLibrary($options);

        $response = $this->send(Requests::get('app'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([sprintf(self::POLICY, $server)], $response->getHeader('Content-Security-Policy'));
    }

    public function testFontsComeFromTheSameSiteOnlyEvenWhenTheFilesDoNot(): void
    {
        $this->useLibrary(['url' => 'https://cdn.example.com/media']);

        $policy = $this->send(Requests::get('app'))->getHeaderLine('Content-Security-Policy');

        self::assertStringContainsString("; font-src 'self'; ", $policy);
        self::assertStringNotContainsString('unsafe', $policy);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function attacks(): iterable
    {
        yield 'a stylesheet of another site' => [['styles' => ['//evil.example/a.css']]];
        yield 'a stylesheet of another site after a tab' => [['styles' => ["/\t/evil.example/a.css"]]];
        yield 'a stylesheet in the address' => [['styles' => ['data:text/css,*{background:url(//evil.example)}']]];
        yield 'a logo of another site' => [['logo' => 'https://evil.example/pixel.gif']];
        yield 'a logo behind a user name' => [['url' => 'https://cdn.example.com/m', 'logo' => 'https://cdn.example.com@evil.example/pixel.gif']];
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('attacks')]
    public function testAnAddressOfAnotherSiteStopsTheLibraryBeforeAnythingIsWritten(array $options): void
    {
        $before = $this->snapshot();

        try {
            $this->useLibrary($options);
            self::fail('The address was taken.');
        } catch (ConfigException) {
            self::assertSame($before, $this->snapshot());
            self::assertFileDoesNotExist($this->root . '/.htaccess');
        }
    }
}
