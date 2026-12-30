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

namespace Blockberg\Media\Laravel\Tests\Support;

use Blockberg\Media\Security\Csrf;

/** A token that never changes, for a test that replaces Config itself. */
final class FixedCsrf implements Csrf
{
    public const TOKEN = 'fixed-test-token';

    public function token(): string
    {
        return self::TOKEN;
    }

    public function check(string $token): bool
    {
        return hash_equals(self::TOKEN, $token);
    }
}
