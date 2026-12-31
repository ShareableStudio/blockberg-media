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

namespace Blockberg\Media\Tests\Unit;

use Blockberg\Media\Image\GdDriver;
use Blockberg\Media\Image\ImageDriver;

final class ResizeImagesWithGdTest extends ResizeImagesCases
{
    protected function driver(): ImageDriver
    {
        return new GdDriver();
    }
}
