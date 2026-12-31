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

use Blockberg\Media\Image\ImageDriver;
use Blockberg\Media\Image\ImagickDriver;

final class ResizeImagesWithImagickTest extends ResizeImagesCases
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ImagickDriver::isAvailable()) {
            self::markTestSkipped('The imagick extension is not installed.');
        }
    }

    protected function driver(): ImageDriver
    {
        return new ImagickDriver();
    }
}
