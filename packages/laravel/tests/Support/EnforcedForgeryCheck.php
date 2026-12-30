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

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Laravel's own forgery check, switched on. The real one lets every request through while the application runs
 * unit tests, which would hide whether it gets in the way of the library.
 */
final class EnforcedForgeryCheck extends PreventRequestForgery
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
