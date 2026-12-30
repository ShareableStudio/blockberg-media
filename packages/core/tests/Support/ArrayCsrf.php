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

use Blockberg\Media\Security\Csrf;

/** A token kept in memory, so tests need no session. */
final class ArrayCsrf implements Csrf
{
    public const TOKEN = 'test-token-0123456789';

    public function token(): string
    {
        return self::TOKEN;
    }

    public function check(string $token): bool
    {
        return hash_equals(self::TOKEN, $token);
    }
}
