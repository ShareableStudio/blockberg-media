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

use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;

/** A wrong kind of value is an input error: 422, never a PHP error or a warning. */
final class InputTypesTest extends MediaTestCase
{
    public static function wrongGetValues(): iterable
    {
        yield 'items: folder as a list' => ['items', ['folder' => ['a']]];
        yield 'items: search as a list' => ['items', ['folder' => '', 'search' => ['a']]];
        yield 'items: type as a list of lists' => ['items', ['folder' => '', 'type' => [['image']]]];
        yield 'items: type as a list of numbers' => ['items', ['folder' => '', 'type' => [1, 2]]];
        yield 'items: sort as a list' => ['items', ['folder' => '', 'sort' => ['name']]];
        yield 'items: unknown sort' => ['items', ['folder' => '', 'sort' => 'colour']];
        yield 'items: descending maybe' => ['items', ['folder' => '', 'descending' => 'maybe']];
        yield 'items: descending a list' => ['items', ['folder' => '', 'descending' => ['1']]];
        yield 'items: page text' => ['items', ['folder' => '', 'page' => 'abc']];
        yield 'items: page a list' => ['items', ['folder' => '', 'page' => ['1']]];
        yield 'items: page a decimal' => ['items', ['folder' => '', 'page' => '1.5']];
        yield 'items: page zero' => ['items', ['folder' => '', 'page' => '0']];
        yield 'items: page negative' => ['items', ['folder' => '', 'page' => '-3']];
        yield 'items: perPage text' => ['items', ['folder' => '', 'perPage' => 'many']];
        yield 'items: perPage zero' => ['items', ['folder' => '', 'perPage' => '0']];
        yield 'items: perPage 201' => ['items', ['folder' => '', 'perPage' => '201']];
        yield 'items: perPage a list' => ['items', ['folder' => '', 'perPage' => ['5']]];
        yield 'folders: folder as a list' => ['folders', ['folder' => ['a']]];
        yield 'thumbnail: path as a list' => ['thumbnail', ['path' => ['cat.png']]];
        yield 'thumbnail: no path' => ['thumbnail', []];
        yield 'thumbnail: size text' => ['thumbnail', ['path' => 'cat.png', 'size' => 'big']];
        yield 'thumbnail: size not offered' => ['thumbnail', ['path' => 'cat.png', 'size' => '999']];
        yield 'thumbnail: size zero' => ['thumbnail', ['path' => 'cat.png', 'size' => '0']];
        yield 'thumbnail: size a list' => ['thumbnail', ['path' => 'cat.png', 'size' => ['160']]];
        yield 'download: path as a list' => ['download', ['path' => ['cat.png']]];
        yield 'download: no path' => ['download', []];
        yield 'download: empty path' => ['download', ['path' => '']];
    }

    #[DataProvider('wrongGetValues')]
    public function testRefusesAWrongValueInTheAddress(string $route, array $query): void
    {
        $this->seedStandard();
        $this->useLibrary();

        $response = $this->send(Requests::get($route, $query));

        $this->assertError($response, 422, 'invalid_input');
    }

    public static function wrongPostValues(): iterable
    {
        yield 'upload-url: url as a list' => ['upload-url', ['folder' => '', 'url' => ['http://example.com/a.png']]];
        yield 'upload-url: folder as a list' => ['upload-url', ['folder' => ['a'], 'url' => 'http://example.com/a.png']];
        yield 'folder/create: name as a list' => ['folder/create', ['folder' => '', 'name' => ['x']]];
        yield 'folder/create: folder as a list' => ['folder/create', ['folder' => ['x'], 'name' => 'x']];
        yield 'rename: path as a list' => ['rename', ['path' => ['cat.png'], 'name' => 'x.png']];
        yield 'rename: name as a list' => ['rename', ['path' => 'cat.png', 'name' => ['x.png']]];
        yield 'rename: no path' => ['rename', ['name' => 'x.png']];
        yield 'move: paths as text' => ['move', ['paths' => 'cat.png', 'target' => 'sub']];
        yield 'move: paths as numbers' => ['move', ['paths' => [1, 2], 'target' => 'sub']];
        yield 'move: paths as lists' => ['move', ['paths' => [['cat.png']], 'target' => 'sub']];
        yield 'move: paths as an object with a list' => ['move', ['paths' => ['a' => ['cat.png']], 'target' => 'sub']];
        yield 'move: no paths' => ['move', ['target' => 'sub']];
        yield 'move: empty paths' => ['move', ['paths' => [], 'target' => 'sub']];
        yield 'move: target as a list' => ['move', ['paths' => ['cat.png'], 'target' => ['sub']]];
        yield 'copy: paths as text' => ['copy', ['paths' => 'cat.png', 'target' => 'sub']];
        yield 'copy: no paths' => ['copy', ['target' => 'sub']];
        yield 'delete: paths as text' => ['delete', ['paths' => 'cat.png']];
        yield 'delete: paths as a number' => ['delete', ['paths' => 5]];
        yield 'delete: paths as nulls' => ['delete', ['paths' => [null]]];
        yield 'delete: paths as booleans' => ['delete', ['paths' => [true]]];
        yield 'delete: no paths' => ['delete', []];
        yield 'delete: empty paths' => ['delete', ['paths' => []]];
        yield 'delete: the media folder' => ['delete', ['paths' => ['']]];
        yield 'details: alt as a list' => ['details', ['path' => 'cat.png', 'alt' => ['x'], 'caption' => '']];
        yield 'details: caption as a list' => ['details', ['path' => 'cat.png', 'alt' => '', 'caption' => ['x']]];
        yield 'details: alt as an object' => ['details', ['path' => 'cat.png', 'alt' => ['a' => 'b'], 'caption' => '']];
        yield 'details: path as a list' => ['details', ['path' => ['cat.png'], 'alt' => '']];
        yield 'details: invalid utf-8' => ['details', ['path' => 'cat.png', 'alt' => "caf\xE9", 'caption' => '']];
        yield 'details: 2001 characters' => ['details', ['path' => 'cat.png', 'alt' => str_repeat('a', 2001), 'caption' => '']];
        yield 'details: 2001 multibyte characters' => ['details', ['path' => 'cat.png', 'alt' => str_repeat('ế', 2001), 'caption' => '']];
        yield 'image/edit: rotate text' => ['image/edit', ['path' => 'cat.png', 'rotate' => 'left']];
        yield 'image/edit: rotate 45' => ['image/edit', ['path' => 'cat.png', 'rotate' => '45']];
        yield 'image/edit: rotate a list' => ['image/edit', ['path' => 'cat.png', 'rotate' => ['90']]];
        yield 'image/edit: rotate negative' => ['image/edit', ['path' => 'cat.png', 'rotate' => '-90']];
        yield 'image/edit: flip maybe' => ['image/edit', ['path' => 'cat.png', 'rotate' => '90', 'flipHorizontal' => 'maybe']];
        yield 'image/edit: flip a list' => ['image/edit', ['path' => 'cat.png', 'flipVertical' => ['1']]];
        yield 'image/edit: asCopy a list' => ['image/edit', ['path' => 'cat.png', 'rotate' => '90', 'asCopy' => ['1']]];
        yield 'image/edit: crop as text' => ['image/edit', ['path' => 'cat.png', 'crop' => 'all']];
        yield 'image/edit: crop with text' => ['image/edit', ['path' => 'cat.png', 'crop' => ['x' => 'a', 'y' => 0, 'width' => 2, 'height' => 2]]];
        yield 'image/edit: crop with a list' => ['image/edit', ['path' => 'cat.png', 'crop' => ['x' => [0], 'y' => 0, 'width' => 2, 'height' => 2]]];
        yield 'image/edit: crop missing a side' => ['image/edit', ['path' => 'cat.png', 'crop' => ['x' => 0, 'y' => 0, 'width' => 2]]];
        yield 'image/edit: crop negative' => ['image/edit', ['path' => 'cat.png', 'crop' => ['x' => -1, 'y' => 0, 'width' => 2, 'height' => 2]]];
        yield 'image/edit: crop empty' => ['image/edit', ['path' => 'cat.png', 'crop' => ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 2]]];
        yield 'image/edit: maxWidth text' => ['image/edit', ['path' => 'cat.png', 'maxWidth' => 'wide']];
        yield 'image/edit: maxWidth zero' => ['image/edit', ['path' => 'cat.png', 'maxWidth' => '0']];
        yield 'image/edit: maxHeight negative' => ['image/edit', ['path' => 'cat.png', 'maxHeight' => '-4']];
        yield 'image/edit: maxHeight a list' => ['image/edit', ['path' => 'cat.png', 'maxHeight' => ['4']]];
        yield 'image/edit: nothing to change' => ['image/edit', ['path' => 'cat.png']];
    }

    #[DataProvider('wrongPostValues')]
    public function testRefusesAWrongValueInAForm(string $route, array $fields): void
    {
        $this->seedStandard();
        $this->useLibrary(['allowUrl' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::post($route, $fields));

        $this->assertError($response, 422, 'invalid_input');
        self::assertSame($before, $this->snapshot());
    }

    /** Invalid UTF-8 cannot be written as JSON, so that case is only a form. */
    public static function wrongJsonValues(): iterable
    {
        foreach (self::wrongPostValues() as $label => $case) {
            if (!str_contains($label, 'invalid utf-8')) {
                yield $label => $case;
            }
        }
    }

    #[DataProvider('wrongJsonValues')]
    public function testRefusesTheSameWrongValueInJson(string $route, array $fields): void
    {
        $this->seedStandard();
        $this->useLibrary(['allowUrl' => true]);
        $before = $this->snapshot();

        $response = $this->send(Requests::json($route, $fields));

        $this->assertError($response, 422, 'invalid_input');
        self::assertSame($before, $this->snapshot());
    }

    public function testAnUploadWithoutAFileIsAnInputError(): void
    {
        $this->useLibrary();

        $this->assertError($this->send(Requests::post('upload', ['folder' => ''])), 422, 'invalid_input');
        $this->assertError($this->send(Requests::json('upload', ['folder' => ''])), 422, 'invalid_input');
    }

    public function testAnUploadFieldThatIsNotAFileIsAnInputError(): void
    {
        $this->useLibrary();

        $request = Requests::post('upload', ['folder' => '', 'file' => 'text']);

        $this->assertError($this->send($request), 422, 'invalid_input');
    }

    public function testNumbersMayBeWrittenAsTextOrAsNumbersInJson(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $this->useLibrary();

        $text = $this->send(Requests::json('image/edit', ['path' => 'cat.png', 'rotate' => '90']));
        $number = $this->send(Requests::json('image/edit', ['path' => 'cat.png', 'rotate' => 90, 'asCopy' => true]));

        self::assertSame(200, $text->getStatusCode(), (string) $text->getBody());
        self::assertSame(200, $number->getStatusCode(), (string) $number->getBody());
    }

    public function testFlagsMayBeWrittenInSeveralWays(): void
    {
        $this->put('cat.png', Images::png(8, 4));
        $this->useLibrary();

        foreach ([true, 1, '1', 'true', 'yes', 'on'] as $value) {
            $response = $this->send(Requests::json('image/edit', ['path' => 'cat.png', 'flipHorizontal' => $value, 'asCopy' => true]));
            self::assertSame(200, $response->getStatusCode(), var_export($value, true) . ' ' . $response->getBody());
        }
    }
}
