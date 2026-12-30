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

namespace Blockberg\Media\Tests\Support;

use Blockberg\Media\Security\HttpFetcher;
use Blockberg\Media\Security\UrlTarget;

/** The network: answers come from a queue (or from a function of the target) and every request is recorded. */
final class FakeFetcher implements HttpFetcher
{
    /** @var list<UrlTarget> */
    public array $requests = [];

    public int $lastMaxBytes = 0;

    /**
     * @param list<array{status: int, body?: string, location?: ?string, name?: ?string}> $answers
     * @param \Closure(UrlTarget): array{status: int, body?: string, location?: ?string, name?: ?string}|null $always
     */
    public function __construct(
        private array $answers = [],
        private readonly ?\Closure $always = null,
    ) {
    }

    public function fetch(UrlTarget $target, $output, int $maxBytes): array
    {
        $this->requests[] = $target;
        $this->lastMaxBytes = $maxBytes;
        $answer = $this->always !== null ? ($this->always)($target) : array_shift($this->answers);
        if ($answer === null) {
            throw new \LogicException('The fake network has no answer left.');
        }
        fwrite($output, $answer['body'] ?? '');

        return ['status' => $answer['status'], 'location' => $answer['location'] ?? null, 'name' => $answer['name'] ?? null];
    }
}
