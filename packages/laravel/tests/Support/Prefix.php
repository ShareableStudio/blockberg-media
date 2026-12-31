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

/** A dependency of a floe: something the container has to give it. */
final class Prefix
{
    public function __construct(public readonly string $text = 'unset-')
    {
    }
}
