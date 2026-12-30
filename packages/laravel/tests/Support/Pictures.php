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

/** Small pictures made with GD, so a test needs no file from anywhere. */
final class Pictures
{
    public static function jpeg(int $width = 8, int $height = 6): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    public static function png(int $width = 8, int $height = 6): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 120, 220));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
