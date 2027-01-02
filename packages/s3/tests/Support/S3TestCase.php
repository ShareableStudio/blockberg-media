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

namespace Blockberg\Media\S3\Tests\Support;

use AsyncAws\Core\Exception\Http\ClientException;
use AsyncAws\S3\S3Client;
use Blockberg\Media\S3\Bucket;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Tests with a real S3 server: `make s3-test` starts one, elsewhere S3_ENDPOINT names it. Without a server they fail.
 * Each test makes buckets of its own, which are removed afterwards.
 */
abstract class S3TestCase extends MediaTestCase
{
    protected const KEY = 'test';
    protected const SECRET = 'test-secret';

    private const WAIT_SECONDS = 30;

    /** Whether the server answered; null before it was asked. */
    private static ?bool $isThere = null;

    protected RecordingClient $http;

    protected S3Client $s3;

    /** @var list<string> */
    private array $buckets = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$isThere ??= self::waitForServer();
        if (!self::$isThere) {
            self::fail(sprintf('No S3 server answers at %s. Run "make s3-test", or set S3_ENDPOINT.', self::endpoint()));
        }
        $this->http = new RecordingClient(HttpClient::create(['headers' => ['Accept-Encoding' => 'identity']], 20));
        $this->s3 = $this->newClient($this->http);
    }

    protected function tearDown(): void
    {
        foreach ($this->buckets as $bucket) {
            // One after the other: the test server keeps folders on a disk, and may leave one behind when what is in it
            // is deleted at the same moment.
            foreach (array_reverse($this->objectKeys($bucket)) as $key) {
                $this->s3->deleteObject(['Bucket' => $bucket, 'Key' => $key])->resolve();
            }
            $this->deleteBucket($bucket);
        }
        parent::tearDown();
    }

    private function deleteBucket(string $bucket): void
    {
        try {
            $this->s3->deleteBucket(['Bucket' => $bucket])->resolve();
        } catch (ClientException $error) {
            // Even so the test server sometimes keeps a folder without objects, and then calls the bucket not empty. That
            // says nothing about the package, and the server is thrown away. An object that is still there does.
            if ($error->getAwsCode() !== 'BucketNotEmpty' || $this->objectKeys($bucket) !== []) {
                throw $error;
            }
        }
    }

    protected static function endpoint(): string
    {
        $given = getenv('S3_ENDPOINT');

        return $given === false || $given === '' ? 'http://s3:7070' : $given;
    }

    /** A client of its own, as another request would have. */
    protected function newClient(?RecordingClient $http = null): S3Client
    {
        return new S3Client(
            ['region' => 'us-east-1', 'endpoint' => self::endpoint(), 'pathStyleEndpoint' => 'true', 'accessKeyId' => self::KEY, 'accessKeySecret' => self::SECRET],
            null,
            $http ?? HttpClient::create(),
        );
    }

    /** @return string the name of a new, empty bucket */
    protected function newBucket(): string
    {
        $name = 'bbm-test-' . bin2hex(random_bytes(8));
        $this->s3->createBucket(['Bucket' => $name])->resolve();
        $this->buckets[] = $name;

        return $name;
    }

    protected function bucket(string $name, string $prefix = ''): Bucket
    {
        return new Bucket($this->s3, $name, $prefix);
    }

    protected function putObject(string $bucket, string $key, string $content = 'x'): void
    {
        $this->s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $content])->resolve();
    }

    /** @return list<string> sorted */
    protected function objectKeys(string $bucket): array
    {
        $keys = [];
        foreach ($this->s3->listObjectsV2(['Bucket' => $bucket])->getContents() as $object) {
            $keys[] = (string) $object->getKey();
        }
        sort($keys, SORT_STRING);

        return $keys;
    }

    /** @return list<array{method: string, url: string, headers: array<string, string>}> the requests with this method */
    protected function requestsWith(string $method): array
    {
        return array_values(array_filter($this->http->requests, static fn (array $request): bool => $request['method'] === $method));
    }

    private static function waitForServer(): bool
    {
        $until = microtime(true) + self::WAIT_SECONDS;
        do {
            try {
                HttpClient::create(['timeout' => 2])->request('GET', self::endpoint())->getStatusCode();

                return true;
            } catch (TransportExceptionInterface) {
                usleep(200_000);
            }
        } while (microtime(true) < $until);

        return false;
    }
}
