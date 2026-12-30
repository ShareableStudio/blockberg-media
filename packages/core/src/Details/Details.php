<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Media\Details;

/** What people wrote about a file. */
final class Details
{
    public function __construct(
        public readonly string $alt = '',
        public readonly string $caption = '',
    ) {
    }
}
