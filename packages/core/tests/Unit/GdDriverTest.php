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

final class GdDriverTest extends ImageDriverCases
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!GdDriver::isAvailable()) {
            self::markTestSkipped('The gd extension is not installed.');
        }
    }

    protected function driver(): ImageDriver
    {
        return new GdDriver();
    }
}
