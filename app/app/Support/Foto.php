<?php

namespace App\Support;

/**
 * Portrait photos for letters, prepared with GD (available on common shared hosting):
 * a centred square at upload, a round PNG for the PDF, because the PDF renderer cannot clip images.
 */
final class Foto
{
    public const KANTE = 400;

    /** Square JPEG of the uploaded photo, upright and centred; null if it is no readable image. */
    public static function quadrat(string $pfad): ?string
    {
        $bild = @imagecreatefromstring((string) file_get_contents($pfad));
        if (! $bild) {
            return null;
        }
        $bild = self::aufrecht($bild, $pfad);
        $w = imagesx($bild);
        $h = imagesy($bild);
        $seite = min($w, $h);
        // Portraits usually have the face in the upper part, so a tall photo is cropped from the upper third.
        $y = $h > $w ? (int) (($h - $seite) / 3) : 0;
        $ziel = imagecreatetruecolor(self::KANTE, self::KANTE);
        imagefill($ziel, 0, 0, imagecolorallocate($ziel, 255, 255, 255));
        imagecopyresampled($ziel, $bild, 0, 0, (int) (($w - $seite) / 2), $y, self::KANTE, self::KANTE, $seite, $seite);
        ob_start();
        imagejpeg($ziel, null, 85);

        return (string) ob_get_clean();
    }

    /** The same photo as a round PNG with a transparent corner area. */
    public static function rund(string $jpeg, int $kante = 240): string
    {
        $quelle = imagecreatefromstring($jpeg);
        $ziel = imagecreatetruecolor($kante, $kante);
        imagealphablending($ziel, false);
        imagesavealpha($ziel, true);
        imagecopyresampled($ziel, $quelle, 0, 0, 0, 0, $kante, $kante, imagesx($quelle), imagesy($quelle));
        $leer = imagecolorallocatealpha($ziel, 255, 255, 255, 127);
        $r = $kante / 2;
        for ($x = 0; $x < $kante; $x++) {
            for ($y = 0; $y < $kante; $y++) {
                if ((($x - $r + .5) ** 2) + (($y - $r + .5) ** 2) > $r ** 2) {
                    imagesetpixel($ziel, $x, $y, $leer);
                }
            }
        }
        ob_start();
        imagepng($ziel);

        return (string) ob_get_clean();
    }

    /** Phone photos store their rotation in EXIF; apply it so the face is upright. */
    private static function aufrecht(\GdImage $bild, string $pfad): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($pfad) : false;
        $winkel = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

        return $winkel ? imagerotate($bild, $winkel, 0) : $bild;
    }
}
