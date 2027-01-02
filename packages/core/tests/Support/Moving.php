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

/**
 * Moving pictures, put together from still ones of GD. Each has a twin that is built in the same way and stands still, to
 * show that it is the movement that makes the difference and not the way the file was made.
 */
final class Moving
{
    private const CONTROL = "\x21\xF9\x04\x00\x0A\x00\x00\x00";

    /**
     * @param list<string> $before what stands in front of each picture, so one entry for each: usually the block that says
     *                             how long it is shown
     */
    public static function gif(int $width, int $height, array $before = [self::CONTROL, self::CONTROL]): string
    {
        $still = Images::gif($width, $height);
        $colors = 13 + 3 * (2 << (ord($still[10]) & 7));
        $picture = substr($still, $colors, -1);
        if ($picture[0] !== ',') {
            throw new \LogicException('GD wrote something in front of the picture.');
        }

        return 'GIF89a' . substr($still, 6, $colors - 6) . "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00"
            . implode('', array_map(static fn (string $block): string => $block . $picture, $before)) . ';';
    }

    /** The block in front of a picture of a GIF is optional: without one, it is shown without a pause. */
    public static function gifWhoseFirstPictureHasNoControlBlock(int $width, int $height): string
    {
        return self::gif($width, $height, ['', self::CONTROL]);
    }

    /** With a comment between the block and its picture, as some programs write one. */
    public static function gifWithComments(int $width, int $height): string
    {
        $block = self::CONTROL . "\x21\xFE\x05hello\x00";

        return self::gif($width, $height, [$block, $block]);
    }

    public static function stillGif(int $width, int $height): string
    {
        return self::gif($width, $height, [self::CONTROL]);
    }

    /** @param string $text a text chunk in front of everything that moves; none when empty */
    public static function png(int $width, int $height, string $text = ''): string
    {
        [$header, $data] = self::partsOfPng(Images::png($width, $height));
        $control = static fn (int $number): string => pack('N5n2C2', $number, $width, $height, 0, 0, 1, 10, 0, 0);

        return $header . self::text($text)
            . self::chunk('acTL', pack('NN', 2, 0)) . self::chunk('fcTL', $control(0)) . self::chunk('IDAT', $data)
            . self::chunk('fcTL', $control(1)) . self::chunk('fdAT', pack('N', 2) . $data) . self::chunk('IEND', '');
    }

    public static function stillPng(int $width, int $height, string $text = ''): string
    {
        [$header, $data] = self::partsOfPng(Images::png($width, $height));

        return $header . self::text($text) . self::chunk('IDAT', $data) . self::chunk('IEND', '');
    }

    /** @param int $profile bytes of a colour profile in front of the mark of the movement; 0 for none */
    public static function webp(int $width, int $height, int $profile = 0): string
    {
        $size = substr(pack('V', $width - 1), 0, 3) . substr(pack('V', $height - 1), 0, 3);
        $frame = self::part('ANMF', "\0\0\0\0\0\0" . $size . "\x64\0\0" . "\0" . substr(Images::webp($width, $height), 12));

        return self::riff(
            self::part('VP8X', chr(2 | ($profile > 0 ? 0x20 : 0)) . "\0\0\0" . $size)
            . ($profile > 0 ? self::part('ICCP', str_repeat('p', $profile)) : '')
            . self::part('ANIM', "\xFF\xFF\xFF\xFF\0\0") . $frame . $frame,
        );
    }

    /** With the same long header as a moving one. */
    public static function stillWebp(int $width, int $height, int $profile = 0): string
    {
        $size = substr(pack('V', $width - 1), 0, 3) . substr(pack('V', $height - 1), 0, 3);

        return self::riff(
            self::part('VP8X', ($profile > 0 ? "\x20" : "\0") . "\0\0\0" . $size)
            . ($profile > 0 ? self::part('ICCP', str_repeat('p', $profile)) : '')
            . substr(Images::webp($width, $height), 12),
        );
    }

    /** A still PNG of four quarters that says in EXIF how it is turned: in front of the pixels, where browsers look, or behind. */
    public static function turnedPng(int $width, int $height, string $exif, bool $behind = false): string
    {
        [$header, $data] = self::partsOfPng(Images::quarters($width, $height));
        $pixels = self::chunk('IDAT', $data);
        $turned = self::chunk('eXIf', $exif);

        return $header . ($behind ? $pixels . $turned : $turned . $pixels) . self::chunk('IEND', '');
    }

    /** A still WebP of four quarters that says in EXIF, behind the pixels, how it is turned. */
    public static function turnedWebp(int $width, int $height, string $exif): string
    {
        $size = substr(pack('V', $width - 1), 0, 3) . substr(pack('V', $height - 1), 0, 3);

        return self::riff(self::part('VP8X', "\x08\0\0\0" . $size) . substr(Images::quarters($width, $height, 'webp'), 12) . self::part('EXIF', $exif));
    }

    /** @return array{0: string, 1: string} the signature with the header, and the pixels */
    private static function partsOfPng(string $png): array
    {
        $data = '';
        for ($at = 8; $at < strlen($png); $at += 12 + $length) {
            $length = unpack('N', $png, $at)[1];
            if (substr($png, $at + 4, 4) === 'IDAT') {
                $data .= substr($png, $at + 8, $length);
            }
        }

        return [substr($png, 0, 33), $data];
    }

    private static function text(string $text): string
    {
        return $text === '' ? '' : self::chunk('tEXt', "Comment\0" . $text);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    private static function part(string $name, string $data): string
    {
        return $name . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');
    }

    private static function riff(string $parts): string
    {
        return 'RIFF' . pack('V', 4 + strlen($parts)) . 'WEBP' . $parts;
    }
}
