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
use Blockberg\Media\Library\FileName;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileNameTest extends TestCase
{
    public static function names(): iterable
    {
        yield 'a normal name' => ['cat.jpg', 'cat.jpg'];
        yield 'extension in lower case' => ['Cat.JPG', 'Cat.jpg'];
        yield 'a folder in front' => ['holiday/cat.png', 'cat.png'];
        yield 'a windows path' => ['C:\\Users\\me\\cat.png', 'cat.png'];
        yield 'traversal in front' => ['../../etc/cat.png', 'cat.png'];
        yield 'both slashes' => ['a/b\\c.png', 'c.png'];
        yield 'characters windows does not allow' => ['a:b*c?"d<e>f|g.png', 'a-b-c-d-e-f-g.png'];
        yield 'percent and hash' => ['100%#1.png', '100-1.png'];
        yield 'control characters' => ["tab\there\x01.png", 'tab-here-.png'];
        yield 'direction override' => ["a\u{202E}b.png", 'a-b.png'];
        yield 'many spaces' => ['a    b   c.png', 'a b c.png'];
        yield 'spaces and dots around' => ['  .. cat ..  .png', 'cat.png'];
        yield 'only an extension' => ['.png', 'file.png'];
        yield 'a hidden name' => ['.htaccess', 'file.htaccess'];
        yield 'nothing' => ['', 'file'];
        yield 'only dots' => ['...', 'file'];
        yield 'no extension' => ['README', 'README'];
        yield 'a dot at the end' => ['cat.', 'cat'];
        yield 'several extensions keep the middle one' => ['a.php.jpg', 'a.php.jpg'];
        yield 'vietnamese' => ['Ảnh đẹp nhất.PNG', 'Ảnh đẹp nhất.png'];
        yield 'a space before the extension' => ['cat .png', 'cat.png'];
    }

    #[DataProvider('names')]
    public function testCleansAnUploadedName(string $name, string $expected): void
    {
        self::assertSame($expected, FileName::clean($name));
    }

    #[DataProvider('names')]
    public function testACleanNameIsAlwaysAValidPathName(string $name): void
    {
        self::assertNotNull(StoragePath::tryFrom(FileName::clean($name)));
    }

    public function testShortensALongNameWithoutBreakingACharacter(): void
    {
        $clean = FileName::clean(str_repeat('ế', 100) . '.png');

        self::assertTrue(mb_check_encoding($clean, 'UTF-8'));
        self::assertSame(str_repeat('ế', 40) . '.png', $clean);
    }

    public function testReplacesInvalidUtf8WithoutFailing(): void
    {
        $clean = FileName::clean("caf\xE9 \xFF.png");

        self::assertTrue(mb_check_encoding($clean, 'UTF-8'));
        self::assertStringEndsWith('.png', $clean);
        self::assertNotNull(StoragePath::tryFrom($clean));
    }

    public function testFreeKeepsAFreeName(): void
    {
        $wanted = StoragePath::from('pics/cat.jpg');

        self::assertSame('pics/cat.jpg', FileName::free($wanted, static fn (): bool => false)->value);
    }

    public static function taken(): iterable
    {
        yield 'the first is taken' => [['pics/cat.jpg'], 'pics/cat-2.jpg'];
        yield 'two are taken' => [['pics/cat.jpg', 'pics/cat-2.jpg'], 'pics/cat-3.jpg'];
        yield 'a gap is filled' => [['pics/cat.jpg', 'pics/cat-3.jpg'], 'pics/cat-2.jpg'];
    }

    #[DataProvider('taken')]
    public function testFreeCountsUpBeforeTheExtension(array $taken, string $expected): void
    {
        $wanted = StoragePath::from('pics/cat.jpg');

        $free = FileName::free($wanted, static fn (StoragePath $path): bool => in_array($path->value, $taken, true));

        self::assertSame($expected, $free->value);
    }

    public function testFreeWorksWithoutAnExtensionAndInTheMediaFolder(): void
    {
        $free = FileName::free(StoragePath::from('README'), static fn (StoragePath $path): bool => $path->value === 'README');

        self::assertSame('README-2', $free->value);
    }

    public function testFreeGivesUpAfterAThousandNames(): void
    {
        $this->expectException(InvalidPathException::class);

        FileName::free(StoragePath::from('cat.jpg'), static fn (): bool => true);
    }

    public function testFreeUsesTheThousandthNameButNotMore(): void
    {
        $free = FileName::free(
            StoragePath::from('cat.jpg'),
            static fn (StoragePath $path): bool => $path->value !== 'cat-1000.jpg',
        );

        self::assertSame('cat-1000.jpg', $free->value);
    }
}
