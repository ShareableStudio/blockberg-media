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
use Blockberg\Media\Tests\Support\Files;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** A mistake in `moreTypes` must not open the library to files that run: it is refused before anything is stored. */
final class MoreTypesConfigTest extends MediaTestCase
{
    public static function refused(): iterable
    {
        $own = static fn (string $extension, array $type = ['mime' => 'application/x-own']): array => [$extension => $type];
        $scripts = ['php', 'php5', 'phtml', 'phar', 'cgi', 'pl', 'py', 'sh', 'exe', 'jsp', 'asp', 'aspx', 'html', 'htm', 'xhtml', 'shtml', 'js', 'mjs', 'hta', 'htaccess', 'ini', 'phtm', 'aspq', 'jsw', 'jws', 'PHP', 'Html'];
        foreach ($scripts as $extension) {
            yield 'the script extension ' . $extension => [$own($extension), 'could run it'];
        }
        foreach (['svgz', 'xml', 'xsl', 'xslt', 'rss', 'mathml', 'mht', 'eml', 'css', 'swf', 'wasm', 'url', 'lnk', 'scr', 'reg', 'war', 'cshtm', 'vbhtm', 'var', 'asis', 'XML', 'Css', 'Phtm'] as $extension) {
            yield 'the active extension ' . $extension => [$own($extension), 'could run it'];
        }

        $mimes = [
            'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml', 'application/rss+xml', 'image/svg+xml', 'image/svg',
            'text/javascript', 'application/javascript', 'application/ecmascript', 'text/vbscript', 'text/css', 'text/xsl',
            'text/x-php', 'application/x-httpd-php', 'application/x-perl', 'text/x-python', 'text/x-shellscript', 'application/x-sh',
            'application/x-csh', 'application/java-archive', 'application/wasm', 'application/x-shockwave-flash', 'application/hta',
            'multipart/related', 'message/rfc822', 'text/cache-manifest', 'application/x-dosexec', 'application/x-msdownload',
            'application/vnd.microsoft.portable-executable', 'application/x-executable', 'application/x-sharedlib',
            'application/x-mach-binary', 'application/x-msi', 'application/x-msdos-program', 'TEXT/HTML', 'Image/SVG+XML',
        ];
        foreach ($mimes as $mime) {
            yield 'mime ' . $mime => [$own('own', ['mime' => $mime]), 'could run it'];
            yield 'detected ' . $mime => [$own('own', ['mime' => 'application/x-own', 'detected' => ['application/x-own', $mime]]), 'could run it'];
        }

        yield 'svg by its name' => [['svg'], 'allowSvg'];
        yield 'svg by its name in upper case' => [['SVG'], 'allowSvg'];
        yield 'svg as an own type' => [$own('svg', ['mime' => 'image/x-drawing']), 'could run it'];
        yield 'a script by its name' => [['php'], 'not known'];
        yield 'a name nobody knows' => [['dwg'], 'not known'];
        yield 'an empty name' => [[''], 'not known'];

        yield 'a known type again' => [$own('jpg', ['mime' => 'application/x-own']), 'known already'];
        yield 'a known type again in upper case' => [$own('JPG', ['mime' => 'application/x-own']), 'known already'];
        yield 'a known type that is off again' => [$own('zip', ['mime' => 'application/zip']), 'known already'];

        yield 'an unknown key' => [$own('own', ['mime' => 'application/x-own', 'detect' => ['text/html']]), '"detect"'];
        yield 'two unknown keys' => [$own('own', ['mime' => 'application/x-own', 'a' => 1, 'b' => 2]), '"a", "b"'];
        yield 'a key in upper case' => [$own('own', ['MIME' => 'application/x-own']), '"MIME"'];
        yield 'a list without keys' => [$own('own', ['application/x-own']), '"0"'];

        yield 'octet-stream without first bytes' => [$own('own', ['mime' => 'application/octet-stream']), 'starts'];
        yield 'octet-stream among others without first bytes' => [$own('own', ['mime' => 'application/x-own', 'detected' => ['application/x-own', 'application/octet-stream']]), 'starts'];
        yield 'octet-stream with an empty list of first bytes' => [$own('own', ['mime' => 'application/x-own', 'detected' => ['application/octet-stream'], 'starts' => []]), 'starts'];
        yield 'first bytes that are empty' => [$own('own', ['mime' => 'application/x-own', 'detected' => ['application/octet-stream'], 'starts' => ['OWN', '']]), 'starts'];
        yield 'first bytes that are a number' => [$own('own', ['mime' => 'application/x-own', 'starts' => [1]]), 'starts'];
        yield 'first bytes that are no list' => [$own('own', ['mime' => 'application/x-own', 'starts' => 'OWN']), 'starts'];

        yield 'no MIME type' => [$own('own', []), 'MIME type'];
        yield 'a MIME type that is none' => [$own('own', ['mime' => 'own']), 'MIME type'];
        yield 'any MIME type' => [$own('own', ['mime' => '*/*']), 'MIME type'];
        yield 'a MIME type with a parameter' => [$own('own', ['mime' => 'text/plain; charset=utf-8']), 'MIME type'];
        yield 'a MIME type with a new line' => [$own('own', ['mime' => "text/plain\n"]), 'MIME type'];
        yield 'a list as MIME type' => [$own('own', ['mime' => ['text/plain']]), 'MIME type'];
        yield 'detected as a text' => [$own('own', ['mime' => 'text/plain', 'detected' => 'text/plain']), 'list of MIME types'];
        yield 'detected with nothing in it' => [$own('own', ['mime' => 'text/plain', 'detected' => []]), 'list of MIME types'];
        yield 'an unknown kind' => [$own('own', ['mime' => 'text/plain', 'kind' => 'folder']), 'kind'];
        yield 'no list at all' => [['own' => true], 'MIME type'];
        yield 'an extension with a dot' => [$own('.own'), 'not an extension'];
        yield 'two extensions' => [$own('php.own'), 'not an extension'];
        yield 'an extension with a slash' => [$own('a/own'), 'not an extension'];
        yield 'an extension with a new line' => [$own("own\n"), 'not an extension'];
        yield 'an extension of digits' => [$own('123'), 'not an extension'];
        yield 'an empty extension' => [$own(''), 'not an extension'];
        yield 'an extension that is too long' => [$own(str_repeat('a', 17)), 'not an extension'];
    }

    #[DataProvider('refused')]
    public function testRefusesTheSettingAndStoresNothing(array $moreTypes, string $message): void
    {
        $this->useLibrary(['moreTypes' => $moreTypes]);
        $before = $this->snapshot();

        try {
            $this->send(Requests::upload('', 'a.txt', 'hello'));
            self::fail('The setting was accepted.');
        } catch (ConfigException $error) {
            self::assertStringContainsString($message, $error->getMessage());
            self::assertSame($before, $this->snapshot());
        }
    }

    public function testSvgStaysOutOfMoreTypesAlsoWithAllowSvg(): void
    {
        $this->useLibrary(['allowSvg' => true, 'moreTypes' => ['svg']]);

        $this->expectException(ConfigException::class);

        $this->send(Requests::get('config'));
    }

    public static function allowed(): iterable
    {
        $template = 'application/vnd.openxmlformats-officedocument.wordprocessingml.template';
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        yield 'eps, whose MIME type ends like that of a script' => ['eps', ['mime' => 'application/postscript'], "%!PS-Adobe-3.0 EPSF-3.0\n%%EOF\n"];
        yield 'dotx, whose MIME type has xml in it' => ['dotx', ['mime' => $template, 'detected' => [$template, $word]], Files::office('word/document.xml')];
        yield 'dwg' => ['dwg', ['mime' => 'image/vnd.dwg'], Files::dwg()];
        yield 'an extension in upper case' => ['DWG', ['mime' => 'image/vnd.dwg'], Files::dwg()];
        yield 'an extension with a digit' => ['3gp', ['mime' => 'video/3gpp', 'detected' => ['video/3gpp', 'video/mp4'], 'kind' => 'video'], Files::movie('isom')];
        yield 'octet-stream with first bytes' => ['own', ['mime' => 'application/octet-stream', 'starts' => ['OWN1']], "OWN1\x8f\x13\xa7\xc2\x04\x5e\x99\x01"];
    }

    #[DataProvider('allowed')]
    public function testStillAcceptsAHarmlessType(string $extension, array $type, string $content): void
    {
        $this->useLibrary(['moreTypes' => [$extension => $type]]);

        $response = $this->send(Requests::upload('', 'a.' . strtolower($extension), $content));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($type['mime'], $this->decode($response)['mime']);
    }
}
