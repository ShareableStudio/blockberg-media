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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A check that takes minutes on a hostile file, or gives up and lets it through, is a way in. */
final class SvgBacktrackingTest extends TestCase
{
    private const OPEN = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10">';

    /** A generous bound: a check that backtracks needs minutes for these sizes. */
    private const SECONDS = 5.0;

    /** @return array{0: string|null, 1: \Throwable|null, 2: float} the result, the failure, the seconds it took */
    private static function timed(string $svg): array
    {
        $start = hrtime(true);
        try {
            $clean = SvgSanitizer::clean($svg);
            $failure = null;
        } catch (FileTypeException $error) {
            $clean = null;
            $failure = $error;
        }

        return [$clean, $failure, (hrtime(true) - $start) / 1e9];
    }

    public static function longRuns(): iterable
    {
        yield 'spaces' => [str_repeat(' ', 300_000)];
        yield 'line breaks' => [str_repeat("\n", 300_000)];
        yield 'tabs and returns' => [str_repeat("\t\r", 150_000)];
    }

    #[DataProvider('longRuns')]
    public function testWhiteSpaceBeforeTheSvgFinishesQuickly(string $run): void
    {
        [$clean, $failure, $seconds] = self::timed($run . self::OPEN . '<rect width="1" height="1"/></svg>');

        self::assertLessThan(self::SECONDS, $seconds);
        self::assertTrue($clean !== null || $failure instanceof FileTypeException);
        if ($clean !== null) {
            self::assertStringContainsString('<svg', $clean);
        }
    }

    #[DataProvider('longRuns')]
    public function testAnotherEncodingBehindWhiteSpaceIsStillRefusedQuickly(string $run): void
    {
        [$clean, $failure, $seconds] = self::timed($run . '<?xml version="1.0" encoding="UTF-16"?>' . self::OPEN . '</svg>');

        self::assertLessThan(self::SECONDS, $seconds);
        self::assertNull($clean, 'A file that declares UTF-16 was accepted.');
        self::assertInstanceOf(FileTypeException::class, $failure);
    }

    #[DataProvider('longRuns')]
    public function testAnUnfinishedDeclarationBehindWhiteSpaceFinishesQuickly(string $run): void
    {
        [, , $seconds] = self::timed($run . '<?xml version="1.0"' . str_repeat(' ', 1000) . self::OPEN . '</svg>');

        self::assertLessThan(self::SECONDS, $seconds);
    }

    #[DataProvider('longRuns')]
    public function testALongRunInsideUrlFinishesQuicklyAndLoadsNothing(string $run): void
    {
        [$clean, $failure, $seconds] = self::timed(self::OPEN . '<style>rect{fill:url(' . $run . 'http://evil.example/x)}</style><rect width="1" height="1"/></svg>');

        self::assertLessThan(self::SECONDS, $seconds);
        self::assertTrue($clean !== null || $failure instanceof FileTypeException);
        self::assertStringNotContainsString('evil.example', (string) $clean);
    }

    #[DataProvider('longRuns')]
    public function testALongRunInsideUrlInAnAttributeLoadsNothing(string $run): void
    {
        [$clean, $failure, $seconds] = self::timed(self::OPEN . '<rect width="1" height="1" style="fill:url(' . $run . 'http://evil.example/x)"/></svg>');

        self::assertLessThan(self::SECONDS, $seconds);
        self::assertTrue($clean !== null || $failure instanceof FileTypeException);
        self::assertStringNotContainsString('evil.example', (string) $clean);
    }

    #[DataProvider('longRuns')]
    public function testALongRunThatEndsTheStyleWithoutAnAnswerKeepsNoStyle(string $run): void
    {
        [$clean, , $seconds] = self::timed(self::OPEN . '<style>rect{fill:url(' . $run . '</style><rect width="1" height="1"/></svg>');

        self::assertLessThan(self::SECONDS, $seconds);
        self::assertStringNotContainsString('url(', (string) $clean);
    }

    #[DataProvider('longRuns')]
    public function testALongRunBeforeAReferenceIntoTheFileStillKeepsTheReference(string $run): void
    {
        [$clean, $failure, $seconds] = self::timed(self::OPEN . '<style>rect{fill:url(' . $run . '#a)}</style><rect width="1" height="1"/></svg>');

        self::assertLessThan(self::SECONDS, $seconds);
        self::assertNull($failure);
        self::assertStringContainsString('#a)', (string) $clean);
        self::assertStringContainsString('<style', (string) $clean);
    }

    public static function references(): iterable
    {
        yield 'url(#a)' => ['rect{fill:url(#a)}', true];
        yield 'url( "#a" )' => ['rect{fill:url( "#a" )}', true];
        yield "url( '#a' )" => ["rect{fill:url( '#a' )}", true];
        yield 'url (#a)' => ['rect{fill:url (#a)}', true];
        yield 'url(http://x)' => ['rect{fill:url(http://x)}', false];
        yield 'url( "http://x" )' => ['rect{fill:url( "http://x" )}', false];
        yield 'url(//x/y)' => ['rect{fill:url(//x/y)}', false];
        yield 'url(data:...)' => ['rect{fill:url(data:image/svg+xml;base64,AAAA)}', false];
        yield 'url() with nothing' => ['rect{fill:url()}', false];
        yield 'upper case' => ['rect{fill:URL(HTTP://X)}', false];
    }

    #[DataProvider('references')]
    public function testKeepsAReferenceIntoTheFileAndDropsEverythingElse(string $css, bool $stays): void
    {
        $clean = SvgSanitizer::clean(self::OPEN . '<style>' . $css . '</style><rect width="1" height="1"/></svg>');

        if ($stays) {
            self::assertStringContainsString('#a', $clean);
            self::assertStringContainsString('<style', $clean);
        } else {
            self::assertStringNotContainsString('<style', $clean);
            self::assertStringNotContainsStringIgnoringCase('url', $clean);
            self::assertStringNotContainsString('AAAA', $clean);
        }
    }

    public function testDropsTheWholeStyleWhenOneRuleLoadsFromOutside(): void
    {
        $clean = SvgSanitizer::clean(self::OPEN . '<style>rect{fill:url(#a)} circle{fill:url(http://x)}</style><rect width="1" height="1"/></svg>');

        self::assertStringNotContainsString('<style', $clean);
        self::assertStringNotContainsStringIgnoringCase('url', $clean);
    }

    #[DataProvider('references')]
    public function testTheSameAnswerForAStyleAttribute(string $css, bool $stays): void
    {
        $style = htmlspecialchars(substr($css, strpos($css, '{') + 1, strrpos($css, '}') - strpos($css, '{') - 1), ENT_QUOTES);

        $clean = SvgSanitizer::clean(self::OPEN . '<rect width="1" height="1" style="' . $style . '"/></svg>');

        if ($stays) {
            self::assertStringContainsString('#a', $clean);
        } else {
            self::assertStringNotContainsStringIgnoringCase('url', $clean);
            self::assertStringNotContainsString('AAAA', $clean);
        }
    }

    public static function encodings(): iterable
    {
        yield 'utf-8 declared' => ['<?xml version="1.0" encoding="UTF-8"?>', true];
        yield 'utf8 declared in lower case' => ["<?xml version='1.0' encoding='utf8'?>", true];
        yield 'no encoding declared' => ['<?xml version="1.0"?>', true];
        yield 'a byte order mark and utf-8' => ["\xEF\xBB\xBF" . '<?xml version="1.0" encoding="utf-8"?>', true];
        yield 'no declaration' => ['', true];
        yield 'utf-16 declared' => ['<?xml version="1.0" encoding="UTF-16"?>', false];
        yield 'latin-1 declared' => ['<?xml version="1.0" encoding="ISO-8859-1"?>', false];
        yield 'latin-1 declared, spaces around the equal sign' => ['<?xml version="1.0" encoding = "ISO-8859-1"?>', false];
        yield 'latin-1 declared in single quotes' => ["<?xml version='1.0' encoding='latin1'?>", false];
        yield 'latin-1 declared behind white space' => ["  \n" . '<?xml version="1.0" encoding="ISO-8859-1"?>', false];
        yield 'latin-1 declared behind a byte order mark' => ["\xEF\xBB\xBF \n" . '<?xml version="1.0" encoding="ISO-8859-1"?>', false];
        yield 'invalid utf-8 in the text' => ['<?xml version="1.0"?>' . "\n<!-- caf\xE9 -->", false];
    }

    #[DataProvider('encodings')]
    public function testChecksTheEncoding(string $declaration, bool $accepted): void
    {
        $svg = $declaration . self::OPEN . '<rect width="1" height="1"/></svg>';

        if (!$accepted) {
            $this->expectException(FileTypeException::class);
        }
        $clean = SvgSanitizer::clean($svg);

        if ($accepted) {
            self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $clean);
            self::assertStringContainsString('<rect', $clean);
        }
    }
}
