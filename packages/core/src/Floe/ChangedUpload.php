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

namespace Blockberg\Media\Floe;

/** What is stored instead of an upload. */
final class ChangedUpload
{
    /**
     * @param string|null $name with the extension that belongs to the content; null to keep the name
     */
    public function __construct(
        public readonly string $content,
        public readonly ?string $name = null,
    ) {
    }
}
