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
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Exception\FileTypeException;
use Blockberg\Media\Http\Responder;
use Blockberg\Media\Library\ActionRunner;
use Blockberg\Media\Library\Services;
use Blockberg\Media\Security\FileTypeGuard;
use Blockberg\Media\Security\UrlGuard;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\FakeFetcher;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

final class FileTypeTest extends MediaTestCase
{
    private const SCRIPT = '<?php system($_GET["c"]); ?>';

    public static function refusedUploads(): iterable
    {
        yield 'php code named jpg' => ['photo.jpg', self::SCRIPT];
        yield 'real jpeg named a.php.jpg' => ['a.php.jpg', Images::jpeg()];
        yield 'real jpeg named a.jpg.php' => ['a.jpg.php', Images::jpeg()];
        yield 'real png named shell.php.png' => ['shell.php.png', Images::png()];
        yield 'phtml' => ['a.phtml', self::SCRIPT];
        yield 'php5' => ['a.php5', self::SCRIPT];
        yield 'phar' => ['a.phar', self::SCRIPT];
        yield 'upper case PHP' => ['a.PHP', self::SCRIPT];
        yield 'php with a dot at the end' => ['a.php.', self::SCRIPT];
        yield 'php with a space at the end' => ['a.php ', self::SCRIPT];
        yield 'htaccess' => ['.htaccess', "php_flag engine on\n"];
        yield 'name ending in htaccess' => ['x.htaccess', "php_flag engine on\n"];
        yield 'htaccess inside a double extension' => ['x.htaccess.png', Images::png()];
        yield 'html page' => ['page.html', '<html><script>alert(1)</script></html>'];
        yield 'html named txt' => ['notes.txt', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'];
        yield 'shell script named txt' => ['run.txt', "#!/bin/sh\nrm -rf /\n"];
        yield 'php code named txt' => ['note.txt', self::SCRIPT];
        yield 'js file' => ['a.js', 'alert(1)'];
        yield 'exe' => ['a.exe', "MZ\x90\x00"];
        yield 'jsp' => ['a.jsp', '<% out.println(1); %>'];
        yield 'unknown extension' => ['a.bin', "\x00\x01\x02"];
        yield 'no extension' => ['README', 'text'];
        yield 'png named jpg' => ['a.jpg', Images::png()];
        yield 'jpeg named png' => ['a.png', Images::jpeg()];
        yield 'gif named webp' => ['a.webp', Images::gif()];
        yield 'text named pdf' => ['a.pdf', 'not a pdf at all'];
        yield 'text named mp4' => ['a.mp4', 'not a video'];
        yield 'empty jpg' => ['empty.jpg', ''];
        yield 'empty txt' => ['empty.txt', ''];
        yield 'svg by default' => ['logo.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>'];
        yield 'svg code named png' => ['logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'svg code named txt' => ['logo.txt', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
    }

    #[DataProvider('refusedUploads')]
    public function testRefusesDangerousUploadsAndWritesNothing(string $name, string $content): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', $name, $content));

        self::assertSame(415, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('file_type', $this->decode($response)['code']);
        self::assertSame($before, $this->snapshot(), 'Something was written for a refused upload.');
    }

    public static function acceptedUploads(): iterable
    {
        yield 'jpeg' => ['a.jpg', fn (): string => Images::jpeg(), 'image/jpeg'];
        yield 'jpeg with upper case extension' => ['A.JPEG', fn (): string => Images::jpeg(), 'image/jpeg'];
        yield 'png' => ['a.png', fn (): string => Images::png(), 'image/png'];
        yield 'plain text' => ['a.txt', fn (): string => "hello\n", 'text/plain'];
    }

    #[DataProvider('acceptedUploads')]
    public function testAcceptsTheRightContentForTheExtension(string $name, \Closure $content, string $mime): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::upload('', $name, $content()));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($mime, $this->decode($response)['mime']);
    }

    private const NOT_ARCHIVE = "\x8f\x13\xa7\xc2\x04\x5e\x99\x01\xfe\x30\x77\xab\xcd\x12\x00\x6a\xd4\x58\x93\x21\xee\x07\x3b\xb0";

    public static function officeNames(): iterable
    {
        yield 'docx' => ['report.docx'];
        yield 'xlsx' => ['sheet.xlsx'];
        yield 'pptx' => ['slides.pptx'];
    }

    private function skipUnlessFinfoCallsItData(string $content): void
    {
        if ((new \finfo(FILEINFO_MIME_TYPE))->buffer($content) !== 'application/octet-stream') {
            self::markTestSkipped('This libmagic does not call these bytes application/octet-stream.');
        }
    }

    #[DataProvider('officeNames')]
    public function testRefusesAnOfficeFileThatFinfoCallsDataAndIsNotAZip(string $name): void
    {
        $this->skipUnlessFinfoCallsItData(self::NOT_ARCHIVE);
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::upload('', $name, self::NOT_ARCHIVE));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('officeNames')]
    public function testAcceptsAnOfficeFileThatFinfoCallsDataWhenItStartsAsAZip(string $name): void
    {
        $content = "PK\x03\x04" . self::NOT_ARCHIVE;
        $this->skipUnlessFinfoCallsItData($content);
        $this->useLibrary();

        $response = $this->send(Requests::upload('', $name, $content));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($content, file_get_contents($this->root . '/' . $name));
    }

    public function testRefusesAZipHeaderInTheMiddleOfAnOfficeFile(): void
    {
        $content = self::NOT_ARCHIVE . "PK\x03\x04" . self::NOT_ARCHIVE;
        $this->skipUnlessFinfoCallsItData($content);
        $this->useLibrary();

        $this->assertError($this->send(Requests::upload('', 'late.docx', $content)), 415, 'file_type');
    }

    public static function laterScriptParts(): iterable
    {
        foreach (['phtm', 'cshtm', 'cshtml', 'vbhtm', 'vbhtml', 'cfc', 'cfml', 'lua', 'tcl', 'var', 'asis', 'VAR'] as $part) {
            yield $part => [$part];
        }
    }

    #[DataProvider('laterScriptParts')]
    public function testRefusesANewNameWithAnExtensionThatSomeServersRun(string $part): void
    {
        $this->useLibrary();
        $before = $this->snapshot();

        $middle = $this->send(Requests::upload('', 'notes.' . $part . '.txt', 'hello'));
        $end = $this->send(Requests::upload('', 'notes.' . $part, 'hello'));

        $this->assertError($middle, 415, 'file_type');
        $this->assertError($end, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    /** 1.0.0 stored such names, so these files are listed and sent as before. */
    public function testAFileStoredBeforeKeepsItsNameButANewNameHasToBeClean(): void
    {
        $this->put('notes.var.txt', 'hello');
        $this->useLibrary();

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));
        $download = $this->send(Requests::get('download', ['path' => 'notes.var.txt']));
        $refused = $this->send(Requests::post('rename', ['path' => 'notes.var.txt', 'name' => 'other.var.txt']));
        $renamed = $this->send(Requests::post('rename', ['path' => 'notes.var.txt', 'name' => 'notes.txt']));

        self::assertSame(['notes.var.txt'], array_column($items['files'], 'name'));
        self::assertSame(200, $download->getStatusCode());
        $this->assertError($refused, 415, 'file_type');
        self::assertSame(200, $renamed->getStatusCode(), (string) $renamed->getBody());
        self::assertSame('hello', file_get_contents($this->root . '/notes.txt'));
    }

    public function testAFileStoredBeforeCanBeCopiedAndMoved(): void
    {
        $this->put('old.var.txt', 'hello');
        mkdir($this->root . '/copies');
        mkdir($this->root . '/moved');
        $this->useLibrary();

        $copy = $this->send(Requests::post('copy', ['paths' => ['old.var.txt'], 'target' => 'copies']));
        $move = $this->send(Requests::post('move', ['paths' => ['old.var.txt'], 'target' => 'moved']));

        self::assertSame([200, 200], [$copy->getStatusCode(), $move->getStatusCode()]);
        self::assertFileExists($this->root . '/copies/old.var.txt');
        self::assertFileExists($this->root . '/moved/old.var.txt');
        self::assertFileDoesNotExist($this->root . '/old.var.txt');
    }

    #[DataProvider('laterScriptParts')]
    public function testRefusesSuchANameFromAnAddress(string $part): void
    {
        $fetcher = new FakeFetcher([['status' => 200, 'body' => 'hello']]);
        $services = $this->services(['allowUrl' => true], $fetcher, new UrlGuard(static fn (): array => ['93.184.216.34']));
        $runner = new ActionRunner(new CallbackAccess(static fn (): bool => true), static fn (): Services => $services);
        $before = $this->snapshot();

        try {
            $runner->run(new UploadFromUrl(StoragePath::root(), 'http://example.com/notes.' . $part . '.txt'));
            self::fail('The name was accepted.');
        } catch (FileTypeException $error) {
            // What the API makes of it.
            self::assertSame(415, Responder::error($error)->getStatusCode());
            self::assertSame($before, $this->snapshot());
        }
    }

    public static function dangerousRenames(): iterable
    {
        yield 'to php' => ['cat.png', 'cat.php'];
        yield 'to a script behind a picture name' => ['cat.png', 'cat.php.png'];
        yield 'to a script in front of a picture name' => ['cat.png', 'cat.png.php'];
        yield 'to phtml' => ['cat.png', 'cat.phtml'];
        yield 'to htaccess' => ['cat.png', 'x.htaccess'];
        yield 'to html' => ['cat.png', 'cat.html'];
        yield 'to another type of picture' => ['cat.png', 'cat.jpg'];
        yield 'to a document' => ['cat.png', 'cat.pdf'];
        yield 'to a name without extension' => ['cat.png', 'cat'];
        yield 'to svg' => ['cat.png', 'cat.svg'];
    }

    #[DataProvider('dangerousRenames')]
    public function testRefusesToRenameAFileToAScriptOrAnotherType(string $from, string $to): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => $from, 'name' => $to]));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    public function testStillAllowsRenamingWithinTheSameType(): void
    {
        $this->put('cat.jpg', Images::jpeg());
        $this->useLibrary();

        $response = $this->send(Requests::post('rename', ['path' => 'cat.jpg', 'name' => 'dog.JPEG']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertFileExists($this->root . '/dog.JPEG');
        self::assertFileDoesNotExist($this->root . '/cat.jpg');
    }

    public static function scriptFolderNames(): iterable
    {
        yield 'php' => ['x.php'];
        yield 'phtml' => ['x.phtml'];
        yield 'double extension' => ['x.php.d'];
        yield 'html' => ['site.html'];
        yield 'htaccess' => ['x.htaccess'];
    }

    #[DataProvider('scriptFolderNames')]
    public function testRefusesToCreateAFolderNamedLikeAScript(string $name): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('folder/create', ['folder' => '', 'name' => $name]));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('scriptFolderNames')]
    public function testRefusesToRenameAFolderToTheNameOfAScript(string $name): void
    {
        $this->seedStandard();
        $this->useLibrary();
        $before = $this->snapshot();

        $response = $this->send(Requests::post('rename', ['path' => 'sub', 'name' => $name]));

        $this->assertError($response, 415, 'file_type');
        self::assertSame($before, $this->snapshot());
    }

    public function testNeverListsOrServesAScriptThatWasPutInTheFolderDirectly(): void
    {
        $this->put('backdoor.php', self::SCRIPT);
        $this->put('image.php.jpg', Images::jpeg());
        $this->useLibrary();

        $items = $this->decode($this->send(Requests::get('items', ['folder' => ''])));
        $download = $this->send(Requests::get('download', ['path' => 'backdoor.php']));
        $tricky = $this->send(Requests::get('download', ['path' => 'image.php.jpg']));

        self::assertSame([], $items['files']);
        $this->assertError($download, 404, 'not_found');
        $this->assertError($tricky, 404, 'not_found');
    }

    public function testDoesNotAllowSvgInTheListOfTypesWithoutAllowSvg(): void
    {
        $this->expectException(ConfigException::class);

        new FileTypeGuard(['jpg', 'svg'], false, 1000);
    }

    public function testNamesTheExtensionAsUnknownInsteadOfAllowingIt(): void
    {
        $this->expectException(ConfigException::class);

        new FileTypeGuard(['jpg', 'php'], false, 1000);
    }

    public function testTheListOfTypesCanBeNarrowed(): void
    {
        $this->useLibrary(['extensions' => ['png']]);

        $jpeg = $this->send(Requests::upload('', 'a.jpg', Images::jpeg()));
        $png = $this->send(Requests::upload('', 'a.png', Images::png()));

        $this->assertError($jpeg, 415, 'file_type');
        self::assertSame(200, $png->getStatusCode());
    }
}
