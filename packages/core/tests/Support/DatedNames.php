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

use Blockberg\Media\Floe\NamesItems;

/** The example of docs/floes.md: the date in front of every file. */
final class DatedNames implements NamesItems
{
    public function fileName(string $name): string
    {
        // A file that is renamed has its date already.
        return preg_match('/^\d{4}-\d\d-\d\d-/', $name) === 1 ? $name : date('Y-m-d') . '-' . $name;
    }

    public function folderName(string $name): string
    {
        return $name;
    }
}
