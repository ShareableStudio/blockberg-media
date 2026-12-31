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

use Blockberg\Media\Tests\Support\Files;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** What the screens are told about the types, and that the types of 1.0.0 are what they were. */
final class MoreTypesTest extends MediaTestCase
{
    private const DEFAULTS = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'],
        'video' => ['mp4', 'm4v', 'webm', 'mov'],
        'audio' => ['mp3', 'm4a', 'ogg', 'wav'],
        'document' => ['pdf', 'txt', 'csv', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'],
    ];

    private function settings(array $options = []): array
    {
        $this->useLibrary($options);

        return $this->decode($this->send(Requests::get('config')));
    }

    public function testTheSettingsListTheTypesOf100ByDefault(): void
    {
        self::assertSame(self::DEFAULTS, $this->settings()['types']);
    }

    public function testTheSettingsListTheNewTypesByKind(): void
    {
        $types = $this->settings(['moreTypes' => [
            'doc', 'xls', 'ppt', 'rtf', 'zip', 'rar', '7z', 'bmp',
            'dwg' => ['mime' => 'image/vnd.dwg'],
            'flac' => ['mime' => 'audio/flac', 'kind' => 'audio'],
            'mkv' => ['mime' => 'video/x-matroska', 'kind' => 'video'],
        ]])['types'];

        self::assertSame([...self::DEFAULTS['image'], 'bmp'], $types['image']);
        self::assertSame([...self::DEFAULTS['video'], 'mkv'], $types['video']);
        self::assertSame([...self::DEFAULTS['audio'], 'flac'], $types['audio']);
        self::assertSame([...self::DEFAULTS['document'], 'doc', 'xls', 'ppt', 'rtf', 'zip', 'rar', '7z', 'dwg'], $types['document']);
    }

    public function testABmpIsNotOfferedForEditing(): void
    {
        $settings = $this->settings(['moreTypes' => ['bmp']]);

        self::assertContains('bmp', $settings['types']['image']);
        self::assertSame(['image/jpeg', 'image/png', 'image/gif', 'image/webp'], $settings['editable']);
    }

    public function testABmpHasASizeButNoThumbnailAndNoEditor(): void
    {
        $bmp = Images::bmp(6, 5);
        $this->useLibrary(['moreTypes' => ['bmp']]);

        $file = $this->decode($this->send(Requests::upload('', 'a.bmp', $bmp)));
        $thumbnail = $this->send(Requests::get('thumbnail', ['path' => 'a.bmp', 'size' => '160']));
        $edit = $this->send(Requests::post('image/edit', ['path' => 'a.bmp', 'rotate' => '90']));

        self::assertSame(['image', 6, 5], [$file['type'], $file['width'], $file['height']]);
        $this->assertError($thumbnail, 422, 'image');
        $this->assertError($edit, 422, 'image');
        self::assertSame($bmp, file_get_contents($this->root . '/a.bmp'));
    }

    public function testAnswersWithTheKindAnApplicationGave(): void
    {
        $this->useLibrary(['moreTypes' => ['3gp' => ['mime' => 'video/3gpp', 'detected' => ['video/3gpp', 'video/mp4'], 'kind' => 'video']]]);

        $file = $this->decode($this->send(Requests::upload('', 'a.3gp', Files::movie('isom'))));

        self::assertSame(['video', 'video/3gpp'], [$file['type'], $file['mime']]);
    }

    public static function filesOf100(): iterable
    {
        yield 'jpg' => ['a.jpg', fn (): string => Images::jpeg()];
        yield 'jpeg' => ['a.jpeg', fn (): string => Images::jpeg()];
        yield 'png' => ['a.png', fn (): string => Images::png()];
        yield 'gif' => ['a.gif', fn (): string => Images::gif()];
        yield 'webp' => ['a.webp', fn (): string => Images::webp()];
        yield 'avif' => ['a.avif', fn (): string => Images::avif()];
        yield 'mp4' => ['a.mp4', fn (): string => Files::movie('isom')];
        yield 'm4v' => ['a.m4v', fn (): string => Files::movie('M4V ')];
        yield 'mov' => ['a.mov', fn (): string => Files::movie('qt  ')];
        yield 'webm' => ['a.webm', fn (): string => Files::webm()];
        yield 'mp3' => ['a.mp3', fn (): string => Files::mp3()];
        yield 'm4a' => ['a.m4a', fn (): string => Files::movie('M4A ')];
        yield 'ogg' => ['a.ogg', fn (): string => Files::ogg()];
        yield 'wav' => ['a.wav', fn (): string => Files::wav()];
        yield 'pdf' => ['a.pdf', fn (): string => Files::pdf()];
        yield 'txt' => ['a.txt', fn (): string => "hello\n"];
        yield 'txt that starts with a smaller than sign' => ['a.txt', fn (): string => "<- the way back\n"];
        yield 'csv' => ['a.csv', fn (): string => "a,b\n1,2\n"];
        yield 'csv that starts with a smaller than sign' => ['a.csv', fn (): string => "<5,>5\n1,2\n"];
        yield 'docx' => ['a.docx', fn (): string => Files::office('word/document.xml')];
        yield 'xlsx' => ['a.xlsx', fn (): string => Files::office('xl/workbook.xml')];
        yield 'pptx' => ['a.pptx', fn (): string => Files::office('ppt/presentation.xml')];
        yield 'docx that PHP knows only as a zip' => ['a.docx', fn (): string => Files::zip()];
        yield 'odt' => ['a.odt', fn (): string => Files::openDocument('text')];
        yield 'ods' => ['a.ods', fn (): string => Files::openDocument('spreadsheet')];
        yield 'odp' => ['a.odp', fn (): string => Files::openDocument('presentation')];
    }

    #[DataProvider('filesOf100')]
    public function testStillAcceptsWhat100Accepted(string $name, \Closure $content): void
    {
        if ($name === 'a.avif' && !function_exists('imageavif')) {
            self::markTestSkipped('GD without AVIF is needed to make the file.');
        }
        $bytes = $content();
        $this->useLibrary();

        $response = $this->send(Requests::upload('', $name, $bytes));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/' . $name);
        if (!str_starts_with($name, 'a.jp')) {
            self::assertSame($bytes, file_get_contents($this->root . '/' . $name));
        }
    }

    public static function officeNames(): iterable
    {
        yield 'docx' => ['a.docx'];
        yield 'xlsx' => ['a.xlsx'];
        yield 'pptx' => ['a.pptx'];
    }

    /** The one thing that 1.0.0 accepted and this version does not. */
    #[DataProvider('officeNames')]
    public function testRefusesAnEmptyZipNamedAsAnOfficeFile(string $name): void
    {
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', $name, Files::emptyZip()));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }
}
