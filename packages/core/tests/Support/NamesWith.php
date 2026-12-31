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

/** A floe that names items with two functions, and remembers what it was asked. */
final class NamesWith implements NamesItems
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param \Closure(string): string      $files
     * @param \Closure(string): string|null $folders by default the names of folders stay as they are
     */
    public function __construct(private readonly \Closure $files, private readonly ?\Closure $folders = null)
    {
    }

    public function fileName(string $name): string
    {
        $this->asked[] = 'file:' . $name;

        return ($this->files)($name);
    }

    public function folderName(string $name): string
    {
        $this->asked[] = 'folder:' . $name;

        return $this->folders === null ? $name : ($this->folders)($name);
    }
}
