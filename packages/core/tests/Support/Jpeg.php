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

/** JPEG segments written by hand, so a test can say exactly what a file carries. */
final class Jpeg
{
    public const LOCATION_TEXT = 'Taken at 10.762622 106.660172 by SecretCam';

    public static function segment(int $marker, string $payload): string
    {
        return "\xFF" . chr($marker) . pack('n', strlen($payload) + 2) . $payload;
    }

    /** An Exif block (APP1). With a location it also carries a description and a GPS directory. */
    public static function exif(int $orientation, bool $withLocation = false): string
    {
        $entry = static fn (int $tag, int $type, int $count, string $value): string => pack('nnN', $tag, $type, $count) . $value;
        $orientationEntry = $entry(0x0112, 3, 1, pack('nn', $orientation, 0));
        if (!$withLocation) {
            $tiff = "MM\x00\x2A" . pack('N', 8) . pack('n', 1) . $orientationEntry . pack('N', 0);

            return self::segment(0xE1, "Exif\0\0" . $tiff);
        }
        $description = self::LOCATION_TEXT . "\0";
        $gps = 8 + 2 + 3 * 12 + 4 + strlen($description);
        $latitude = $gps + 2 + 4 * 12 + 4;
        $longitude = $latitude + 24;
        $rational = static fn (array $parts): string => implode('', array_map(static fn (int $n): string => pack('NN', $n, 1), $parts));
        $tiff = "MM\x00\x2A" . pack('N', 8)
            . pack('n', 3)
            . $entry(0x010E, 2, strlen($description), pack('N', 8 + 2 + 3 * 12 + 4))
            . $orientationEntry
            . $entry(0x8825, 4, 1, pack('N', $gps))
            . pack('N', 0)
            . $description
            . pack('n', 4)
            . $entry(0x0001, 2, 2, "N\0\0\0")
            . $entry(0x0002, 5, 3, pack('N', $latitude))
            . $entry(0x0003, 2, 2, "E\0\0\0")
            . $entry(0x0004, 5, 3, pack('N', $longitude))
            . pack('N', 0)
            . $rational([10, 45, 34])
            . $rational([106, 39, 36]);

        return self::segment(0xE1, "Exif\0\0" . $tiff);
    }

    /** Only what stands behind the mark "Exif": the same in a PNG or WebP. */
    public static function tiff(int $orientation): string
    {
        return "MM\x00\x2A" . pack('N', 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', $orientation, 0) . pack('N', 0);
    }

    public static function xmp(string $text): string
    {
        return self::segment(0xE1, "http://ns.adobe.com/xap/1.0/\0" . '<x:xmpmeta xmlns:x="adobe:ns:meta/">' . $text . '</x:xmpmeta>');
    }

    public static function iptc(string $text): string
    {
        return self::segment(0xED, "Photoshop 3.0\x008BIM\x04\x04\x00\x00\x00\x00" . pack('n', strlen($text)) . $text);
    }

    public static function comment(string $text): string
    {
        return self::segment(0xFE, $text);
    }

    public static function icc(string $profile): string
    {
        return self::segment(0xE2, "ICC_PROFILE\0\x01\x01" . $profile);
    }

    /**
     * A grey picture of 16 x 16 that is written in four pieces with a restart marker (D0, D1, D2) between them, as
     * cameras and editors write one. Made by hand, so that it does not depend on what an image library can write.
     */
    public static function withRestartMarkers(): string
    {
        $quantization = self::segment(0xDB, "\x00" . str_repeat("\x10", 64));
        $frame = self::segment(0xC0, pack('CnnC', 8, 16, 16, 1) . "\x01\x11\x00");
        // Two codes of two bits each: DC "00" size 0 and "01" size 2; AC "00" end of block and "01" a run of 16 zeros.
        $dc = self::segment(0xC4, "\x00" . pack('C16', 0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0) . "\x00\x02");
        $ac = self::segment(0xC4, "\x10" . pack('C16', 0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0) . "\x00\xF0");
        $interval = self::segment(0xDD, pack('n', 1));
        $scan = self::segment(0xDA, "\x01\x01\x00\x00\x3F\x00");
        // One block: DC "01" + "11" (3), then end of block "00", padded with ones.
        $block = "\x73";

        return "\xFF\xD8" . self::segment(0xE0, "JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00")
            . $quantization . $frame . $dc . $ac . $interval . $scan
            . $block . "\xFF\xD0" . $block . "\xFF\xD1" . $block . "\xFF\xD2" . $block . "\xFF\xD9";
    }

    /** Puts segments behind the first one (the JFIF header GD writes). */
    public static function withSegments(string $jpeg, string ...$segments): string
    {
        $afterJfif = 4 + unpack('n', substr($jpeg, 4, 2))[1];

        return substr($jpeg, 0, $afterJfif) . implode('', $segments) . substr($jpeg, $afterJfif);
    }
}
