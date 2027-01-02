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

use Blockberg\Media\Exception\InvalidPathException;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoragePathTest extends TestCase
{
    public function testTheEmptyPathIsTheMediaFolder(): void
    {
        $root = StoragePath::from('');

        self::assertTrue($root->isRoot());
        self::assertTrue($root->equals(StoragePath::root()));
        self::assertSame('', (string) $root);
        self::assertSame('', $root->name());
        self::assertSame('', $root->extension());
        self::assertTrue($root->parent()->isRoot());
    }

    public function testSplitsANestedPath(): void
    {
        $path = StoragePath::from('images/2026/Cat.JPG');

        self::assertSame('Cat.JPG', $path->name());
        self::assertSame('jpg', $path->extension());
        self::assertSame('images/2026', $path->parent()->value);
        self::assertSame('images', $path->parent()->parent()->value);
        self::assertTrue($path->parent()->parent()->parent()->isRoot());
        self::assertFalse($path->isRoot());
    }

    public static function extensions(): iterable
    {
        yield 'plain' => ['a.png', 'png'];
        yield 'upper case' => ['a.PNG', 'png'];
        yield 'last of several' => ['a.tar.gz', 'gz'];
        yield 'none' => ['README', ''];
        yield 'in a folder with a dot' => ['v1.2/README', ''];
    }

    #[DataProvider('extensions')]
    public function testExtensionIsTheLastPartInLowerCase(string $path, string $expected): void
    {
        self::assertSame($expected, StoragePath::from($path)->extension());
    }

    public function testChildAddsAName(): void
    {
        self::assertSame('a', StoragePath::root()->child('a')->value);
        self::assertSame('a/b.png', StoragePath::from('a')->child('b.png')->value);
    }

    public function testChildRefusesAPathInsteadOfAName(): void
    {
        $this->expectException(InvalidPathException::class);

        StoragePath::from('a')->child('b/c');
    }

    public function testChildRefusesAnEmptyName(): void
    {
        $this->expectException(InvalidPathException::class);

        StoragePath::from('a')->child('');
    }

    public function testEqualsComparesTheValue(): void
    {
        self::assertTrue(StoragePath::from('a/b')->equals(StoragePath::from('a/b')));
        self::assertFalse(StoragePath::from('a/b')->equals(StoragePath::from('a/B')));
    }

    public static function containment(): iterable
    {
        yield 'a child' => ['a/b', 'a', true];
        yield 'a deep child' => ['a/b/c/d', 'a', true];
        yield 'itself' => ['a', 'a', true];
        yield 'anything is in the media folder' => ['a/b', '', true];
        yield 'the media folder is in itself' => ['', '', true];
        yield 'a sibling with the same start' => ['ab', 'a', false];
        yield 'a sibling folder with the same start' => ['ab/c', 'a', false];
        yield 'a parent' => ['a', 'a/b', false];
        yield 'other case' => ['A/b', 'a', false];
        yield 'the media folder is not in a folder' => ['', 'a', false];
    }

    #[DataProvider('containment')]
    public function testIsWithin(string $path, string $folder, bool $expected): void
    {
        self::assertSame($expected, StoragePath::from($path)->isWithin(StoragePath::from($folder)));
    }

    public static function casePairs(): iterable
    {
        yield 'the same' => ['a/cat.png', 'a/cat.png', true];
        yield 'plain letters' => ['cat.png', 'Cat.PNG', true];
        yield 'a folder in another case' => ['Album/cat.png', 'album/cat.png', true];
        yield 'letters with marks' => ['Ảnh/Đẹp.png', 'ảnh/đẹp.png', true];
        yield 'other names' => ['cat.png', 'dog.png', false];
        yield 'other marks' => ['ảnh.png', 'ánh.png', false];
        yield 'without the marks' => ['ảnh.png', 'anh.png', false];
        yield 'another folder' => ['a/cat.png', 'b/cat.png', false];
        yield 'a folder and what is in it' => ['a', 'a/cat.png', false];
        yield 'the media folder and a folder' => ['', 'a', false];
    }

    #[DataProvider('casePairs')]
    public function testEqualsIgnoringCase(string $one, string $other, bool $expected): void
    {
        self::assertSame($expected, StoragePath::from($one)->equalsIgnoringCase(StoragePath::from($other)));
        self::assertSame($expected, StoragePath::from($other)->equalsIgnoringCase(StoragePath::from($one)));
    }

    public function testTryFromGivesTheSamePathWhenItIsValid(): void
    {
        self::assertSame('a/b', StoragePath::tryFrom('a/b')?->value);
        self::assertSame('', StoragePath::tryFrom('')?->value);
    }

    public function testAcceptsTheLongestNameAndRefusesOneByteMore(): void
    {
        self::assertSame(200, strlen(StoragePath::from(str_repeat('a', 200))->name()));

        $this->expectException(InvalidPathException::class);

        StoragePath::from(str_repeat('a', 201));
    }

    public function testCountsBytesNotCharactersForTheLengthOfAName(): void
    {
        // 67 characters of 3 bytes each are 201 bytes.
        $this->expectException(InvalidPathException::class);

        StoragePath::from(str_repeat('ế', 67));
    }

    public function testAcceptsAPathOfExactlyTheLongestLength(): void
    {
        $path = implode('/', array_fill(0, 99, str_repeat('a', 9))) . '/' . str_repeat('b', 10);

        self::assertSame(1000, strlen($path));
        self::assertSame($path, StoragePath::from($path)->value);
    }

    public function testRefusesAPathOneByteOverTheLongestLength(): void
    {
        $this->expectException(InvalidPathException::class);

        StoragePath::from(implode('/', array_fill(0, 99, str_repeat('a', 9))) . '/' . str_repeat('b', 11));
    }
}
