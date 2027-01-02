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

/** Colour profiles made by hand, and a way to find them in a file that does not use the library's own code. */
final class Icc
{
    /**
     * A header that image libraries accept, and as many bytes behind it as wanted.
     *
     * @param string $colors the colour space, four letters: "RGB ", "CMYK" or "GRAY"
     */
    public static function profile(string $colors = 'RGB ', int $bytes = 132): string
    {
        $header = pack('N', $bytes) . "\0\0\0\0" . "\x02\x10\0\0" . 'mntr' . $colors . 'XYZ ' . pack('n6', 2026, 1, 1, 0, 0, 0)
            . 'acsp' . str_repeat("\0", 28) . pack('N3', 0xF6D6, 0x10000, 0xD32D) . str_repeat("\0", 48);
        // No tags. What follows is different everywhere, so a piece in the wrong place is seen.
        $rest = '';
        for ($number = 0; strlen($rest) < $bytes - 132; $number++) {
            $rest .= sprintf('%08d', $number);
        }

        return $header . "\0\0\0\0" . substr($rest, 0, $bytes - 132);
    }

    /** The profile as segments of a JPEG, each with its number and how many there are. */
    public static function jpegSegments(string $profile, int $pieces = 1): string
    {
        $segments = '';
        foreach (str_split($profile, intdiv(strlen($profile) + $pieces - 1, $pieces)) as $index => $piece) {
            $segments .= Jpeg::segment(0xE2, "ICC_PROFILE\0" . chr($index + 1) . chr($pieces) . $piece);
        }

        return $segments;
    }

    /** Puts the profile behind the header of a PNG. */
    public static function inPng(string $png, string $profile): string
    {
        $data = "test\0\0" . gzcompress($profile);

        return substr($png, 0, 33) . pack('N', strlen($data)) . 'iCCP' . $data . pack('N', crc32('iCCP' . $data)) . substr($png, 33);
    }

    /** The profile put together from its segments; empty when there is none. */
    public static function ofJpeg(string $jpeg): string
    {
        $profile = '';
        for ($at = 2; $at + 4 <= strlen($jpeg) && ord($jpeg[$at + 1]) !== 0xDA; $at += 2 + $length) {
            $length = unpack('n', $jpeg, $at + 2)[1];
            if ($jpeg[$at + 1] === "\xE2" && substr($jpeg, $at + 4, 12) === "ICC_PROFILE\0") {
                $profile .= substr($jpeg, $at + 18, $length - 16);
            }
        }

        return $profile;
    }

    /** The profile of a PNG, only when it stands before the pixels and its checksum is right; otherwise empty. */
    public static function ofPng(string $png): string
    {
        for ($at = 8; $at + 12 <= strlen($png); $at += 12 + $length) {
            $length = unpack('N', $png, $at)[1];
            $type = substr($png, $at + 4, 4);
            $data = substr($png, $at + 8, $length);
            if ($type === 'IDAT') {
                break;
            }
            if ($type === 'iCCP' && pack('N', crc32($type . $data)) === substr($png, $at + 8 + $length, 4)) {
                return (string) gzuncompress(substr($data, (int) strpos($data, "\0") + 2));
            }
        }

        return '';
    }
}
