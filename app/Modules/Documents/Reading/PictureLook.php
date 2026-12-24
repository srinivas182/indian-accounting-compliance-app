<?php

declare(strict_types=1);

namespace App\Modules\Documents\Reading;

/**
 * A 64-bit print of how a picture looks (difference hash). Two photos or copies of
 * the same bill have prints that differ in only a few places.
 */
final class PictureLook
{
    public const SAME = 6;

    public static function of(string $file): ?string
    {
        $size = @getimagesize($file);

        // A small file can hold a huge picture that fills the memory.
        if ($size === false || $size[0] * $size[1] > 60_000_000) {
            return null;
        }

        $picture = @imagecreatefromstring((string) file_get_contents($file));

        if ($picture === false) {
            return null;
        }

        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $picture, 0, 0, 0, 0, 9, 8, imagesx($picture), imagesy($picture));
        $bits = '';

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= self::light($small, $x, $y) > self::light($small, $x + 1, $y) ? '1' : '0';
            }
        }

        return implode('', array_map(fn (string $four): string => dechex((int) bindec($four)), str_split($bits, 4)));
    }

    public static function difference(string $a, string $b): int
    {
        if (strlen($a) !== strlen($b)) {
            return 64;
        }

        $count = 0;

        foreach (str_split($a) as $place => $letter) {
            $count += substr_count(decbin((int) hexdec($letter) ^ (int) hexdec($b[$place])), '1');
        }

        return $count;
    }

    private static function light(\GdImage $picture, int $x, int $y): int
    {
        $colour = (int) imagecolorat($picture, $x, $y);

        return 299 * (($colour >> 16) & 255) + 587 * (($colour >> 8) & 255) + 114 * ($colour & 255);
    }
}
