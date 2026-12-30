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

    /** Puts segments behind the first one (the JFIF header GD writes). */
    public static function withSegments(string $jpeg, string ...$segments): string
    {
        $afterJfif = 4 + unpack('n', substr($jpeg, 4, 2))[1];

        return substr($jpeg, 0, $afterJfif) . implode('', $segments) . substr($jpeg, $afterJfif);
    }
}
