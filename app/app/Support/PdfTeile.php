<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Large collective PDFs come in parts: dompdf keeps a whole document in memory,
 * and common shared hosting allows only 128 MB per request.
 */
class PdfTeile
{
    public const HOECHSTENS = 100;

    /** Measured: about 48 MB base load, up to 1.3 MB per letter with QR payment part; with reserve for logos and photos. */
    private const GRUNDLAST_MB = 64;

    private const PRO_BRIEF_MB = 1.5;

    /** Letters per part, derived from the host's memory limit (128 MB gives 42). */
    public static function groesse(?string $limit = null): int
    {
        $mb = self::megabyte($limit ?? (string) ini_get('memory_limit'));
        if ($mb === null) {
            return self::HOECHSTENS;
        }

        return max(10, min(self::HOECHSTENS, (int) floor(($mb - self::GRUNDLAST_MB) / self::PRO_BRIEF_MB)));
    }

    /** null means no limit. */
    private static function megabyte(string $limit): ?float
    {
        $limit = trim($limit);
        if ($limit === '' || $limit === '-1') {
            return null;
        }
        $zahl = (float) $limit;

        return match (strtolower(substr($limit, -1))) {
            'g' => $zahl * 1024,
            'm' => $zahl,
            'k' => $zahl / 1024,
            default => $zahl / 1048576,
        };
    }

    /** The requested part (counted from 1) of an ordered list; without a part the first one. */
    public static function teil(Collection $liste, ?int $teil): Collection
    {
        $teil = max(1, $teil ?? 1);

        $groesse = self::groesse();

        return $liste->slice(($teil - 1) * $groesse, $groesse)->values();
    }

    /**
     * The ids in parts, in the order given; each group (the letters of one envelope) stays in one part.
     *
     * @param  Collection<int, int[]>  $gruppen
     * @return int[][]
     */
    public static function stapel(Collection $gruppen): array
    {
        $teile = [];
        $teil = [];
        foreach ($gruppen as $ids) {
            if ($teil && count($teil) + count($ids) > self::groesse()) {
                $teile[] = $teil;
                $teil = [];
            }
            array_push($teil, ...$ids);
        }

        return $teil ? [...$teile, $teil] : $teile;
    }
}
