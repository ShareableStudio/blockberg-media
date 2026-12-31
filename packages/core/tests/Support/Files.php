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

/** Small files that are no pictures, built byte by byte: just enough of each format for PHP to recognise it. */
final class Files
{
    /** The first eight bytes of the old Office files and of Windows installers. */
    public const CONTAINER = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    private const FREE = 0xFFFFFFFF;
    private const END = 0xFFFFFFFE;

    public static function doc(): string
    {
        return self::container(['WordDocument', '1Table']);
    }

    public static function xls(): string
    {
        return self::container(['Workbook']);
    }

    /** Excel 5 and 95 call the main part "Book". */
    public static function oldXls(): string
    {
        return self::container(['Book']);
    }

    public static function ppt(): string
    {
        return self::container(['PowerPoint Document', 'Current User']);
    }

    /** With the class id by which an installer of Windows is known. */
    public static function msi(): string
    {
        return self::container(['Property', 'File'], "\x84\x10\x0C\x00\x00\x00\x00\x00\xC0\x00\x00\x00\x00\x00\x00\x46");
    }

    /**
     * The container of the old Office files: a header, one sector with the table of sectors, the directory, and a part
     * of 4096 bytes for each name.
     *
     * @param list<string> $names of the parts
     */
    public static function container(array $names = [], string $classId = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0"): string
    {
        $directorySectors = intdiv(count($names) + 1 + 3, 4);
        $firstPart = 1 + $directorySectors;

        $sectors = [0xFFFFFFFD];
        for ($sector = 1; $sector <= $directorySectors; $sector++) {
            $sectors[] = $sector === $directorySectors ? self::END : $sector + 1;
        }
        $directory = self::entry('Root Entry', 5, $names === [] ? self::FREE : 1, self::FREE, self::END, 0, $classId);
        foreach ($names as $index => $name) {
            $start = $firstPart + $index * 8;
            $next = $index === count($names) - 1 ? self::FREE : $index + 2;
            $directory .= self::entry($name, 2, self::FREE, $next, $start, 4096);
            for ($sector = $start; $sector < $start + 8; $sector++) {
                $sectors[] = $sector === $start + 7 ? self::END : $sector + 1;
            }
        }

        $header = self::CONTAINER . str_repeat("\0", 16)
            . pack('vvvvv', 0x3E, 3, 0xFFFE, 9, 6) . str_repeat("\0", 6)
            . pack('V9', 0, 1, 1, 0, 4096, self::END, 0, self::END, 0)
            . pack('V', 0) . str_repeat("\xFF", 4 * 108);

        return $header
            . pack('V*', ...array_pad($sectors, 128, self::FREE))
            . str_pad($directory, $directorySectors * 512, "\0")
            . str_repeat("\0", 4096 * count($names));
    }

    /** As old Office files write the name of a part: two bytes for a letter. */
    public static function wide(string $text): string
    {
        return implode("\0", str_split($text)) . "\0";
    }

    /**
     * A ZIP file whose entries are stored without compression.
     *
     * @param array<string, string> $entries content by name
     */
    public static function zip(array $entries = ['readme.txt' => 'hello']): string
    {
        $files = '';
        $list = '';
        foreach ($entries as $name => $content) {
            $facts = pack('v5V3v2', 20, 0, 0, 0, 0x21, crc32($content), strlen($content), strlen($content), strlen($name), 0);
            $list .= "PK\x01\x02" . pack('v', 20) . $facts . pack('v3V2', 0, 0, 0, 0, strlen($files)) . $name;
            $files .= "PK\x03\x04" . $facts . $name . $content;
        }

        return $files . $list . "PK\x05\x06" . pack('v4V2v', 0, 0, count($entries), count($entries), strlen($list), strlen($files), 0);
    }

    /** An archive with nothing in it, which is only the end of a ZIP file. */
    public static function emptyZip(): string
    {
        return self::zip([]);
    }

    /** @param string $main such as word/document.xml */
    public static function office(string $main): string
    {
        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>',
            $main => '<?xml version="1.0"?><main/>',
            dirname($main) . '/styles.xml' => '<?xml version="1.0"?><styles/>',
        ]);
    }

    /** @param string $kind text, spreadsheet or presentation */
    public static function openDocument(string $kind): string
    {
        return self::zip([
            'mimetype' => 'application/vnd.oasis.opendocument.' . $kind,
            'content.xml' => '<?xml version="1.0"?><content/>',
        ]);
    }

    public static function rtf(): string
    {
        return '{\rtf1\ansi{\fonttbl{\f0 Arial;}}\f0 Hello\par}';
    }

    /** The main header and the end of an archive of RAR 4, with nothing between. */
    public static function rar(): string
    {
        return "Rar!\x1A\x07\x00" . "\xCF\x90\x73\x00\x00\x0D\x00" . str_repeat("\0", 6) . "\xC4\x3D\x7B\x00\x40\x07\x00";
    }

    public static function sevenZip(): string
    {
        $start = str_repeat("\0", 20);

        return "7z\xBC\xAF\x27\x1C\x00\x04" . pack('V', crc32($start)) . $start;
    }

    /** A drawing of AutoCAD 2000: its version, and a header that is empty. */
    public static function dwg(string $version = 'AC1015'): string
    {
        return $version . str_repeat("\0", 5) . "\x01" . str_repeat("\0", 120);
    }

    /** @param string $brand such as "isom" or "qt  " */
    public static function movie(string $brand): string
    {
        return pack('N', 24) . 'ftyp' . $brand . pack('N', 512) . $brand . 'mp41' . pack('N', 16) . 'mdat' . str_repeat("\0", 8);
    }

    public static function webm(): string
    {
        return "\x1A\x45\xDF\xA3\x8F" . "\x42\x82\x84webm" . "\x42\x87\x81\x02" . "\x42\x85\x81\x02" . str_repeat("\0", 16);
    }

    public static function mp3(): string
    {
        $frame = "\xFF\xFB\x90\x00" . str_repeat("\0", 413);

        return "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat($frame, 4);
    }

    public static function ogg(): string
    {
        $head = "\x01vorbis" . pack('VCVVVVCC', 0, 2, 44100, 0, 128000, 0, 0xB8, 1);

        return 'OggS' . "\x00\x02" . str_repeat("\0", 8) . pack('VVV', 1, 0, 0) . "\x01" . chr(strlen($head)) . $head;
    }

    public static function wav(): string
    {
        $data = str_repeat("\x80", 32);

        return 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8) . 'data' . pack('V', strlen($data)) . $data;
    }

    public static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    private static function entry(string $name, int $type, int $child, int $right, int $start, int $size, string $classId = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0"): string
    {
        return str_pad(self::wide($name), 64, "\0") . pack('vCC', strlen($name) * 2 + 2, $type, 1)
            . pack('V3', self::FREE, $right, $child) . $classId . str_repeat("\0", 20) . pack('V3', $start, $size, 0);
    }
}
