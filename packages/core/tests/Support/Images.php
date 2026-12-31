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

/** Small pictures made with GD, and a way to read a pixel back that does not use the library's own drivers. */
final class Images
{
    public const RED = [255, 0, 0];
    public const GREEN = [0, 255, 0];
    public const BLUE = [0, 0, 255];
    public const YELLOW = [255, 255, 0];

    public static function png(int $width = 4, int $height = 4, array $color = self::RED): string
    {
        return self::encode(self::flat($width, $height, $color), 'png');
    }

    public static function jpeg(int $width = 8, int $height = 8, array $color = self::RED): string
    {
        return self::encode(self::flat($width, $height, $color), 'jpeg');
    }

    public static function gif(int $width = 4, int $height = 4): string
    {
        return self::encode(self::flat($width, $height, self::BLUE), 'gif');
    }

    public static function webp(int $width = 4, int $height = 4): string
    {
        return self::encode(self::flat($width, $height, self::GREEN), 'webp');
    }

    /** Needs GD with AVIF; the library itself does not use it for AVIF, only a test makes the file. */
    public static function avif(int $width = 8, int $height = 8): string
    {
        return self::encode(self::flat($width, $height, self::BLUE), 'avif');
    }

    /** Written by hand, 24 bits for a pixel. A negative height means that the first row is the upper one. */
    public static function bmp(int $width = 4, int $height = 4): string
    {
        $pixels = str_repeat(str_pad(str_repeat("\x00\x00\xFF", $width), intdiv($width * 3 + 3, 4) * 4, "\0"), abs($height));

        return self::bmpHeader($width, $height, strlen($pixels)) . $pixels;
    }

    /**
     * The same picture in a file of many more bytes: with something behind its end, which nobody reads. A smaller picture
     * then has fewer bytes for sure.
     */
    public static function heavy(string $image, int $bytes = 5000): string
    {
        return $image . str_repeat("\0", $bytes);
    }

    /** Black and white dots in no order, in a PNG with one bit for a pixel. Made smaller it is grey, with more bytes. */
    public static function dots(int $width, int $height): string
    {
        $image = imagecreate($width, $height);
        $colors = [(int) imagecolorallocate($image, 0, 0, 0), (int) imagecolorallocate($image, 255, 255, 255)];
        for ($x = 0; $x < $width; $x++) {
            for ($y = 0; $y < $height; $y++) {
                imagesetpixel($image, $x, $y, $colors[crc32($x . '/' . $y) >> 7 & 1]);
            }
        }

        return self::encode($image, 'png');
    }

    /** A GIF whose left half is transparent and whose right half has the colour. */
    public static function halfTransparentGif(int $width, int $height, array $color = self::GREEN): string
    {
        $image = imagecreate($width, $height);
        $clear = (int) imagecolorallocate($image, 255, 0, 255);
        imagecolortransparent($image, $clear);
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($image, ...$color));

        return self::encode($image, 'gif');
    }

    /** Four flat quarters: red top left, green top right, blue bottom left, yellow bottom right. */
    public static function quarters(int $width, int $height, string $format = 'png'): string
    {
        $image = imagecreatetruecolor($width, $height);
        $colors = [
            [0, 0, self::RED], [1, 0, self::GREEN], [0, 1, self::BLUE], [1, 1, self::YELLOW],
        ];
        foreach ($colors as [$column, $row, $color]) {
            imagefilledrectangle(
                $image,
                $column * intdiv($width, 2),
                $row * intdiv($height, 2),
                ($column + 1) * intdiv($width, 2) - 1,
                ($row + 1) * intdiv($height, 2) - 1,
                (int) imagecolorallocate($image, ...$color),
            );
        }

        return self::encode($image, $format);
    }

    /** A PNG whose left half is fully transparent and whose right half is opaque green. */
    public static function halfTransparentPng(int $width = 20, int $height = 10): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocatealpha($image, 0, 255, 0, 0));

        return self::encode($image, 'png');
    }

    /** A header that claims a size, followed by nothing: a picture that would need gigabytes if it were opened. */
    public static function claimingSize(string $format, int $width, int $height): string
    {
        return match ($format) {
            'png' => "\x89PNG\r\n\x1a\n" . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0)) . self::chunk('IEND', ''),
            'gif' => 'GIF89a' . pack('vv', $width, $height) . "\x00\x00\x00;",
            'jpeg' => "\xFF\xD8\xFF\xC0" . pack('nCnnC', 17, 8, $height, $width, 3) . "\x01\x22\x00\x02\x11\x01\x03\x11\x01" . "\xFF\xD9",
            'bmp' => self::bmpHeader($width, $height, 4) . "\0\0\0\0",
            default => throw new \InvalidArgumentException($format),
        };
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} red, green, blue, alpha (0 opaque, 127 clear) */
    public static function pixel(string $image, int $x, int $y): array
    {
        $resource = imagecreatefromstring($image);
        self::assertImage($resource);
        // Without this, imagecolorat() gives the index in the palette of a picture that has one.
        imagepalettetotruecolor($resource);
        $value = imagecolorat($resource, $x, $y);

        return [($value >> 16) & 255, ($value >> 8) & 255, $value & 255, ($value >> 24) & 127];
    }

    /** The name of the nearest of the four colours of quarters(): R, G, B or Y. */
    public static function colorAt(string $image, int $x, int $y): string
    {
        [$red, $green, $blue] = self::pixel($image, $x, $y);
        $best = 'R';
        $distance = PHP_INT_MAX;
        foreach (['R' => self::RED, 'G' => self::GREEN, 'B' => self::BLUE, 'Y' => self::YELLOW] as $name => $color) {
            $gap = ($red - $color[0]) ** 2 + ($green - $color[1]) ** 2 + ($blue - $color[2]) ** 2;
            if ($gap < $distance) {
                $distance = $gap;
                $best = $name;
            }
        }

        return $best;
    }

    /** The colour names of the four quarters, row by row, such as "RG/BY". */
    public static function layout(string $image): string
    {
        [$width, $height] = self::size($image);
        $left = intdiv($width, 4);
        $right = intdiv($width * 3, 4);
        $top = intdiv($height, 4);
        $bottom = intdiv($height * 3, 4);

        return self::colorAt($image, $left, $top) . self::colorAt($image, $right, $top) . '/'
            . self::colorAt($image, $left, $bottom) . self::colorAt($image, $right, $bottom);
    }

    /** @return array{0: int, 1: int} */
    public static function size(string $image): array
    {
        $size = getimagesizefromstring($image);
        if ($size === false) {
            throw new \RuntimeException('Not a picture.');
        }

        return [$size[0], $size[1]];
    }

    private static function flat(int $width, int $height, array $color): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, ...$color));

        return $image;
    }

    private static function encode(\GdImage $image, string $format): string
    {
        ob_start();
        match ($format) {
            'png' => imagepng($image),
            'jpeg' => imagejpeg($image, null, 95),
            'gif' => imagegif($image),
            'webp' => imagewebp($image, null, 90),
            'avif' => imageavif($image, null, 60),
        };

        return (string) ob_get_clean();
    }

    private static function bmpHeader(int $width, int $height, int $bytes): string
    {
        return 'BM' . pack('VvvV', 54 + $bytes, 0, 0, 54) . pack('VVVvvV6', 40, $width, $height, 1, 24, 0, $bytes, 2835, 2835, 0, 0);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    private static function assertImage(\GdImage|false $image): void
    {
        if ($image === false) {
            throw new \RuntimeException('Not a picture.');
        }
    }
}
