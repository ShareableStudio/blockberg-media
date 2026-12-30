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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Library\Selection;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\TestCase;

final class SelectionTest extends TestCase
{
    /** @return list<StoragePath> */
    private static function paths(string ...$values): array
    {
        return array_map(StoragePath::from(...), $values);
    }

    /** @return list<string> */
    private static function values(Selection $selection): array
    {
        return array_map(static fn (StoragePath $path): string => $path->value, $selection->paths);
    }

    public function testKeepsAListOfSeparatePaths(): void
    {
        $selection = new Selection(self::paths('a.png', 'b/c.png', 'd'));

        self::assertSame(['a.png', 'b/c.png', 'd'], self::values($selection));
    }

    public function testRefusesAnEmptyList(): void
    {
        $this->expectException(InvalidInputException::class);

        new Selection([]);
    }

    public function testRefusesTheMediaFolderItself(): void
    {
        $this->expectException(InvalidInputException::class);

        new Selection([StoragePath::root()]);
    }

    public function testRefusesTheMediaFolderAmongOthers(): void
    {
        $this->expectException(InvalidInputException::class);

        new Selection([StoragePath::from('a.png'), StoragePath::root()]);
    }

    public function testAcceptsFiveHundredAndRefusesFiveHundredAndOne(): void
    {
        $many = static fn (int $count): array => array_map(
            static fn (int $number): StoragePath => StoragePath::from('file-' . $number . '.png'),
            range(1, $count),
        );

        self::assertCount(500, (new Selection($many(500)))->paths);

        $this->expectException(InvalidInputException::class);

        new Selection($many(501));
    }

    public function testKeepsAPathOnlyOnceWhenItIsRepeated(): void
    {
        $selection = new Selection(self::paths('a.png', 'b.png', 'a.png', 'a.png'));

        self::assertSame(['a.png', 'b.png'], self::values($selection));
    }

    public function testDropsWhatIsInsideAChosenFolder(): void
    {
        $selection = new Selection(self::paths('docs/a.pdf', 'docs', 'docs/deep/b.pdf', 'other.png'));

        self::assertSame(['docs', 'other.png'], self::values($selection));
    }

    public function testKeepsASiblingWhoseNameOnlyStartsTheSame(): void
    {
        $selection = new Selection(self::paths('a', 'ab', 'a/b'));

        self::assertSame(['a', 'ab'], self::values($selection));
    }

    public function testNeedsThePermissionForEveryKeptPath(): void
    {
        $selection = new Selection(self::paths('docs', 'docs/a.pdf', 'b.png'));

        $needs = $selection->needs(Permission::Delete);

        self::assertCount(2, $needs);
        self::assertSame(Permission::Delete, $needs[0][0]);
        self::assertSame('docs', $needs[0][1]->value);
        self::assertSame('b.png', $needs[1][1]->value);
    }
}
