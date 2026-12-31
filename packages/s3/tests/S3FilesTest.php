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

namespace Blockberg\Media\S3\Tests;

use AsyncAws\S3\Input\GetObjectRequest;
use AsyncAws\S3\S3Client;
use Blockberg\Media\Config;
use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\S3\Bucket;
use Blockberg\Media\S3\S3DataStorage;
use Blockberg\Media\S3\S3Files;
use Blockberg\Media\S3\S3Storage;
use Blockberg\Media\S3\Tests\Support\FakeS3;
use Blockberg\Media\Storage\StoragePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class S3FilesTest extends TestCase
{
    private const ACCOUNT = '0123456789abcdef0123456789abcdef';
    private const KEY = 'access-key-value';
    private const SECRET = 'very-secret-value';

    /** The address a file would be asked for at. Nothing is sent. */
    private static function addressOf(S3Files $floe, string $part = 'files'): string
    {
        $bucket = (new \ReflectionProperty(S3Files::class, $part))->getValue($floe);
        $client = (new \ReflectionProperty(Bucket::class, 'client'))->getValue($bucket);
        self::assertInstanceOf(S3Client::class, $client);
        $place = (new \ReflectionMethod(Bucket::class, 'place'))->invoke($bucket, 'cat.jpg');

        return explode('?', $client->presign(new GetObjectRequest($place)))[0];
    }

    /** @return iterable<string, array{\Closure(): S3Files}> */
    public static function refused(): iterable
    {
        $r2 = static fn (array $given): S3Files => S3Files::r2(...$given + ['accountId' => self::ACCOUNT, 'bucket' => 'media', 'key' => self::KEY, 'secret' => self::SECRET]);
        $aws = static fn (array $given): S3Files => S3Files::aws(...$given + ['region' => 'eu-central-1', 'bucket' => 'media']);
        $other = static fn (array $given): S3Files => S3Files::compatible(...$given + ['endpoint' => 'https://s3.example.com', 'bucket' => 'media', 'key' => self::KEY, 'secret' => self::SECRET]);
        $cases = [
            'R2: no account' => [$r2, ['accountId' => '']],
            'R2: an account that is an address' => [$r2, ['accountId' => 'evil.example.com/' . self::ACCOUNT]],
            'R2: a short account' => [$r2, ['accountId' => 'abc123']],
            'R2: an account with a line break' => [$r2, ['accountId' => self::ACCOUNT . "\n"]],
            'R2: a jurisdiction that is an address' => [$r2, ['jurisdiction' => 'eu.evil/']],
            'R2: no key' => [$r2, ['key' => '']],
            'R2: no secret' => [$r2, ['secret' => '']],
            'R2: no bucket' => [$r2, ['bucket' => '']],
            'R2: one bucket for files and data' => [$r2, ['dataBucket' => 'media']],
            'S3: no region' => [$aws, ['region' => '']],
            'S3: no bucket' => [$aws, ['bucket' => '']],
            'S3: a data bucket without a name' => [$aws, ['dataBucket' => '']],
            'S3: one bucket for files and data' => [$aws, ['dataBucket' => 'media']],
            'S3: one bucket for both, also with a prefix' => [$aws, ['dataBucket' => 'media', 'prefix' => 'site']],
            'S3: a key without a secret' => [$aws, ['key' => self::KEY]],
            'S3: a secret without a key' => [$aws, ['secret' => self::SECRET]],
            'S3: an empty key and secret' => [$aws, ['key' => '', 'secret' => '']],
            'another service: no endpoint' => [$other, ['endpoint' => '']],
            'another service: an endpoint without http' => [$other, ['endpoint' => 's3.example.com']],
            'another service: another protocol' => [$other, ['endpoint' => 'file:///etc']],
            'another service: one bucket for files and data' => [$other, ['dataBucket' => 'media']],
        ];
        foreach ($cases as $name => [$make, $given]) {
            yield $name => [static fn (): S3Files => $make($given)];
        }
    }

    #[DataProvider('refused')]
    public function testRefusesSettingsThatCannotWork(\Closure $make): void
    {
        $this->expectException(ConfigException::class);

        $make();
    }

    public function testRefusesOneBucketForBothWithAClientOfItsOwn(): void
    {
        $this->expectException(ConfigException::class);

        new S3Files((new FakeS3())->client(), 'media', 'media');
    }

    /** @return iterable<string, array{\Closure(): S3Files, string}> */
    public static function addresses(): iterable
    {
        yield 'R2' => [
            static fn (): S3Files => S3Files::r2(self::ACCOUNT, 'media', self::KEY, self::SECRET),
            'https://' . self::ACCOUNT . '.r2.cloudflarestorage.com/media/cat.jpg',
        ];
        yield 'R2 with a jurisdiction' => [
            static fn (): S3Files => S3Files::r2(self::ACCOUNT, 'media', self::KEY, self::SECRET, jurisdiction: 'eu'),
            'https://' . self::ACCOUNT . '.eu.r2.cloudflarestorage.com/media/cat.jpg',
        ];
        yield 'R2 with a prefix' => [
            static fn (): S3Files => S3Files::r2(self::ACCOUNT, 'media', self::KEY, self::SECRET, prefix: '/site/files/'),
            'https://' . self::ACCOUNT . '.r2.cloudflarestorage.com/media/site/files/cat.jpg',
        ];
        yield 'S3' => [
            static fn (): S3Files => S3Files::aws('eu-central-1', 'media', self::KEY, self::SECRET),
            'https://media.s3.eu-central-1.amazonaws.com/cat.jpg',
        ];
        yield 'another service' => [
            static fn (): S3Files => S3Files::compatible('http://localhost:9000/', 'media', self::KEY, self::SECRET),
            'http://localhost:9000/media/cat.jpg',
        ];
    }

    #[DataProvider('addresses')]
    public function testAsksTheRightAddress(\Closure $make, string $address): void
    {
        self::assertSame($address, self::addressOf($make()));
    }

    public function testKeepsTheDataInItsOwnBucketWithTheSamePrefix(): void
    {
        $floe = S3Files::r2(self::ACCOUNT, 'media', self::KEY, self::SECRET, 'media-data', 'site');

        self::assertStringEndsWith('.com/media/site/cat.jpg', self::addressOf($floe));
        self::assertStringEndsWith('.com/media-data/site/cat.jpg', self::addressOf($floe, 'data'));
        self::assertInstanceOf(S3Storage::class, $floe->storage());
        self::assertInstanceOf(S3DataStorage::class, $floe->dataStorage());
    }

    public function testWithoutADataBucketTheDataStaysOnTheServer(): void
    {
        self::assertNull(S3Files::aws('eu-central-1', 'media')->dataStorage());
    }

    public function testSettingItUpSendsNothing(): void
    {
        $fake = new FakeS3();
        $floe = new S3Files($fake->client(), 'media', 'data');

        new Config('', '/uploads', floes: [$floe]);
        $floe->storage();
        $floe->dataStorage();

        self::assertSame([], $fake->calls);
    }

    public function testFilesAndDataGoToTheirBuckets(): void
    {
        $fake = new FakeS3();
        $floe = new S3Files($fake->client(), 'media', 'data', 'site');

        $floe->storage()->createFolder(StoragePath::from('docs'));
        $floe->dataStorage()?->write('texts', StoragePath::from('docs'), 'data.json', 'x');

        self::assertSame(['site/docs/'], $fake->keys('media'));
        self::assertSame(['site/texts/docs/.data.json'], $fake->keys('data'));
    }

    /** @return iterable<string, array{\Closure(): S3Files}> */
    public static function mistakesWithASecret(): iterable
    {
        yield 'R2, a wrong account' => [static fn (): S3Files => S3Files::r2('wrong', 'media', self::KEY, self::SECRET)];
        yield 'R2, no key' => [static fn (): S3Files => S3Files::r2(self::ACCOUNT, 'media', '', self::SECRET)];
        yield 'R2, one bucket' => [static fn (): S3Files => S3Files::r2(self::ACCOUNT, 'media', self::KEY, self::SECRET, 'media')];
        yield 'S3, no region' => [static fn (): S3Files => S3Files::aws('', 'media', self::KEY, self::SECRET)];
        yield 'S3, no key' => [static fn (): S3Files => S3Files::aws('eu-central-1', 'media', null, self::SECRET)];
        yield 'another service, no endpoint' => [static fn (): S3Files => S3Files::compatible('', 'media', self::KEY, self::SECRET)];
        yield 'another service, no secret' => [static fn (): S3Files => S3Files::compatible('https://s3.example.com', 'media', self::KEY, '')];
    }

    /** An error page or a log may show the arguments of every call on the way. */
    #[DataProvider('mistakesWithASecret')]
    public function testAMistakeInTheSettingsShowsNoKeyAndNoSecret(\Closure $make): void
    {
        $before = ini_set('zend.exception_ignore_args', '0');
        try {
            $make();
            self::fail('The mistake was not seen.');
        } catch (ConfigException $error) {
            // The name of an object is shown, not what is in it: the client has to know the secret.
            $arguments = [];
            foreach ($error->getTrace() as $call) {
                if (($call['class'] ?? '') === S3Files::class) {
                    $arguments[] = array_map(static fn (mixed $value): mixed => is_object($value) ? $value::class : $value, $call['args'] ?? []);
                }
            }
            $shown = print_r($arguments, true) . $error;
            self::assertStringContainsString('SensitiveParameterValue', $shown, 'The arguments are in the trace.');
            self::assertStringNotContainsString(self::SECRET, $shown);
            self::assertStringNotContainsString(self::KEY, $shown);
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
    }
}
