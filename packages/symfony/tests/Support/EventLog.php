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

namespace Blockberg\Media\Symfony\Tests\Support;

/** Collects the events of the library that reached a listener of the framework. */
final class EventLog
{
    /** @var list<object> */
    public static array $heard = [];

    public function __invoke(object $event): void
    {
        self::$heard[] = $event;
    }
}
