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

namespace Blockberg\Media\Tests\Http;

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Http\AppPage;
use Blockberg\Media\Http\Assets;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/** The page of the screens, route "app". It needs the built files in packages/core/dist (make frontend). */
final class AppPageTest extends MediaTestCase
{
    public function testShowsTheEmptyPageThatLoadsTheScriptAndTheStyle(): void
    {
        $response = $this->send(Requests::get('app'));
        $html = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('same-origin', $response->getHeaderLine('Referrer-Policy'));
        self::assertStringContainsString('<div id="app"></div>', $html);
        self::assertSame(['?r=asset&name=app.js&v=' . $this->version('app.js')], $this->addresses($html, 'script'));
        self::assertSame(['?r=asset&name=app.css&v=' . $this->version('app.css')], $this->addresses($html, 'link'));
        self::assertStringNotContainsString('<script>', $html, 'There is no script written into the page.');
    }

    public function testAUserWhoMayOnlyViewMayOpenThePage(): void
    {
        $only = static fn (Permission $permission): bool => $permission === Permission::View;

        $response = $this->send(Requests::get('app'), ['access' => $only]);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testRefusesAnUnknownUserWithAnHtmlPageNotJson(): void
    {
        $response = $this->send(Requests::get('app'), ['access' => null]);
        $html = (string) $response->getBody();

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('Nobody may use this library yet', $html);
        self::assertStringContainsString('&#039;user_id&#039;', $html, 'The reason is escaped.');
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<link', $html);
        self::assertStringNotContainsString('id="app"', $html);
        self::assertStringNotContainsString('csrfToken', $html);
    }

    public function testRefusesAUserWhoMayNotView(): void
    {
        $response = $this->send(Requests::get('app'), ['access' => self::denying(Permission::View, '')]);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('<p>You are not allowed to do this.</p>', (string) $response->getBody());
        self::assertStringNotContainsString('id="app"', (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public static function reasons(): iterable
    {
        yield 'a script' => ['<script>alert(1)</script>'];
        yield 'an attribute' => ['"><img src=x onerror=alert(1)>'];
        yield 'quotes and an ampersand' => ["Tom & 'Jerry' \"said\""];
        yield 'broken utf-8' => ["a\xFF<b>"];
    }

    #[DataProvider('reasons')]
    public function testTheReasonOfARefusalIsEscaped(string $reason): void
    {
        $page = new AppPage(new Assets($this->root), '/uploads');

        $response = $page->refuse($reason);
        $html = (string) $response->getBody();

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertSame(0, preg_match('/<p>[^<]*[<"\'][^<]*<\/p>/', $html), $html);
    }

    public static function locales(): iterable
    {
        yield 'english' => ['en'];
        yield 'vietnamese' => ['vi'];
    }

    #[DataProvider('locales')]
    public function testTakesTheLanguageFromAValidLocale(string $locale): void
    {
        $html = (string) $this->send(Requests::get('app', ['locale' => $locale]))->getBody();

        self::assertStringContainsString(sprintf('<html lang="%1$s" data-locale="%1$s">', $locale), $html);
    }

    public static function hostileLocales(): iterable
    {
        yield 'another language' => ['fr'];
        yield 'upper case' => ['EN'];
        yield 'a space' => ['vi '];
        yield 'empty' => [''];
        yield 'an attribute breaker' => ['vi" onload="alert(1)'];
        yield 'a tag' => ['<script>alert(1)</script>'];
        yield 'a list' => [['vi']];
        yield 'a list with a key' => [['x' => 'en']];
        yield 'a number' => ['0'];
    }

    #[DataProvider('hostileLocales')]
    public function testIgnoresAnyOtherLocale(string|array $locale): void
    {
        $html = (string) $this->send(Requests::get('app', ['locale' => $locale]))->getBody();

        self::assertStringStartsWith('<!DOCTYPE html><html><head>', $html);
        self::assertStringNotContainsString('data-locale', $html);
        self::assertStringNotContainsString('onload', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    public function testKeepsTheOtherValuesOfTheApplicationInTheAssetAddresses(): void
    {
        $html = (string) $this->send(Requests::get('app', ['lib' => 'photos', 'site' => ['a' => '1', 'b' => ['c' => 'two']]]))->getBody();

        foreach (['script', 'link'] as $tag) {
            $query = $this->parsed($this->addresses($html, $tag)[0]);
            self::assertSame('photos', $query['lib']);
            self::assertSame(['a' => '1', 'b' => ['c' => 'two']], $query['site']);
            self::assertSame('asset', $query['r']);
        }
    }

    public function testDropsTheValuesThePageReadsItself(): void
    {
        $query = ['locale' => 'vi', 'picker' => '1', 'name' => 'picker.js', 'v' => 'old', 'lib' => 'kept'];

        $html = (string) $this->send(Requests::get('app', $query))->getBody();

        foreach ([['script', 'app.js'], ['link', 'app.css']] as [$tag, $name]) {
            $address = $this->parsed($this->addresses($html, $tag)[0]);
            self::assertSame(['lib' => 'kept', 'r' => 'asset', 'name' => $name, 'v' => $this->version($name)], $address);
        }
    }

    public static function attacks(): iterable
    {
        yield 'a tag in a value' => ['x', '<script>alert(1)</script>'];
        yield 'an attribute in a value' => ['x', '"><img src=x onerror=alert(1)>'];
        yield 'a single quote in a value' => ['x', "' onfocus='alert(1)"];
        yield 'a tag in a key' => ['"><script>alert(1)</script>', 'y'];
        yield 'an attribute in a key' => ["a'onload='alert(1)", 'y'];
        yield 'an ampersand in a value' => ['x', 'a&r=app&name=evil.js'];
        yield 'a javascript address' => ['x', 'javascript:alert(1)'];
        yield 'a newline' => ["x\ny", "a\r\nb"];
    }

    #[DataProvider('attacks')]
    public function testEscapesWhatTheApplicationValuesHold(string $key, string $value): void
    {
        $html = (string) $this->send(Requests::get('app', [$key => $value]))->getBody();

        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('" onload', $html);
        self::assertStringNotContainsString("' onload", $html);
        self::assertSame(1, substr_count($html, '<script'), 'Only our own script tag.');
        self::assertSame(1, substr_count($html, '<link'), 'Only our own link tag.');
        foreach (['script', 'link'] as $tag) {
            $address = $this->parsed($this->addresses($html, $tag)[0]);
            self::assertSame($value, $address[$key] ?? null, 'The value comes back unchanged once the address is read.');
            self::assertSame('asset', $address['r']);
            self::assertNotSame('evil.js', $address['name']);
        }
    }

    public function testEveryPageIsServedWithAStrictPolicy(): void
    {
        $policy = $this->policy($this->send(Requests::get('app')));

        self::assertSame([
            'default-src' => "'none'",
            'script-src' => "'self'",
            'style-src' => "'self'",
            'font-src' => "'self'",
            'connect-src' => "'self'",
            'img-src' => "'self' blob: data:",
            'media-src' => "'self'",
            'frame-ancestors' => "'self'",
            'base-uri' => "'none'",
            'form-action' => "'none'",
        ], $policy);
    }

    public function testTheRefusalPageHasTheSamePolicy(): void
    {
        $shown = $this->policy($this->send(Requests::get('app')));
        $refused = $this->policy($this->send(Requests::get('app'), ['access' => null]));

        self::assertSame($shown, $refused);
    }

    public static function mediaAddresses(): iterable
    {
        yield 'the same site' => ['/uploads', "'self' blob: data:"];
        yield 'a cdn' => ['https://cdn.example.com/media', "'self' https://cdn.example.com blob: data:"];
        yield 'a cdn with a port' => ['http://cdn.example.com:8080/m', "'self' http://cdn.example.com:8080 blob: data:"];
        yield 'a cdn without a path' => ['https://cdn.example.com', "'self' https://cdn.example.com blob: data:"];
        yield 'a trailing slash' => ['https://cdn.example.com/', "'self' https://cdn.example.com blob: data:"];
    }

    #[DataProvider('mediaAddresses')]
    public function testAllowsPicturesFromTheOriginOfAMediaAddress(string $url, string $images): void
    {
        $policy = $this->policy($this->send(Requests::get('app'), ['url' => $url]));

        self::assertSame($images, $policy['img-src']);
        self::assertSame(str_replace(' blob: data:', '', $images), $policy['media-src']);
    }

    public static function strangeAddresses(): iterable
    {
        yield 'a directive after a semicolon' => ['https://cdn.example.com; script-src *'];
        yield 'a directive after a semicolon and a slash' => ['https://cdn.example.com/;script-src-elem *'];
        yield 'a space' => ['https://cdn.example.com *'];
        yield 'a comma' => ['https://cdn.example.com,https://evil.example'];
        yield 'a query' => ['https://cdn.example.com?x=1'];
        yield 'a user name' => ['https://user@cdn.example.com/m'];
        yield 'a quote' => ["https://cdn.example.com'/m"];
        yield 'an ip v6 address' => ['https://[::1]/m'];
        yield 'a wildcard' => ['https://*.example.com/m'];
        yield 'a line break' => ["https://cdn.example.com\r\nX-Evil: 1"];
        yield 'a scheme only' => ['https://'];
    }

    #[DataProvider('strangeAddresses')]
    public function testAStrangeMediaAddressAddsNothingHarmful(string $url): void
    {
        $response = $this->send(Requests::get('app'), ['url' => $url]);
        $policy = $this->policy($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("'self'", $policy['script-src']);
        self::assertSame("'self'", $policy['style-src']);
        self::assertSame("'none'", $policy['default-src']);
        self::assertSame("'self'", $policy['frame-ancestors']);
        self::assertSame("'self'", $policy['connect-src']);
        self::assertCount(10, $policy, 'No directive was added.');
        self::assertStringNotContainsString('*', $response->getHeaderLine('Content-Security-Policy'));
        self::assertSame([], $response->getHeader('X-Evil'));
        self::assertStringNotContainsString('evil', $response->getHeaderLine('Content-Security-Policy'));
        self::assertMatchesRegularExpression("#^'self'( https?://[a-z0-9.\-]+(:\d+)?)? blob: data:$#", $policy['img-src']);
        self::assertMatchesRegularExpression("#^'self'( https?://[a-z0-9.\-]+(:\d+)?)?$#", $policy['media-src']);
    }

    public function testNeverAllowsInlineScriptOrStyleOrAFrameOfAnotherSite(): void
    {
        $header = $this->send(Requests::get('app'), ['url' => 'https://cdn.example.com/m'])->getHeaderLine('Content-Security-Policy');

        self::assertStringNotContainsString('unsafe-inline', $header);
        self::assertStringNotContainsString('unsafe-eval', $header);
        self::assertStringContainsString("frame-ancestors 'self'", $header);
    }

    #[DataProvider('everyOtherMethod')]
    public function testThePageRefusesAnyMethodButGet(string $method): void
    {
        $response = $this->send(Requests::get('app')->withMethod($method));

        $this->assertError($response, 405, 'method');
        self::assertSame('GET', $response->getHeaderLine('Allow'));
        self::assertStringNotContainsString('id="app"', (string) $response->getBody());
    }

    public static function everyOtherMethod(): iterable
    {
        foreach (['POST', 'PUT', 'DELETE', 'PATCH', 'HEAD'] as $method) {
            yield $method => [$method];
        }
    }

    public function testThePostRefusalComesBeforeTheAccessCheck(): void
    {
        $response = $this->send(Requests::post('app'), ['access' => null]);

        $this->assertError($response, 405, 'method');
    }

    public function testTheRouteGivenAsAListIsNotThePage(): void
    {
        $request = Requests::get('app')->withQueryParams(['r' => ['app']]);

        $this->assertError($this->send($request), 404, 'not_found');
    }

    protected function send(\Psr\Http\Message\ServerRequestInterface $request, array $options = []): ResponseInterface
    {
        $this->useLibrary($options);

        return parent::send($request);
    }

    /** @return array<string, string> the directives of the policy */
    private function policy(ResponseInterface $response): array
    {
        $directives = [];
        foreach (explode('; ', $response->getHeaderLine('Content-Security-Policy')) as $directive) {
            [$name, $sources] = explode(' ', $directive, 2) + [1 => ''];
            $directives[$name] = $sources;
        }

        return $directives;
    }

    /** The addresses of the script tags or of the link tags, as the browser reads them. */
    private function addresses(string $html, string $tag): array
    {
        $attribute = $tag === 'script' ? 'src' : 'href';
        preg_match_all('/<' . $tag . '\b[^>]*?\b' . $attribute . '="([^"]*)"/', $html, $matches);

        return array_map(static fn (string $value): string => html_entity_decode($value, ENT_QUOTES, 'UTF-8'), $matches[1]);
    }

    private function parsed(string $address): array
    {
        self::assertStringStartsWith('?', $address);
        parse_str(substr($address, 1), $query);

        return $query;
    }

    private function version(string $name): string
    {
        return substr(hash_file('sha256', dirname(__DIR__, 2) . '/dist/' . $name), 0, 16);
    }
}
