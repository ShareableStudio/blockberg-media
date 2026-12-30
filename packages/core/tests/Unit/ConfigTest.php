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

use Blockberg\Media\Access\CallbackAccess;
use Blockberg\Media\Access\DenyAll;
use Blockberg\Media\Access\Permission;
use Blockberg\Media\Config;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testStartsWithTheStrictDefaults(): void
    {
        $config = new Config('/data/media', '/uploads');

        self::assertInstanceOf(DenyAll::class, $config->access);
        self::assertNull($config->extensions);
        self::assertFalse($config->allowSvg);
        self::assertFalse($config->allowUrl);
        self::assertFalse($config->slugNames);
        self::assertSame(20 * 1024 * 1024, $config->maxBytes);
        self::assertSame(40_000_000, $config->maxPixels);
        self::assertNull($config->storage);
        self::assertNull($config->details);
        self::assertNull($config->csrf);
        self::assertNull($config->images);
        self::assertNull($config->events);
    }

    public static function validAddresses(): iterable
    {
        yield 'a path' => ['/uploads', '/uploads'];
        yield 'a path with a slash at the end' => ['/uploads/', '/uploads'];
        yield 'several slashes at the end' => ['/uploads///', '/uploads'];
        yield 'a site root' => ['/', ''];
        yield 'https' => ['https://cdn.example.com/media/', 'https://cdn.example.com/media'];
        yield 'http' => ['http://example.com/m', 'http://example.com/m'];
        yield 'upper case scheme' => ['HTTPS://example.com/m', 'HTTPS://example.com/m'];
    }

    #[DataProvider('validAddresses')]
    public function testAcceptsTheAddressOfTheFolder(string $given, string $expected): void
    {
        self::assertSame($expected, (new Config('/data/media', $given))->url);
    }

    public static function invalidAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'relative' => ['uploads'];
        yield 'ftp' => ['ftp://example.com/m'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'scheme relative' => ['example.com/m'];
        yield 'a space first' => [' /uploads'];
    }

    #[DataProvider('invalidAddresses')]
    public function testRefusesAnAddressThatIsNotAPathOrAWebAddress(string $url): void
    {
        $this->expectException(ConfigException::class);

        new Config('/data/media', $url);
    }

    public static function invalidLimits(): iterable
    {
        yield 'no bytes' => [0, 100];
        yield 'negative bytes' => [-1, 100];
        yield 'no pixels' => [100, 0];
        yield 'negative pixels' => [100, -5];
    }

    #[DataProvider('invalidLimits')]
    public function testRefusesALimitBelowOne(int $bytes, int $pixels): void
    {
        $this->expectException(ConfigException::class);

        new Config('/data/media', '/uploads', maxBytes: $bytes, maxPixels: $pixels);
    }

    public function testAcceptsALimitOfOne(): void
    {
        $config = new Config('/data/media', '/uploads', maxBytes: 1, maxPixels: 1);

        self::assertSame(1, $config->maxBytes);
        self::assertSame(1, $config->maxPixels);
    }

    public function testWrapsAClosureInAnAccessObject(): void
    {
        $config = new Config('/data/media', '/uploads', static fn (Permission $permission): bool => $permission === Permission::View);

        self::assertInstanceOf(CallbackAccess::class, $config->access);
        self::assertTrue($config->access->allows(Permission::View, StoragePath::root()));
        self::assertFalse($config->access->allows(Permission::Delete, StoragePath::root()));
    }

    public function testKeepsAnAccessObjectAsItIs(): void
    {
        $access = new DenyAll();

        self::assertSame($access, (new Config('/data/media', '/uploads', $access))->access);
    }

    public function testKeepsTheDataInsideTheMediaFolderByDefault(): void
    {
        self::assertSame('/data/media/.blockberg', (new Config('/data/media', '/uploads'))->dataFolder);
        self::assertSame('/data/media/.blockberg', (new Config('/data/media/', '/uploads'))->dataFolder);
    }

    public function testTakesADataFolderOutsideTheMediaFolder(): void
    {
        self::assertSame('/data/private', (new Config('/data/media', '/uploads', dataFolder: '/data/private'))->dataFolder);
    }

    public function testLocalStorageRefusesAnEmptyFolderName(): void
    {
        $this->expectException(ConfigException::class);

        new LocalStorage('');
    }

    public function testLocalStorageRefusesTheRootOfTheDisk(): void
    {
        $this->expectException(ConfigException::class);

        new LocalStorage('/');
    }
}
