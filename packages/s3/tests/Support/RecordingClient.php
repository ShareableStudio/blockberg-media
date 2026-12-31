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

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/** The real network. It keeps what was asked, and can let something else happen just before a request. */
final class RecordingClient implements HttpClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    public array $requests = [];

    /** @var \Closure(string, string): void|null gets the method and the address */
    public ?\Closure $before = null;

    public function __construct(private HttpClientInterface $client)
    {
    }

    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if ($this->before !== null) {
            ($this->before)($method, $url);
        }
        $headers = [];
        foreach ($options['headers'] ?? [] as $name => $value) {
            $headers[strtolower((string) $name)] = is_array($value) ? implode(',', $value) : (string) $value;
        }
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers];

        return $this->client->request($method, $url, $options);
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->client->stream($responses, $timeout);
    }

    public function withOptions(array $options): static
    {
        $clone = clone $this;
        $clone->client = $this->client->withOptions($options);

        return $clone;
    }
}
