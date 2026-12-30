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

use Blockberg\Media\Library\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    public static function vietnameseLetters(): iterable
    {
        yield 'a' => ['àáảãạ', 'aaaaa'];
        yield 'a with a breve' => ['ăằắẳẵặ', 'aaaaaa'];
        yield 'a with a hat' => ['âầấẩẫậ', 'aaaaaa'];
        yield 'e' => ['èéẻẽẹ', 'eeeee'];
        yield 'e with a hat' => ['êềếểễệ', 'eeeeee'];
        yield 'i' => ['ìíỉĩị', 'iiiii'];
        yield 'o' => ['òóỏõọ', 'ooooo'];
        yield 'o with a hat' => ['ôồốổỗộ', 'oooooo'];
        yield 'o with a horn' => ['ơờớởỡợ', 'oooooo'];
        yield 'u' => ['ùúủũụ', 'uuuuu'];
        yield 'u with a horn' => ['ưừứửữự', 'uuuuuu'];
        yield 'y' => ['ỳýỷỹỵ', 'yyyyy'];
        yield 'd with a bar, lower case' => ['đ', 'd'];
        yield 'd with a bar, upper case' => ['Đ', 'd'];
        yield 'upper case with marks' => ['ẢẠẶẬỀỆỖỘỜỢỪỰỶỴ', 'aaaaeeoooouuyy'];
    }

    #[DataProvider('vietnameseLetters')]
    public function testTurnsVietnameseLettersIntoPlainOnes(string $given, string $expected): void
    {
        self::assertSame($expected, Slug::folder($given));
    }

    public static function names(): iterable
    {
        yield 'a vietnamese file' => ['Ảnh Đẹp.JPG', 'anh-dep.jpg'];
        yield 'a vietnamese sentence' => ['Tiếng Việt: Bài học số 1.png', 'tieng-viet-bai-hoc-so-1.png'];
        yield 'spaces' => ['my holiday photo.png', 'my-holiday-photo.png'];
        yield 'several spaces' => ['a   b.png', 'a-b.png'];
        yield 'underscores' => ['my_holiday_photo.png', 'my-holiday-photo.png'];
        yield 'dots in the base name' => ['v1.2.final.png', 'v1-2-final.png'];
        yield 'a script name inside a picture name' => ['a.php.jpg', 'a-php.jpg'];
        yield 'german sharp s' => ['Straße.png', 'strasse.png'];
        yield 'german umlauts' => ['Müller Größe.png', 'muller-grosse.png'];
        yield 'dashes at the edges' => ['--cat--.png', 'cat.png'];
        yield 'punctuation' => ['hello, world (1).png', 'hello-world-1.png'];
        yield 'upper case extension' => ['CAT.PNG', 'cat.png'];
        yield 'nothing left of the base' => ['!!!.jpg', 'file.jpg'];
        yield 'only symbols and an extension' => ['@#$%.png', 'file.png'];
        yield 'an extension only' => ['.png', 'file.png'];
        yield 'digits stay' => ['2026-05-01 photo.jpg', '2026-05-01-photo.jpg'];
        yield 'an already clean name' => ['anh-dep.jpg', 'anh-dep.jpg'];
        yield 'no extension' => ['Ảnh Đẹp', 'anh-dep'];
    }

    #[DataProvider('names')]
    public function testWritesAFileNameForCleanAddresses(string $given, string $expected): void
    {
        self::assertSame($expected, Slug::file($given));
    }

    public static function decomposed(): iterable
    {
        yield 'a vietnamese name' => ['Ảnh Đẹp.JPG', 'anh-dep.jpg'];
        yield 'letters with several marks' => ['Tiếng Việt.png', 'tieng-viet.png'];
        yield 'german' => ['Müller.png', 'muller.png'];
        yield 'french' => ['Café Crème.png', 'cafe-creme.png'];
    }

    #[DataProvider('decomposed')]
    public function testGivesTheSameNameForTheLettersAsMacosSendsThem(string $composed, string $expected): void
    {
        if (!class_exists(\Normalizer::class)) {
            self::markTestSkipped('Making the decomposed form needs the intl extension; the next test writes it by hand.');
        }
        $decomposed = (string) \Normalizer::normalize($composed, \Normalizer::FORM_D);

        self::assertNotSame($composed, $decomposed);
        self::assertSame($expected, Slug::file($decomposed));
    }

    public function testDecomposedLettersAreHandledWithoutIntlToo(): void
    {
        // "A", combining hook above, "n", "h" (ả) and so on, written as bytes so no extension is needed to make them.
        $decomposed = "A\u{0309}nh \u{0110}e\u{0323}p.JPG";

        self::assertSame('anh-dep.jpg', Slug::file($decomposed));
    }

    public function testKeepsAnotherScriptWhenItCannotBeConverted(): void
    {
        if (class_exists(\Transliterator::class)) {
            self::markTestSkipped('This server has intl, which converts other scripts.');
        }

        self::assertSame('日本語-写真.jpg', Slug::file('日本語 写真.JPG'));
        self::assertSame('привет-мир.png', Slug::file('Привет Мир.png'));
    }

    public function testNeverGivesAFileWithoutAName(): void
    {
        foreach (['.jpg', '!!!.jpg', '...png', '---.---.gif', "\x01\x02.png"] as $given) {
            self::assertMatchesRegularExpression('/^file\.[a-z]+$/', Slug::file($given), $given);
        }
    }

    public function testAFileNameWithNothingLeftAndNoExtensionIsFile(): void
    {
        self::assertSame('file', Slug::file('!!!'));
        self::assertSame('file', Slug::file(''));
    }

    public function testAFolderNameWithNothingLeftIsEmpty(): void
    {
        self::assertSame('', Slug::folder('!!!'));
        self::assertSame('', Slug::folder('   '));
        self::assertSame('', Slug::folder('...'));
    }

    public function testInvalidUtf8DoesNotFail(): void
    {
        $slug = Slug::file("caf\xE9 photo.png");

        self::assertTrue(mb_check_encoding($slug, 'UTF-8'));
        self::assertStringEndsWith('.png', $slug);
    }

    public function testNoCharacterOutsideLettersDigitsDashAndTheDotBeforeTheExtensionRemains(): void
    {
        foreach (['a/b\\c.png', 'a:b*c?.png', "a\u{202E}b.png", 'a%20b#c.png', 'a b.png'] as $given) {
            self::assertMatchesRegularExpression('/^[\p{L}\p{N}-]+\.png$/u', Slug::file($given), $given);
        }
    }
}
