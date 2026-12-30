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

namespace Blockberg\Media\Yii3\Tests\Support;

use Yiisoft\Session\SessionInterface;

/** A session that lives in memory, so tokens and the signed-in user last from one request to the next. */
final class ArraySession implements SessionInterface
{
    /** @var array<string, mixed> */
    private array $data = [];
    private bool $active = true;

    public function get(string $key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, $value): void
    {
        $this->data[$key] = $value;
    }

    public function close(): void
    {
    }

    public function open(): void
    {
        $this->active = true;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getId(): ?string
    {
        return 'test-session';
    }

    public function setId(string $sessionId): void
    {
    }

    public function regenerateId(): void
    {
    }

    public function discard(): void
    {
    }

    public function getName(): string
    {
        return 'test';
    }

    public function all(): array
    {
        return $this->data;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function pull(string $key, $default = null)
    {
        $value = $this->get($key, $default);
        unset($this->data[$key]);

        return $value;
    }

    public function clear(): void
    {
        $this->data = [];
    }

    public function destroy(): void
    {
        $this->data = [];
    }

    public function getCookieParameters(): array
    {
        return [];
    }
}
