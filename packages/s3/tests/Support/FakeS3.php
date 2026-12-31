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

use AsyncAws\Core\HttpClient\AwsRetryStrategy;
use AsyncAws\S3\S3Client;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\RetryableHttpClient;

/**
 * The network with a small S3 behind it, for what a real server can't be made to do: fail at a chosen call, or hold
 * keys that the test server refuses. FakeS3Test runs the cases of every storage on it.
 */
final class FakeS3
{
    public const HOST = 'fake-endpoint.example';
    public const KEY = 'FAKEKEYID';
    public const SECRET = 'fake-secret-value';

    /** @var array<string, array{body: string, type: string, time: int, meta: array<string, string>}> by `bucket/key` */
    public array $objects = [];

    /** @var list<string> such as `get media/cat.jpg` */
    public array $calls = [];

    /** @var array<string, \Closure(string): ?MockResponse> by the kind of call, or `*` */
    private array $before = [];

    /** @var array<string, \Closure(string): ?MockResponse> */
    private array $after = [];

    /** @param bool $retries as the client of S3Files does, but without waiting */
    public function client(bool $retries = false): S3Client
    {
        $http = new MockHttpClient($this->answer(...));

        return new S3Client(
            ['region' => 'us-east-1', 'endpoint' => 'https://' . self::HOST, 'pathStyleEndpoint' => 'true', 'accessKeyId' => self::KEY, 'accessKeySecret' => self::SECRET],
            null,
            $retries ? new RetryableHttpClient($http, new AwsRetryStrategy(delayMs: 0), 3) : $http,
        );
    }

    /**
     * Runs before a call of this kind (head, get, list, put, copy, delete, deleteMany, or `*`) is done. What it
     * returns is the answer; after null the call goes on.
     *
     * @param \Closure(string): ?MockResponse $do gets `bucket/key`
     */
    public function before(string $kind, \Closure $do): void
    {
        $this->before[$kind] = $do;
    }

    /**
     * The same after the call was done: what it returns is sent instead of the real answer.
     *
     * @param \Closure(string): ?MockResponse $do
     */
    public function after(string $kind, \Closure $do): void
    {
        $this->after[$kind] = $do;
    }

    /** @param array<string, string> $meta */
    public function put(string $place, string $body = 'x', string $type = 'text/plain', array $meta = []): void
    {
        $this->objects[$place] = ['body' => $body, 'type' => $type, 'time' => time(), 'meta' => $meta];
    }

    /** @return list<string> sorted */
    public function keys(string $bucket): array
    {
        $keys = [];
        foreach (array_keys($this->objects) as $place) {
            if (str_starts_with($place, $bucket . '/')) {
                $keys[] = substr($place, strlen($bucket) + 1);
            }
        }
        sort($keys, SORT_STRING);

        return $keys;
    }

    public static function error(int $status, string $code): MockResponse
    {
        return new MockResponse(
            '<?xml version="1.0" encoding="UTF-8"?><Error><Code>' . $code . '</Code><Message>No.</Message></Error>',
            ['http_code' => $status, 'response_headers' => ['content-type' => 'application/xml']],
        );
    }

    /** The connection breaks before the status, or in the middle of the body. */
    public static function lost(string $received = ''): MockResponse
    {
        return $received === ''
            ? new MockResponse('', ['error' => 'Connection reset by ' . self::HOST])
            : new MockResponse($received, ['response_headers' => ['content-length' => (string) (strlen($received) + 100)]]);
    }

    /** @param array<string, mixed> $options */
    private function answer(string $method, string $url, array $options): MockResponse
    {
        $place = ltrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $headers = [];
        foreach ($options['normalized_headers'] as $name => $lines) {
            $headers[$name] = trim(explode(':', $lines[0], 2)[1]);
        }
        $body = self::body($options['body'] ?? '');

        $kind = match (true) {
            $method === 'GET' && isset($query['list-type']) => 'list',
            $method === 'POST' && isset($query['delete']) => 'deleteMany',
            $method === 'PUT' && isset($headers['x-amz-copy-source']) => 'copy',
            default => strtolower($method),
        };
        $this->calls[] = $kind . ' ' . $place;

        return self::changed($this->before, $kind, $place)
            ?? $this->done($kind, $place, $query, $headers, $body);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     */
    private function done(string $kind, string $place, array $query, array $headers, string $body): MockResponse
    {
        $answer = match ($kind) {
            'list' => $this->list($place, $query),
            'head', 'get' => $this->read($place, $headers, $kind === 'head'),
            'put' => $this->write($place, $headers, $body),
            'copy' => $this->copy($place, $headers),
            'delete' => $this->remove($place),
            'deleteMany' => $this->removeMany($place, $body),
            default => throw new \LogicException('The fake S3 has no ' . $kind . '.'),
        };

        return self::changed($this->after, $kind, $place) ?? $answer;
    }

    /** @param array<string, \Closure(string): ?MockResponse> $rules */
    private static function changed(array $rules, string $kind, string $place): ?MockResponse
    {
        foreach ([$kind, '*'] as $rule) {
            $answer = isset($rules[$rule]) ? $rules[$rule]($place) : null;
            if ($answer !== null) {
                // An answer to HEAD never has a body.
                return $kind === 'head' && $answer->getInfo('error') === null
                    ? new MockResponse('', ['http_code' => $answer->getInfo('http_code')]) : $answer;
            }
        }

        return null;
    }

    private static function body(mixed $body): string
    {
        if (!$body instanceof \Closure) {
            return is_resource($body) ? (string) stream_get_contents($body) : (string) $body;
        }

        $all = '';
        while ('' !== $piece = $body(65536)) {
            $all .= $piece;
        }

        return $all;
    }

    private function etag(string $place): ?string
    {
        return isset($this->objects[$place]) ? '"' . md5($this->objects[$place]['body']) . '"' : null;
    }

    /** @param array<string, string> $headers */
    private function read(string $place, array $headers, bool $isHead): MockResponse
    {
        $object = $this->objects[$place] ?? null;
        if ($object === null) {
            return $isHead ? new MockResponse('', ['http_code' => 404]) : self::error(404, 'NoSuchKey');
        }
        if (isset($headers['if-match']) && $headers['if-match'] !== $this->etag($place)) {
            return self::error(412, 'PreconditionFailed');
        }

        $body = $object['body'];
        $status = 200;
        if (preg_match('/^bytes=(\d+)-(\d+)$/', $headers['range'] ?? '', $range) === 1) {
            $body = substr($body, (int) $range[1], (int) $range[2] - (int) $range[1] + 1);
            $status = 206;
        }
        $meta = [];
        foreach ($object['meta'] as $name => $value) {
            $meta['x-amz-meta-' . $name] = $value;
        }

        return new MockResponse($isHead ? '' : $body, ['http_code' => $status, 'response_headers' => $meta + [
            'content-length' => (string) strlen($body),
            'content-type' => $object['type'],
            'etag' => (string) $this->etag($place),
            'last-modified' => gmdate('D, d M Y H:i:s \G\M\T', $object['time']),
        ]]);
    }

    /** @param array<string, string> $headers */
    private function write(string $place, array $headers, string $body): MockResponse
    {
        if (isset($headers['if-none-match']) && isset($this->objects[$place])) {
            return self::error(412, 'PreconditionFailed');
        }
        $meta = [];
        foreach ($headers as $name => $value) {
            if (str_starts_with($name, 'x-amz-meta-')) {
                $meta[substr($name, 11)] = $value;
            }
        }
        $this->put($place, $body, $headers['content-type'] ?? 'binary/octet-stream', $meta);

        return new MockResponse('', ['response_headers' => ['etag' => (string) $this->etag($place)]]);
    }

    /** @param array<string, string> $headers */
    private function copy(string $place, array $headers): MockResponse
    {
        $source = $this->objects[ltrim(rawurldecode($headers['x-amz-copy-source']), '/')] ?? null;
        if ($source === null) {
            return self::error(404, 'NoSuchKey');
        }
        $isNew = ($headers['x-amz-metadata-directive'] ?? '') === 'REPLACE';
        $this->put($place, $source['body'], $isNew ? $headers['content-type'] : $source['type'], $isNew ? [] : $source['meta']);

        return self::xml('<CopyObjectResult><ETag>' . $this->etag($place) . '</ETag></CopyObjectResult>');
    }

    private function remove(string $place): MockResponse
    {
        unset($this->objects[$place]);

        return new MockResponse('', ['http_code' => 204]);
    }

    private function removeMany(string $bucket, string $body): MockResponse
    {
        $before = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        if ($xml === false) {
            return self::error(400, 'MalformedXML');
        }
        foreach ($xml->Object as $object) {
            unset($this->objects[rtrim($bucket, '/') . '/' . $object->Key]);
        }

        return self::xml('<DeleteResult/>');
    }

    /** @param array<string, string> $query */
    private function list(string $bucket, array $query): MockResponse
    {
        $prefix = $query['prefix'] ?? '';
        $delimiter = $query['delimiter'] ?? '';
        // S3 writes a space as `+` and leaves the slashes.
        $write = ($query['encoding-type'] ?? '') === 'url'
            ? static fn (string $key): string => str_replace('%2F', '/', urlencode($key))
            : static fn (string $key): string => htmlspecialchars($key, ENT_XML1 | ENT_QUOTES);
        $entries = [];
        foreach ($this->keys(rtrim($bucket, '/')) as $key) {
            if (str_starts_with($key, $prefix)) {
                $end = $delimiter === '' ? false : strpos($key, $delimiter, strlen($prefix));
                $entries[$end === false ? $key : substr($key, 0, $end + 1)] = $end === false;
            }
        }

        $after = isset($query['continuation-token']) ? (string) hex2bin($query['continuation-token']) : null;
        $entries = array_filter($entries, static fn (int|string $name): bool => $after === null || strcmp((string) $name, $after) > 0, ARRAY_FILTER_USE_KEY);
        $page = array_slice($entries, 0, (int) ($query['max-keys'] ?? 1000), true);
        $more = count($page) < count($entries);
        $xml = '<IsTruncated>' . ($more ? 'true' : 'false') . '</IsTruncated>';
        if ($more) {
            $xml .= '<NextContinuationToken>' . bin2hex((string) array_key_last($page)) . '</NextContinuationToken>';
        }
        if (isset($query['encoding-type'])) {
            $xml .= '<EncodingType>' . $query['encoding-type'] . '</EncodingType>';
        }
        foreach ($page as $name => $isObject) {
            $place = rtrim($bucket, '/') . '/' . $name;
            $xml .= !$isObject ? '<CommonPrefixes><Prefix>' . $write((string) $name) . '</Prefix></CommonPrefixes>' : sprintf(
                '<Contents><Key>%s</Key><LastModified>%s</LastModified><ETag>%s</ETag><Size>%d</Size></Contents>',
                $write((string) $name),
                gmdate('Y-m-d\TH:i:s.000\Z', $this->objects[$place]['time']),
                htmlspecialchars((string) $this->etag($place), ENT_XML1 | ENT_QUOTES),
                strlen($this->objects[$place]['body']),
            );
        }

        return self::xml('<ListBucketResult>' . $xml . '</ListBucketResult>');
    }

    private static function xml(string $xml): MockResponse
    {
        return new MockResponse('<?xml version="1.0" encoding="UTF-8"?>' . $xml, ['response_headers' => ['content-type' => 'application/xml']]);
    }
}
