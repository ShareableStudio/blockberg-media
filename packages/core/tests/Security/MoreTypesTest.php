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

use Blockberg\Media\Tests\Support\Files;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\Jpeg;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** The types that are off until `Config` names them, and those an application declares itself. */
final class MoreTypesTest extends MediaTestCase
{
    private const PIECE = 1048576;

    /** What PHP calls application/octet-stream. */
    private const DATA = "\x8f\x13\xa7\xc2\x04\x5e\x99\x01\xfe\x30\x77\xab";

    private const PLAN = ['plan' => ['mime' => 'application/x-plan', 'detected' => ['application/octet-stream'], 'starts' => ['PLN1', "PLN2\0"]]];

    private function assertRefused(string $name, string $content, int $status = 415, string $code = 'file_type'): void
    {
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', $name, $content));

        $this->assertError($response, $status, $code);
        self::assertSame($before, $this->snapshot(), 'Something was written for a refused upload.');
    }

    private function assertStored(string $name, string $content, string $mime): void
    {
        $response = $this->send(Requests::upload('', $name, $content));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($mime, $this->decode($response)['mime']);
        self::assertSame($content, file_get_contents($this->root . '/' . $name));
    }

    // ---- the known types that are off

    public static function types(): iterable
    {
        yield 'doc' => ['doc', Files::doc(), 'application/msword'];
        yield 'xls' => ['xls', Files::xls(), 'application/vnd.ms-excel'];
        yield 'xls of Excel 95' => ['xls', Files::oldXls(), 'application/vnd.ms-excel'];
        yield 'ppt' => ['ppt', Files::ppt(), 'application/vnd.ms-powerpoint'];
        yield 'rtf' => ['rtf', Files::rtf(), 'application/rtf'];
        yield 'zip' => ['zip', Files::zip(), 'application/zip'];
        yield 'zip with nothing in it' => ['zip', Files::emptyZip(), 'application/zip'];
        yield 'rar' => ['rar', Files::rar(), 'application/vnd.rar'];
        yield '7z' => ['7z', Files::sevenZip(), 'application/x-7z-compressed'];
        yield 'bmp' => ['bmp', Images::bmp(), 'image/bmp'];
    }

    #[DataProvider('types')]
    public function testRefusesTheTypeByDefault(string $extension, string $content): void
    {
        $this->useLibrary();

        $this->assertRefused('a.' . $extension, $content);
    }

    #[DataProvider('types')]
    public function testAllowsTheTypeNamedInMoreTypes(string $extension, string $content, string $mime): void
    {
        $this->useLibrary(['moreTypes' => [$extension]]);

        $this->assertStored('a.' . $extension, $content, $mime);
    }

    #[DataProvider('types')]
    public function testAllowsTheTypeNamedInExtensionsAlone(string $extension, string $content, string $mime): void
    {
        $this->useLibrary(['extensions' => [$extension]]);

        $this->assertStored('a.' . $extension, $content, $mime);
        $this->assertRefused('a.png', Images::png());
    }

    public function testMoreTypesStandBesideTheListInExtensions(): void
    {
        $this->useLibrary(['extensions' => ['png'], 'moreTypes' => ['ZIP']]);

        $this->assertStored('a.zip', Files::zip(), 'application/zip');
        $this->assertStored('a.png', Images::png(), 'image/png');
        $this->assertRefused('a.jpg', Images::jpeg());
        $this->assertRefused('a.rar', Files::rar());
    }

    public function testNamingOneTypeDoesNotAllowTheOthers(): void
    {
        $this->useLibrary(['moreTypes' => ['doc']]);

        $this->assertRefused('a.xls', Files::xls());
        $this->assertRefused('a.zip', Files::zip());
    }

    public static function wrongContents(): iterable
    {
        yield 'an installer as doc' => ['doc', Files::msi()];
        yield 'an installer as xls' => ['xls', Files::msi()];
        yield 'an installer as ppt' => ['ppt', Files::msi()];
        yield 'an installer without its class id as doc' => ['doc', Files::container(['Property', 'File'])];
        yield 'ppt as doc' => ['doc', Files::ppt()];
        yield 'xls as doc' => ['doc', Files::xls()];
        yield 'a container with nothing in it as doc' => ['doc', Files::container()];
        yield 'only the first bytes of a container as doc' => ['doc', Files::CONTAINER];
        yield 'the name of the part without the container as doc' => ['doc', "\x8f\x13\xa7" . Files::wide('WordDocument')];
        yield 'the container not at the start as doc' => ['doc', "\x8f\x13\xa7" . Files::doc()];
        yield 'the name of the part in plain letters as doc' => ['doc', Files::container() . 'WordDocument'];
        yield 'docx as doc' => ['doc', Files::office('word/document.xml')];
        yield 'rtf as doc' => ['doc', Files::rtf()];
        yield 'a page as doc' => ['doc', '<html><script>alert(1)</script></html>'];
        yield 'doc as xls' => ['xls', Files::doc()];
        yield 'a container with nothing in it as xls' => ['xls', Files::container()];
        yield 'doc as ppt' => ['ppt', Files::doc()];
        yield 'a container with nothing in it as ppt' => ['ppt', Files::container()];
        yield 'text as rtf' => ['rtf', 'Hello'];
        yield 'doc as rtf' => ['rtf', Files::doc()];
        yield '7z as zip' => ['zip', Files::sevenZip()];
        yield 'rar as zip' => ['zip', Files::rar()];
        yield 'code as zip' => ['zip', '<?php system("id");'];
        yield 'zip as rar' => ['rar', Files::zip()];
        yield 'zip as 7z' => ['7z', Files::zip()];
        yield 'zip as bmp' => ['bmp', Files::zip()];
        yield 'png as bmp' => ['bmp', Images::png()];
        yield 'code as bmp' => ['bmp', '<?php system("id");'];
        yield 'only the first bytes of a bmp' => ['bmp', 'BM'];
    }

    #[DataProvider('wrongContents')]
    public function testRefusesTheContentOfAnotherType(string $extension, string $content): void
    {
        $this->useLibrary(['moreTypes' => ['doc', 'xls', 'ppt', 'rtf', 'zip', 'rar', '7z', 'bmp']]);

        $this->assertRefused('a.' . $extension, $content);
    }

    public static function borders(): iterable
    {
        foreach (['doc' => 'WordDocument', 'xls' => 'Workbook', 'ppt' => 'PowerPoint Document'] as $extension => $part) {
            $length = 2 * strlen($part);
            yield $extension . ', one byte before the border' => [$extension, $part, self::PIECE - 1];
            yield $extension . ', half before the border' => [$extension, $part, self::PIECE - intdiv($length, 2)];
            yield $extension . ', one byte behind the border' => [$extension, $part, self::PIECE - $length + 1];
            yield $extension . ', from the border on' => [$extension, $part, self::PIECE];
            yield $extension . ', across the second border' => [$extension, $part, 2 * self::PIECE - 3];
        }
    }

    /** The content is read in pieces of 1 MB. */
    #[DataProvider('borders')]
    public function testFindsThePartOfAnOfficeFileAcrossTheBorderOfTwoPieces(string $extension, string $part, int $position): void
    {
        $this->useLibrary(['moreTypes' => ['doc', 'xls', 'ppt']]);
        $content = str_pad(Files::CONTAINER, $position, "\0") . Files::wide($part);

        $this->assertStored('large.' . $extension, $content, ['doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint'][$extension]);
    }

    public function testRefusesALargeContainerWithoutThePart(): void
    {
        $this->useLibrary(['moreTypes' => ['doc']]);

        $this->assertRefused('large.doc', str_pad(Files::CONTAINER, 2 * self::PIECE + 5, "\0") . Files::wide('WordDocumen'));
    }

    // ---- types of an application

    public function testAllowsATypeOfItsOwn(): void
    {
        $this->useLibrary(['moreTypes' => ['dwg' => ['mime' => 'image/vnd.dwg']]]);

        $this->assertStored('house.dwg', Files::dwg(), 'image/vnd.dwg');
        $this->assertRefused('house.dwg', Files::zip());
    }

    public static function scriptNames(): iterable
    {
        yield 'php in front' => ['a.php.dwg'];
        yield 'phtml in front' => ['a.phtml.dwg'];
        yield 'upper case' => ['a.PHP.dwg'];
        yield 'var in front' => ['a.var.dwg'];
        yield 'php behind' => ['a.dwg.php'];
    }

    #[DataProvider('scriptNames')]
    public function testRefusesAScriptExtensionBesideATypeOfItsOwn(string $name): void
    {
        $this->useLibrary(['moreTypes' => ['dwg' => ['mime' => 'image/vnd.dwg']]]);

        $this->assertRefused($name, Files::dwg());
    }

    public static function pages(): iterable
    {
        $page = '<b onclick="alert(1)">hi</b>';
        yield 'at once' => [$page];
        yield 'after spaces' => [" \t\r\n\f " . $page];
        yield 'after a byte order mark' => ["\xEF\xBB\xBF" . $page];
        yield 'after a byte order mark and spaces' => ["\xEF\xBB\xBF \n" . $page];
        yield 'after spaces and a byte order mark' => [" \n\xEF\xBB\xBF" . $page];
        yield 'in UTF-16, little end first' => ["\xFF\xFE" . mb_convert_encoding($page, 'UTF-16LE')];
        yield 'in UTF-16, big end first' => ["\xFE\xFF" . mb_convert_encoding($page, 'UTF-16BE')];
        yield 'in UTF-16 after spaces' => ["\xFF\xFE" . mb_convert_encoding(" \n" . $page, 'UTF-16LE')];
        yield 'a drawing after spaces' => ["  \n<svg xmlns=\"http://www.w3.org/2000/svg\" onload=\"alert(1)\"/>"];
    }

    #[DataProvider('pages')]
    public function testRefusesAPageInATypeOfItsOwnThatIsPlainText(string $content): void
    {
        self::assertSame('text/plain', (new \finfo(FILEINFO_MIME_TYPE))->buffer($content), 'PHP sees more than plain text: this proves nothing.');
        $this->useLibrary(['moreTypes' => ['notes' => ['mime' => 'text/plain']]]);

        $this->assertRefused('a.notes', $content);
    }

    public function testAllowsPlainTextWithASmallerThanSignInside(): void
    {
        $this->useLibrary(['moreTypes' => ['notes' => ['mime' => 'text/plain']]]);

        $this->assertStored('a.notes', "1 < 2\n", 'text/plain');
    }

    public static function rightStarts(): iterable
    {
        yield 'the first' => ['PLN1'];
        yield 'the second, with a zero byte' => ["PLN2\0"];
    }

    #[DataProvider('rightStarts')]
    public function testAllowsUnknownDataWithOneOfTheFirstBytes(string $start): void
    {
        $this->useLibrary(['moreTypes' => self::PLAN]);

        $this->assertStored('a.plan', $start . self::DATA, 'application/x-plan');
    }

    public static function wrongStarts(): iterable
    {
        yield 'none of them' => [self::DATA];
        yield 'in lower case' => ['pln1' . self::DATA];
        yield 'later in the file' => [self::DATA . 'PLN1'];
        yield 'only a part of them' => ["\xFFPLN" . self::DATA];
        yield 'a program' => ["MZ\x90\x00" . self::DATA];
    }

    #[DataProvider('wrongStarts')]
    public function testRefusesUnknownDataWithoutTheFirstBytes(string $content): void
    {
        $this->useLibrary(['moreTypes' => self::PLAN]);

        $this->assertRefused('a.plan', $content);
    }

    public static function kinds(): iterable
    {
        yield 'as a picture' => [['mime' => 'image/jpeg', 'kind' => 'image']];
        yield 'as a document' => [['mime' => 'image/jpeg']];
        yield 'under a MIME type of its own' => [['mime' => 'image/x-photo', 'detected' => ['image/jpeg']]];
    }

    #[DataProvider('kinds')]
    public function testChecksThePixelsOfAJpegUnderAnotherExtension(array $type): void
    {
        $this->useLibrary(['maxPixels' => 100, 'moreTypes' => ['jfif' => $type]]);

        $this->assertRefused('big.jfif', Images::jpeg(20, 20), 413, 'too_large');
    }

    #[DataProvider('kinds')]
    public function testRemovesTheLocationFromAJpegUnderAnotherExtension(array $type): void
    {
        $photo = Jpeg::withSegments(Images::jpeg(), Jpeg::exif(6, true));
        self::assertStringContainsString(Jpeg::LOCATION_TEXT, $photo);
        $this->useLibrary(['moreTypes' => ['jfif' => $type]]);

        $response = $this->send(Requests::upload('', 'photo.jfif', $photo));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $stored = (string) file_get_contents($this->root . '/photo.jfif');
        self::assertStringNotContainsString(Jpeg::LOCATION_TEXT, $stored);
        self::assertStringNotContainsString(pack('NN', 10, 1), $stored, 'The degrees are still in the file.');
        self::assertSame([8, 8], Images::size($stored));
    }

    public static function kindsOfPictures(): iterable
    {
        $contents = [
            'image/jpeg' => Images::claimingSize('jpeg', 30000, 30000), 'image/png' => Images::claimingSize('png', 20000, 20000),
            'image/gif' => Images::claimingSize('gif', 65535, 65535), 'image/bmp' => Images::claimingSize('bmp', 20000, 20000),
        ];
        foreach ($contents as $mime => $content) {
            foreach (['image', 'video', 'audio', 'document'] as $kind) {
                yield $mime . ' as ' . $kind => [$mime, $kind, $content];
            }
        }
    }

    #[DataProvider('kindsOfPictures')]
    public function testChecksThePixelsOfAPictureWhateverItsKind(string $mime, string $kind, string $content): void
    {
        $this->useLibrary(['moreTypes' => ['own' => ['mime' => $mime, 'detected' => [$mime, 'image/x-ms-bmp'], 'kind' => $kind]]]);

        $this->assertRefused('big.own', $content, 413, 'too_large');
    }

    public static function unreadablePictures(): iterable
    {
        foreach (['image', 'video', 'audio', 'document'] as $kind) {
            yield 'jpeg as ' . $kind => ['image/jpeg', $kind, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9"];
            yield 'png as ' . $kind => ['image/png', $kind, "\x89PNG\r\n\x1a\n" . str_repeat("\0", 40)];
        }
    }

    #[DataProvider('unreadablePictures')]
    public function testRefusesAPictureWhoseSizeCannotBeReadWhateverItsKind(string $mime, string $kind, string $content): void
    {
        $this->useLibrary(['moreTypes' => ['own' => ['mime' => $mime, 'detected' => [$mime, 'application/octet-stream'], 'starts' => ["\xFF\xD8", "\x89PNG"], 'kind' => $kind]]]);

        $this->assertRefused('broken.own', $content);
    }

    public static function renames(): iterable
    {
        yield 'doc to xls' => ['a.doc', Files::doc(), 'a.xls'];
        yield 'zip to docx' => ['a.zip', Files::zip(), 'a.docx'];
        yield 'zip to rar' => ['a.zip', Files::zip(), 'a.rar'];
        yield 'dwg to doc' => ['a.dwg', Files::dwg(), 'a.doc'];
        yield 'png to dwg' => ['a.png', Images::png(), 'a.dwg'];
        yield 'jfif to jpg' => ['a.jfif', Images::jpeg(), 'a.jpg'];
        yield 'dwg to php' => ['a.dwg', Files::dwg(), 'a.php'];
        yield 'dwg to php behind' => ['a.dwg', Files::dwg(), 'a.php.dwg'];
    }

    #[DataProvider('renames')]
    public function testRefusesToRenameToAnotherType(string $from, string $content, string $to): void
    {
        $this->put($from, $content);
        $this->useLibrary(['moreTypes' => ['doc', 'xls', 'zip', 'rar', 'dwg' => ['mime' => 'image/vnd.dwg'], 'jfif' => ['mime' => 'image/jpeg']]]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => $from, 'name' => $to]));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    public function testRenamesWithinATypeOfItsOwn(): void
    {
        $this->put('a.dwg', Files::dwg());
        $this->useLibrary(['moreTypes' => ['dwg' => ['mime' => 'image/vnd.dwg']]]);

        $response = $this->send(Requests::post('rename', ['path' => 'a.dwg', 'name' => 'b.dwg']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/b.dwg');
    }
}
