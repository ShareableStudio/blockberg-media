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

use Blockberg\Media\Exception\FileTypeException;
use Blockberg\Media\Security\SvgSanitizer;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class SvgTest extends MediaTestCase
{
    private const OPEN = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10" viewBox="0 0 10 10">';

    /** What each attack must not leave behind. */
    public static function attacks(): iterable
    {
        yield 'script element' => [self::OPEN . '<script>alert(1)</script><rect width="1" height="1"/></svg>', ['script', 'alert']];
        yield 'script with an upper case name' => [self::OPEN . '<SCRIPT>alert(1)</SCRIPT></svg>', ['alert']];
        yield 'script in the html namespace' => [
            self::OPEN . '<x:script xmlns:x="http://www.w3.org/1999/xhtml">alert(1)</x:script></svg>',
            ['alert', 'script'],
        ];
        yield 'onload' => [str_replace('<svg ', '<svg onload="alert(1)" ', self::OPEN) . '</svg>', ['onload', 'alert']];
        yield 'onclick' => [self::OPEN . '<rect width="5" height="5" onclick="alert(1)"/></svg>', ['onclick', 'alert']];
        yield 'onmouseover in another case' => [self::OPEN . '<rect width="5" height="5" OnMouseOver="alert(1)"/></svg>', ['alert']];
        yield 'link with javascript' => [self::OPEN . '<a href="javascript:alert(1)"><rect width="5" height="5"/></a></svg>', ['javascript', 'alert']];
        yield 'link with xlink javascript' => [self::OPEN . '<a xlink:href="javascript:alert(1)"><text>x</text></a></svg>', ['javascript', 'alert']];
        yield 'link with spaces before javascript' => [self::OPEN . '<a href=" jAvAsCrIpT:alert(1)"><text>x</text></a></svg>', ['alert']];
        yield 'use with javascript' => [self::OPEN . '<use href="javascript:alert(1)"/></svg>', ['javascript', 'alert']];
        yield 'use with an external file' => [self::OPEN . '<use href="https://evil.example/x.svg#a"/></svg>', ['evil.example']];
        yield 'use with an external xlink file' => [self::OPEN . '<use xlink:href="//evil.example/x.svg#a"/></svg>', ['evil.example']];
        yield 'image from outside' => [self::OPEN . '<image href="https://evil.example/pixel.png" width="1" height="1"/></svg>', ['evil.example']];
        yield 'image from outside by xlink' => [self::OPEN . '<image xlink:href="http://evil.example/pixel.png"/></svg>', ['evil.example']];
        yield 'image with a data svg' => [
            self::OPEN . '<image href="data:image/svg+xml;base64,PHN2Zz48c2NyaXB0PmFsZXJ0KDEpPC9zY3JpcHQ+PC9zdmc+"/></svg>',
            ['data:image/svg', 'PHN2Zz48'],
        ];
        yield 'image with a data html' => [self::OPEN . '<image href="data:text/html,&lt;script&gt;alert(1)&lt;/script&gt;"/></svg>', ['data:text/html', 'alert']];
        yield 'foreignObject with a page' => [
            self::OPEN . '<foreignObject width="10" height="10"><div xmlns="http://www.w3.org/1999/xhtml"><iframe src="https://evil.example"/></div></foreignObject></svg>',
            ['foreignObject', 'iframe', 'evil.example'],
        ];
        yield 'animate that sets a link' => [
            self::OPEN . '<a href="#"><animate attributeName="href" values="javascript:alert(1)"/><text>x</text></a></svg>',
            ['animate', 'javascript', 'alert'],
        ];
        yield 'set that sets a link' => [
            self::OPEN . '<a><set attributeName="href" to="javascript:alert(1)"/><text>x</text></a></svg>',
            ['<set', 'javascript', 'alert'],
        ];
        yield 'animate on an event' => [self::OPEN . '<rect width="1" height="1"><animate attributeName="x" begin="click" to="5"/></rect></svg>', ['animate']];
        yield 'import in a style element' => [self::OPEN . '<style>@import url(https://evil.example/x.css);</style></svg>', ['evil.example', '@import']];
        yield 'external image in a style element' => [self::OPEN . '<style>rect{fill:url(https://evil.example/x.svg#a)}</style></svg>', ['evil.example']];
        yield 'external font in a style element' => [self::OPEN . '<style>@font-face{font-family:a;src:url(//evil.example/f.woff)}</style></svg>', ['evil.example']];
        yield 'external css in a style attribute' => [self::OPEN . '<rect width="1" height="1" style="fill:url(https://evil.example/x)"/></svg>', ['evil.example']];
        yield 'external css with quotes' => [self::OPEN . '<rect width="1" height="1" style="fill:url(\'//evil.example/x\')"/></svg>', ['evil.example']];
        yield 'external css with spaces' => [self::OPEN . '<rect width="1" height="1" style="fill: URL ( http://evil.example/x )"/></svg>', ['evil.example']];
        yield 'external css in a fill attribute' => [self::OPEN . '<rect width="1" height="1" fill="url(http://evil.example/x)"/></svg>', ['evil.example']];
        yield 'css escape' => [self::OPEN . '<rect width="1" height="1" style="fill:u\\72l(http://evil.example/x)"/></svg>', ['evil.example']];
        yield 'css comment to hide url' => [self::OPEN . '<rect width="1" height="1" style="fill:u/**/rl(http://evil.example/x)"/></svg>', ['evil.example']];
        yield 'css expression' => [self::OPEN . '<rect width="1" height="1" style="width:expression(alert(1))"/></svg>', ['expression', 'alert']];
        yield 'css behavior' => [self::OPEN . '<rect width="1" height="1" style="behavior:url(x.htc)"/></svg>', ['behavior']];
        yield 'javascript in css' => [self::OPEN . '<rect width="1" height="1" style="background:javascript:alert(1)"/></svg>', ['javascript']];
        yield 'an element splitting a word in a style element' => [self::OPEN . '<style>@im<a>x</a>port "https://evil.example/x.css";</style></svg>', ['evil.example', '<style', '@im']];
        yield 'a title splitting a word in a style element' => [self::OPEN . '<style>@im<title>x</title>port "https://evil.example/x.css";</style></svg>', ['evil.example', '<style', '@im']];
        yield 'an element after the rules in a style element' => [self::OPEN . '<style>rect{fill:red}<a>x</a></style></svg>', ['<style', 'rect{']];
        yield 'a comment splitting a word in a style element' => [self::OPEN . '<style>@im<!---->port "https://evil.example/x.css";</style></svg>', ['evil.example', '<style']];
        yield 'an empty cdata splitting a word in a style element' => [self::OPEN . '<style>@im<![CDATA[]]>port "https://evil.example/x.css";</style></svg>', ['evil.example', '<style']];
        yield 'an import in cdata in a style element' => [self::OPEN . '<style><![CDATA[@import "https://evil.example/x.css";]]></style></svg>', ['evil.example', '<style']];
        yield 'markup in a style element' => [self::OPEN . '<style><![CDATA[</style><script>alert(1)</script><style>]]></style></svg>', ['alert']];
        yield 'xml-stylesheet instruction' => [
            '<?xml version="1.0"?><?xml-stylesheet href="https://evil.example/x.css" type="text/css"?>' . self::OPEN . '<rect width="1" height="1"/></svg>',
            ['xml-stylesheet', 'evil.example'],
        ];
        yield 'processing instruction inside' => [self::OPEN . '<?php echo 1; ?><rect width="1" height="1"/></svg>', ['<?php']];
        yield 'comment with markup' => [self::OPEN . '<!-- <script>alert(1)</script> --><rect width="1" height="1"/></svg>', ['alert']];
        yield 'another namespace on an attribute' => [
            str_replace('<svg ', '<svg xmlns:ev="http://www.w3.org/2001/xml-events" ev:event="load" ', self::OPEN) . '</svg>',
            ['ev:event', 'load'],
        ];
        yield 'a base address' => [str_replace('<svg ', '<svg xml:base="https://evil.example/" ', self::OPEN) . '<use href="#a"/></svg>', ['evil.example']];
        yield 'a unknown element with a handler' => [self::OPEN . '<handler xmlns="http://www.w3.org/2001/xml-events">alert(1)</handler></svg>', ['handler']];
        yield 'a link element' => [self::OPEN . '<link href="https://evil.example/x.css" rel="stylesheet"/></svg>', ['evil.example']];
        yield 'an iframe in the svg namespace' => [self::OPEN . '<iframe src="https://evil.example"/></svg>', ['iframe', 'evil.example']];
        yield 'an audio element' => [self::OPEN . '<audio src="https://evil.example/a.mp3"/></svg>', ['evil.example']];
    }

    #[DataProvider('attacks')]
    public function testCleansWhatCouldRunOrLoadFromOutside(string $svg, array $mustBeGone): void
    {
        $clean = SvgSanitizer::clean($svg);

        foreach ($mustBeGone as $needle) {
            self::assertStringNotContainsString($needle, $clean);
        }
        self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $clean);
        self::assertStringContainsString('<svg', $clean);
    }

    public static function stylesThatStay(): iterable
    {
        yield 'plain rules' => ['<style>rect{fill:#f00}</style>', 'rect{fill:#f00}'];
        yield 'a reference into the file' => ['<style>rect{fill:url(#g)}</style>', 'url(#g)'];
        yield 'rules and a comment of the file' => ['<style>rect{fill:#f00}<!-- a note --></style>', 'rect{fill:#f00}'];
        yield 'rules in cdata' => ['<style><![CDATA[rect>circle{fill:#f00}]]></style>', '<![CDATA[rect>circle{fill:#f00}]]>'];
    }

    #[DataProvider('stylesThatStay')]
    public function testKeepsAStyleElementWithOnlyTextThatLoadsNothing(string $style, string $rules): void
    {
        $clean = SvgSanitizer::clean(self::OPEN . $style . '<rect width="1" height="1"/></svg>');

        self::assertStringContainsString('<style', $clean);
        self::assertStringContainsString($rules, $clean);
        self::assertStringNotContainsString('a note', $clean);
    }

    public static function refused(): iterable
    {
        yield 'entity' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "<script>alert(1)</script>">]>' . self::OPEN . '&x;</svg>'];
        yield 'external entity' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]>' . self::OPEN . '&x;</svg>'];
        yield 'entities that grow' => [
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;&b;&b;">]>' . self::OPEN . '<text>&c;</text></svg>',
        ];
        yield 'a document type from outside' => ['<!DOCTYPE svg SYSTEM "http://evil.example/x.dtd">' . self::OPEN . '</svg>'];
        yield 'a document type with a lower case entity' => ['<!doctype svg [<!entity x "y">]>' . self::OPEN . '&x;</svg>'];
        yield 'a document type of another kind' => ['<!DOCTYPE html>' . self::OPEN . '</svg>'];
        yield 'latin-1 declared' => ['<?xml version="1.0" encoding="ISO-8859-1"?>' . self::OPEN . '</svg>'];
        yield 'utf-16 declared' => ['<?xml version="1.0" encoding="UTF-16"?>' . self::OPEN . '</svg>'];
        yield 'invalid utf-8' => [self::OPEN . "<text>caf\xE9</text></svg>"];
        yield 'not an svg root' => ['<html xmlns="http://www.w3.org/1999/xhtml"><script>alert(1)</script></html>'];
        yield 'svg in no namespace' => ['<svg width="1"><script>alert(1)</script></svg>'];
        yield 'svg in another namespace' => ['<svg xmlns="http://example.com/other"><rect/></svg>'];
        yield 'not xml' => ['<svg xmlns="http://www.w3.org/2000/svg"><rect></svg>'];
        yield 'empty' => [''];
        yield 'only white space' => [" \n\t "];
        yield 'only a byte order mark' => ["\xEF\xBB\xBF"];
        yield 'plain text' => ['hello'];
    }

    #[DataProvider('refused')]
    public function testRefusesAFileThatCannotBeCleanedSafely(string $svg): void
    {
        $this->expectException(FileTypeException::class);

        SvgSanitizer::clean($svg);
    }

    public function testAnotherEncodingCannotHideScriptFromTheCheck(): void
    {
        $svg = mb_convert_encoding('<?xml version="1.0"?>' . self::OPEN . '<script>alert(1)</script><rect width="1" height="1"/></svg>', 'UTF-16LE', 'UTF-8');

        try {
            $clean = SvgSanitizer::clean($svg);
        } catch (FileTypeException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::assertTrue(mb_check_encoding($clean, 'UTF-8'));
        self::assertStringNotContainsString('alert', $clean);
        self::assertStringNotContainsString('script', $clean);
    }

    public function testRefusesAnEmptySvgWhenSvgIsAllowedInsteadOfFailing(): void
    {
        $this->useLibrary(['allowSvg' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'blank.svg', "  \n"));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    public function testKeepsANormalDrawingWithGradientsAndReferencesIntact(): void
    {
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100" height="60" viewBox="0 0 100 60">'
            . '<title>A logo</title>'
            . '<defs>'
            . '<linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff0000"/><stop offset="1" stop-color="#0000ff" stop-opacity="0.5"/></linearGradient>'
            . '<radialGradient id="r" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#000"/></radialGradient>'
            . '<clipPath id="c"><rect width="50" height="30"/></clipPath>'
            . '<filter id="f"><feGaussianBlur stdDeviation="2"/></filter>'
            . '<path id="a" d="M0 0L10 10"/>'
            . '<style>.cls{fill:url(#g);stroke:#333}</style>'
            . '</defs>'
            . '<rect class="cls" width="100" height="60" fill="url(#g)" clip-path="url(#c)" filter="url(#f)"/>'
            . '<circle cx="30" cy="30" r="20" fill="url(#r)" style="stroke:#222;stroke-width:2"/>'
            . '<use href="#a" x="5" y="5"/><use xlink:href="#a"/>'
            . '<text x="10" y="50" font-family="Arial" font-size="12">Blockberg &amp; Co. Tiếng Việt</text>'
            . '</svg>';

        $clean = SvgSanitizer::clean($svg);

        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($clean));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
        self::assertSame(2, $xpath->query('//s:linearGradient/s:stop')->length);
        self::assertSame('url(#g)', $xpath->query('//s:rect[@class="cls"]')->item(0)->getAttribute('fill'));
        self::assertSame('url(#c)', $xpath->query('//s:rect[@class="cls"]')->item(0)->getAttribute('clip-path'));
        self::assertSame('url(#f)', $xpath->query('//s:rect[@class="cls"]')->item(0)->getAttribute('filter'));
        self::assertSame('stroke:#222;stroke-width:2', $xpath->query('//s:circle')->item(0)->getAttribute('style'));
        self::assertSame('0.5', $xpath->query('//s:stop')->item(1)->getAttribute('stop-opacity'));
        self::assertSame(1, $xpath->query('//s:feGaussianBlur')->length);
        self::assertSame(1, $xpath->query('//s:style')->length);
        self::assertSame(2, $xpath->query('//s:use')->length);
        self::assertSame('#a', $xpath->query('//s:use')->item(0)->getAttribute('href'));
        self::assertSame('#a', $xpath->query('//s:use')->item(1)->getAttributeNS('http://www.w3.org/1999/xlink', 'href'));
        self::assertSame('Blockberg & Co. Tiếng Việt', $xpath->query('//s:text')->item(0)->textContent);
        self::assertSame('A logo', $xpath->query('//s:title')->item(0)->textContent);
    }

    public function testKeepsASmallPictureInsideAnImage(): void
    {
        $png = base64_encode((string) file_get_contents('data://image/png;base64,' . base64_encode(\Blockberg\Media\Tests\Support\Images::png())));
        $svg = self::OPEN . '<image width="4" height="4" href="data:image/png;base64,' . $png . '"/></svg>';

        self::assertStringContainsString('data:image/png;base64,', SvgSanitizer::clean($svg));
    }

    public function testKeepsThePlainDocumentTypeSomeProgramsWrite(): void
    {
        $svg = '<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'
            . self::OPEN . '<rect width="1" height="1"/></svg>';

        $clean = SvgSanitizer::clean($svg);

        self::assertStringContainsString('<rect', $clean);
        self::assertStringNotContainsString('DOCTYPE', $clean);
    }

    public function testStoresACleanedSvgWhenSvgIsAllowed(): void
    {
        $this->useLibrary(['allowSvg' => true]);
        $evil = '<?xml version="1.0"?>' . self::OPEN . '<script>alert(1)</script><rect width="5" height="5" onclick="alert(2)" fill="red"/></svg>';

        $response = $this->send(Requests::upload('', 'logo.svg', $evil));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('image/svg+xml', $this->decode($response)['mime']);
        $stored = (string) file_get_contents($this->root . '/logo.svg');
        self::assertStringNotContainsString('alert', $stored);
        self::assertStringContainsString('fill="red"', $stored);
    }

    public function testRefusesAnSvgWithAnEntityEvenWhenSvgIsAllowed(): void
    {
        $this->useLibrary(['allowSvg' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', 'bomb.svg', '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "y">]>' . self::OPEN . '&x;</svg>'));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    public function testSendsAStoredSvgWithAPolicyThatForbidsScripts(): void
    {
        $this->put('logo.svg', self::OPEN . '<rect width="1" height="1"/></svg>');
        $this->useLibrary(['allowSvg' => true]);

        $response = $this->send(Requests::get('download', ['path' => 'logo.svg']));

        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertStringContainsString('sandbox', $response->getHeaderLine('Content-Security-Policy'));
        self::assertStringStartsWith('attachment', $response->getHeaderLine('Content-Disposition'));
    }
}
