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

use Blockberg\Media\Floe\NamesItems;

/** A floe that needs a dependency: the container makes it from its class name. */
final class PrefixNames implements NamesItems
{
    public function __construct(private readonly Prefix $prefix)
    {
    }

    public function fileName(string $name): string
    {
        return $this->prefix->text . $name;
    }

    public function folderName(string $name): string
    {
        return $this->prefix->text . $name;
    }
}
