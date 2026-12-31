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

/** A new file that was checked and is not stored yet. */
final class Upload
{
    /**
     * @param string $name with its extension, as it will be stored unless the name is taken
     * @param string $mime the type that belongs to the extension
     * @param string $path of a temporary file with the content: read it only, it is gone after the upload
     */
    public function __construct(
        public readonly string $name,
        public readonly string $mime,
        public readonly string $path,
    ) {
    }
}
