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

use Blockberg\Media\Exception\MediaException;
use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImageEdit;

/** A real driver that remembers what it was asked to change, and fails when a test wants it to. */
final class WatchedDriver implements ImageDriver
{
    /** @var list<string> the MIME types of the pictures it was given */
    public array $edited = [];

    public function __construct(private readonly ImageDriver $driver, private readonly ?MediaException $failure = null)
    {
    }

    public function supports(string $mime): bool
    {
        return $this->driver->supports($mime);
    }

    public function edit(string $source, string $sourceMime, string $target, string $targetMime, ImageEdit $edit): void
    {
        $this->edited[] = $sourceMime;
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->driver->edit($source, $sourceMime, $target, $targetMime, $edit);
    }
}
