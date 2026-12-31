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

use Blockberg\Media\Floe\NamesItems;

/** A floe that puts a text in front of the extension of a file, and at the end of a folder. */
final class AppendNames implements NamesItems
{
    public function __construct(private readonly string $suffix)
    {
    }

    public function fileName(string $name): string
    {
        $dot = strrpos($name, '.');

        return $dot === false ? $name . $this->suffix : substr($name, 0, $dot) . $this->suffix . substr($name, $dot);
    }

    public function folderName(string $name): string
    {
        return $name . $this->suffix;
    }
}
