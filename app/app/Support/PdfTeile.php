<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Large collective PDFs come in parts: dompdf keeps a whole document in memory,
 * and common shared hosting allows only 128 MB per request.
 */
class PdfTeile
{
    public const GROESSE = 100;

    /** The requested part (counted from 1) of an ordered list; without a part the first one. */
    public static function teil(Collection $liste, ?int $teil): Collection
    {
        $teil = max(1, $teil ?? 1);

        return $liste->slice(($teil - 1) * self::GROESSE, self::GROESSE)->values();
    }

    /** @return int[][] the ids in parts, in the order given */
    public static function stapel(Collection $ids): array
    {
        return $ids->values()->chunk(self::GROESSE)->map(fn (Collection $c) => $c->values()->all())->all();
    }
}
