<?php

namespace App\Support;

/**
 * Portrait photos for letters, prepared with GD (available on common shared hosting):
 * a centred square at upload, a round PNG for the PDF, because the PDF renderer cannot clip images.
 */
final class Foto
{
    public const KANTE = 400;

    // A decoded image needs about 5 bytes per pixel; shared hosting often allows only 128 MB per request.
    public const MAX_PIXEL = 16_000_000;

    /** True if the file is too large to decode safely; checked from the header, without decoding. */
    public static function zuGross(string $pfad): bool
    {
        $groesse = @getimagesize($pfad);

        return ! $groesse || $groesse[0] * $groesse[1] > self::MAX_PIXEL;
    }

    /** Square JPEG of the uploaded photo, upright and centred; null if it is no readable image. */
    public static function quadrat(string $pfad): ?string
    {
        if (self::zuGross($pfad)) {
            return null;
        }
        $bild = @imagecreatefromstring((string) file_get_contents($pfad));
        if (! $bild) {
            return null;
        }
        // Shrink before rotating, so the rotation never copies the full-size image.
        $bild = self::aufrecht(self::verkleinert($bild, 1200), $pfad);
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

    private static function verkleinert(\GdImage $bild, int $laengsteSeite): \GdImage
    {
        $w = imagesx($bild);
        $h = imagesy($bild);
        if (max($w, $h) <= $laengsteSeite) {
            return $bild;
        }
        $faktor = $laengsteSeite / max($w, $h);

        return imagescale($bild, (int) round($w * $faktor), (int) round($h * $faktor)) ?: $bild;
    }

    /** Phone photos store their rotation in EXIF; apply it so the face is upright. */
    private static function aufrecht(\GdImage $bild, string $pfad): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($pfad) : false;
        $winkel = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

        return $winkel ? imagerotate($bild, $winkel, 0) : $bild;
    }
}
