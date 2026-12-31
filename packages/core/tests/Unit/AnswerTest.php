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

use Blockberg\Media\Exception\FloeException;
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\Line;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnswerTest extends TestCase
{
    public function testAQuestionHasItsTextLinesAndButton(): void
    {
        $line = new Line('Home', '/pages/1');

        $answer = Answer::ask('These pages use it:', [$line, 'About'], 'Delete it anyway');

        self::assertFalse($answer->isRefusal);
        self::assertSame('These pages use it:', $answer->text);
        self::assertSame($line, $answer->lines[0]);
        self::assertEquals(new Line('About', null), $answer->lines[1]);
        self::assertSame('Delete it anyway', $answer->button);
    }

    public function testAQuestionNeedsNoLinesAndNoButton(): void
    {
        $answer = Answer::ask('Sure?');

        self::assertSame([[], null], [$answer->lines, $answer->button]);
    }

    public function testTheKeysOfTheLinesAreLeftOut(): void
    {
        $answer = Answer::ask('Sure?', [7 => 'first', 'x' => 'second']);

        self::assertSame([0, 1], array_keys($answer->lines));
        self::assertSame(['first', 'second'], array_column($answer->lines, 'text'));
    }

    public function testARefusalHasItsTextOnly(): void
    {
        $answer = Answer::refuse('Trang chủ đang dùng tệp này.');

        self::assertTrue($answer->isRefusal);
        self::assertSame(['Trang chủ đang dùng tệp này.', [], null], [$answer->text, $answer->lines, $answer->button]);
    }

    public static function blankTexts(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => [' '];
        yield 'a line break and a tab' => ["\n\t"];
    }

    #[DataProvider('blankTexts')]
    public function testAQuestionWithoutATextThrows(string $text): void
    {
        $this->expectException(FloeException::class);

        Answer::ask($text, ['a line']);
    }

    #[DataProvider('blankTexts')]
    public function testARefusalWithoutATextThrows(string $text): void
    {
        $this->expectException(FloeException::class);

        Answer::refuse($text);
    }

    #[DataProvider('blankTexts')]
    public function testABlankButtonIsNoButton(string $button): void
    {
        self::assertNull(Answer::ask('Sure?', [], $button)->button);
    }
}
