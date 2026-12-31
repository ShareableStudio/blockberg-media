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
use Blockberg\Media\Floe\Floe;
use Blockberg\Media\Storage\LocalStorage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Tests\Support\DataFloe;
use Blockberg\Media\Tests\Support\FilesAndDataFloe;
use Blockberg\Media\Tests\Support\FilesFloe;
use Blockberg\Media\Tests\Support\MemoryStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testStartsWithTheStrictDefaults(): void
    {
        $config = new Config('/data/media', '/uploads');

        self::assertInstanceOf(DenyAll::class, $config->access);
        self::assertNull($config->extensions);
        self::assertSame([], $config->moreTypes);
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

    /** @return iterable<string, array{list<Floe>, array<string, mixed>, string}> */
    public static function placesThatDoNotFitTogether(): iterable
    {
        $place = 'The files can be in one place only';
        $data = 'Only one floe can store the data';
        yield 'two floes for the files' => [[new FilesFloe(), new FilesFloe()], ['folder' => '/data/media'], $place];
        yield 'two floes for the files, one of them for both' => [[new FilesAndDataFloe(), new FilesFloe()], ['folder' => '/data/media'], $place];
        yield 'a floe for the files and a storage' => [[new FilesFloe()], ['folder' => '/data/media', 'storage' => new MemoryStorage()], $place];
        yield 'two floes for the data' => [[new DataFloe(), new DataFloe()], ['folder' => '/data/media'], $data];
        yield 'two floes for the data, one of them for both' => [[new FilesAndDataFloe(), new DataFloe()], ['folder' => ''], $data];
        yield 'two floes for the data that both leave it' => [[new DataFloe(null), new DataFloe(null)], ['folder' => '/data/media'], $data];
        yield 'no place for the data' => [[new FilesFloe()], ['folder' => ''], 'dataFolder'];
    }

    /**
     * @param list<Floe>           $floes
     * @param array<string, mixed> $options
     */
    #[DataProvider('placesThatDoNotFitTogether')]
    public function testRefusesPlacesThatDoNotFitTogether(array $floes, array $options, string $message): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage($message);

        new Config(...$options + ['url' => '/uploads', 'floes' => $floes]);
    }

    /** @return iterable<string, array{list<Floe>, array<string, mixed>, string}> */
    public static function placesThatFitTogether(): iterable
    {
        yield 'files in a floe, data in a folder' => [[new FilesFloe()], ['folder' => '', 'dataFolder' => '/data/private'], '/data/private'];
        yield 'files in a floe, data in the default folder' => [[new FilesFloe()], ['folder' => '/data/media'], '/data/media/.blockberg'];
        yield 'files and data in two floes' => [[new FilesFloe(), new DataFloe()], ['folder' => ''], ''];
        yield 'files and data in one floe' => [[new FilesAndDataFloe()], ['folder' => ''], ''];
        yield 'files in a folder, data in a floe' => [[new DataFloe()], ['folder' => '/data/media'], '/data/media/.blockberg'];
    }

    /**
     * @param list<Floe>           $floes
     * @param array<string, mixed> $options
     */
    #[DataProvider('placesThatFitTogether')]
    public function testAFloeForTheFilesNeverPutsTheDataFolderAtTheRootOfTheDisk(array $floes, array $options, string $dataFolder): void
    {
        $config = new Config(...$options + ['url' => '/uploads', 'floes' => $floes]);

        self::assertSame($dataFolder, $config->dataFolder);
        self::assertSame($floes, $config->floes);
    }

    /** As in 1.0.0, so nobody's data moves. */
    public function testTheOptionStorageKeepsTheDataFolderItAlwaysHad(): void
    {
        self::assertSame('/.blockberg', (new Config('', '/uploads', storage: new MemoryStorage()))->dataFolder);
        self::assertSame('/.blockberg', (new Config('', '/uploads', storage: new MemoryStorage(), floes: [new DataFloe()]))->dataFolder);
        self::assertSame('/data/private', (new Config('', '/uploads', storage: new MemoryStorage(), dataFolder: '/data/private'))->dataFolder);
    }

    public function testDoesNotAskAFloeForItsStorage(): void
    {
        $floe = new FilesAndDataFloe();

        new Config('', '/uploads', floes: [$floe]);

        self::assertSame(0, $floe->asked);
    }
}
