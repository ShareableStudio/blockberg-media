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

use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** What the options `styles`, `title`, `logo` and `locale` change in the page of the screens. */
final class AppPageLookTest extends MediaTestCase
{
    public function testWithoutOptionsThePageIsTheOneOfVersionOne(): void
    {
        self::assertSame(
            '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Blockberg Media</title>'
            . '<link rel="stylesheet" href="?r=asset&amp;name=app.css&amp;v=' . $this->version('app.css') . '">'
            . '<script type="module" src="?r=asset&amp;name=app.js&amp;v=' . $this->version('app.js') . '"></script>'
            . '</head><body><div id="app"></div><noscript>Blockberg Media needs JavaScript.</noscript></body></html>',
            $this->page(),
        );
    }

    public function testLoadsTheStylesheetsOfTheApplicationAfterOursInTheirOrder(): void
    {
        $links = $this->all($this->page(['styles' => ['/z.css', '/a.css?v=2', '/m.css']]), '//head/link[@rel="stylesheet"]/@href');

        self::assertCount(4, $links);
        self::assertStringContainsString('name=app.css', $links[0]);
        self::assertSame(['/z.css', '/a.css?v=2', '/m.css'], array_slice($links, 1));
    }

    public function testKeepsTheValuesOfTheRequestOutOfTheStylesheetsOfTheApplication(): void
    {
        $links = $this->all($this->page(['styles' => ['/a.css']], ['lib' => 'photos']), '//link/@href');

        self::assertStringContainsString('lib=photos', $links[0]);
        self::assertSame('/a.css', $links[1]);
    }

    public function testEscapesQuotesAndAmpersandsInTheAddressOfAStylesheet(): void
    {
        $style = '/a.css?x="><script>alert(1)</script>&amp=\'1\'&b=2';

        $html = $this->page(['styles' => [$style]]);

        self::assertStringContainsString('<link rel="stylesheet" href="/a.css?x=&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;&amp;amp=&#039;1&#039;&amp;b=2">', $html);
        self::assertSame($style, $this->all($html, '//link/@href')[1], 'The browser reads the address unchanged.');
        self::assertCount(1, $this->all($html, '//script'));
    }

    /** @return iterable<string, array{string, string, string}> the option, the title of the page, the heading */
    public static function titles(): iterable
    {
        yield 'a text' => ['Our pictures', 'Our pictures', 'Our pictures'];
        yield 'spaces around it' => ['  Our pictures ', 'Our pictures', 'Our pictures'];
        yield 'empty' => ['', 'Library', ''];
        yield 'only spaces' => [" \t\n ", 'Library', ''];
        yield 'only a no-break space' => ["\u{A0}", 'Library', ''];
        yield 'only an ideographic space' => ["\u{3000}", 'Library', ''];
        yield 'only a zero width space' => ["\u{200B}", 'Library', ''];
        yield 'only spaces of all kinds' => ["\u{A0} \u{3000}\u{200B}\n", 'Library', ''];
        yield 'an emoji at the end' => ['Our pictures 📷', 'Our pictures 📷', 'Our pictures 📷'];
        yield 'an emoji of several characters at the end' => ["Our family 👨\u{200D}👩\u{200D}👧 ❤\u{FE0F}", "Our family 👨\u{200D}👩\u{200D}👧 ❤\u{FE0F}", "Our family 👨\u{200D}👩\u{200D}👧 ❤\u{FE0F}"];
        yield 'invalid UTF-8' => [" Our\xFF pictures\xC3 ", "Our\u{FFFD} pictures\u{FFFD}", "Our\u{FFFD} pictures\u{FFFD}"];
        yield 'a zero' => ['0', '0', '0'];
        yield 'other letters' => ['Ảnh của chúng tôi', 'Ảnh của chúng tôi', 'Ảnh của chúng tôi'];
        yield 'html' => ['<b>Tom</b> & "Jerry\'s"', '<b>Tom</b> & "Jerry\'s"', '<b>Tom</b> & "Jerry\'s"'];
        yield 'the end of the title and a script' => ['</title><script>alert(1)</script>', '</title><script>alert(1)</script>', '</title><script>alert(1)</script>'];
        yield 'very long' => [str_repeat('Long ', 2000) . 'end', str_repeat('Long ', 2000) . 'end', str_repeat('Long ', 2000) . 'end'];
    }

    #[DataProvider('titles')]
    public function testShowsTheTitleAsText(string $title, string $page, string $heading): void
    {
        $html = $this->page(['title' => $title]);

        self::assertSame([$page], $this->all($html, '//head/title'));
        self::assertSame([$heading], $this->all($html, '//div[@id="app"]/@data-title'));
        self::assertCount(1, $this->all($html, '//script'), 'Only our own script tag.');
        self::assertSame([], $this->all($html, '//b'));
    }

    public function testATitleAloneSetsNothingElse(): void
    {
        self::assertStringContainsString('<div id="app" data-title="Our pictures"></div>', $this->page(['title' => 'Our pictures']));
    }

    /** The minifier rewrites light-dark() unless it is told not to, and the edge of a dialog on a dark page is lost. */
    public function testTheBuiltStylesheetKeepsTheEdgeOfADarkTheme(): void
    {
        $css = (string) $this->send(Requests::get('asset', ['name' => 'app.css']))->getBody();

        self::assertMatchesRegularExpression('/--edge:\s*light-dark\((transparent|#0000),\s*var\(--line\)\)/', $css);
        self::assertMatchesRegularExpression('/color-scheme:\s*var\(--blockberg-media-color-scheme,\s*light\)/', $css);
    }

    /** @return iterable<string, array{string, string}> */
    public static function logos(): iterable
    {
        yield 'a path' => ['/uploads', '/images/logo.svg'];
        yield 'quotes and an ampersand' => ['/uploads', '/logo.php?a="b"&c=\'d\''];
        yield 'a tag' => ['/uploads', '/"><img src=x onerror=alert(1)>'];
        yield 'on the server of the files' => ['https://cdn.example.com/media', 'https://CDN.example.com/logo.svg'];
    }

    #[DataProvider('logos')]
    public function testGivesTheLogoToTheScreens(string $url, string $logo): void
    {
        $html = $this->page(['url' => $url, 'logo' => $logo]);

        self::assertSame([$logo], $this->all($html, '//div[@id="app"]/@data-logo'));
        self::assertSame([], $this->all($html, '//div[@id="app"]/@data-title'));
        self::assertSame(['Blockberg Media'], $this->all($html, '//head/title'));
        self::assertSame([], $this->all($html, '//img'));
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function requestsForALanguage(): iterable
    {
        foreach (['en', 'vi'] as $locale) {
            yield $locale . ' and none in the address' => [$locale, []];
            yield $locale . ' and vi in the address' => [$locale, ['locale' => 'vi']];
            yield $locale . ' and en in the address' => [$locale, ['locale' => 'en']];
            yield $locale . ' and nonsense in the address' => [$locale, ['locale' => ['fr']]];
        }
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('requestsForALanguage')]
    public function testTheLanguageOfTheApplicationWinsOverTheAddress(string $locale, array $query): void
    {
        $html = $this->page(['locale' => $locale], $query);

        self::assertStringStartsWith(sprintf('<!DOCTYPE html><html lang="%1$s" data-locale="%1$s"><head>', $locale), $html);
        self::assertStringContainsString('<div id="app" data-fixed-locale></div>', $html);
    }

    public function testALanguageInTheAddressAloneIsNotFixed(): void
    {
        $html = $this->page([], ['locale' => 'vi']);

        self::assertStringContainsString('data-locale="vi"', $html);
        self::assertStringNotContainsString('data-fixed-locale', $html);
    }

    public function testTheRequestCanNotSetTheLook(): void
    {
        $look = ['styles' => ['/evil.css'], 'title' => 'Evil', 'logo' => '/evil.svg', 'fixed-locale' => '1'];

        $html = $this->page([], $look);

        self::assertStringContainsString('<div id="app"></div>', $html);
        self::assertSame(['Blockberg Media'], $this->all($html, '//head/title'));
        self::assertCount(1, $this->all($html, '//link'));
    }

    public function testARefusalKeepsTheTitleButLoadsNothing(): void
    {
        $html = $this->page(['access' => null, 'title' => 'A <b> title', 'styles' => ['/a.css'], 'logo' => '/logo.svg', 'locale' => 'vi']);

        self::assertStringContainsString('<title>A &lt;b&gt; title</title>', $html);
        self::assertSame([], $this->all($html, '//link'));
        self::assertSame([], $this->all($html, '//script'));
        self::assertStringNotContainsString('id="app"', $html);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $query
     */
    private function page(array $options = [], array $query = []): string
    {
        $this->useLibrary($options);

        return (string) $this->send(Requests::get('app', $query))->getBody();
    }

    /** @return list<string> the text of everything the XPath finds, as a browser reads it */
    private function all(string $html, string $path): array
    {
        $document = new \DOMDocument();
        self::assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
        $found = (new \DOMXPath($document))->query($path);
        self::assertInstanceOf(\DOMNodeList::class, $found);

        return array_map(static fn (\DOMNode $node): string => (string) $node->textContent, iterator_to_array($found, false));
    }

    private function version(string $name): string
    {
        return substr((string) hash_file('sha256', dirname(__DIR__, 2) . '/dist/' . $name), 0, 16);
    }
}
