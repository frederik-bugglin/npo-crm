<?php

namespace App\Support;

use Sprain\SwissQrBill\Reference\QrPaymentReferenceGenerator;
use Sprain\SwissQrBill\Reference\RfCreditorReferenceGenerator;

/**
 * Payment references that the bank statement import can read back.
 * Payload: purpose (2 digits) + contact id (8) + document id (8) = 18 digits.
 * With a QR-IBAN it becomes a 27-digit QR reference, otherwise an ISO 11649 creditor reference (RF…).
 */
final class Referenz
{
    public const ZWECK_ALLGEMEIN = 10;

    public const ZWECK_BEITRAG = 20;

    public const ZWECK_SPENDE = 30;

    public static function nutzlast(int $zweck, int $kontaktId, int $belegId = 0): string
    {
        return str_pad((string) $zweck, 2, '0', STR_PAD_LEFT)
            .str_pad((string) $kontaktId, 8, '0', STR_PAD_LEFT)
            .str_pad((string) $belegId, 8, '0', STR_PAD_LEFT);
    }

    public static function qr(int $zweck, int $kontaktId, int $belegId = 0): string
    {
        return QrPaymentReferenceGenerator::generate(null, self::nutzlast($zweck, $kontaktId, $belegId));
    }

    public static function scor(int $zweck, int $kontaktId, int $belegId = 0): string
    {
        return RfCreditorReferenceGenerator::generate(self::nutzlast($zweck, $kontaktId, $belegId));
    }

    /**
     * Reads a reference from a bank statement.
     *
     * @return array{zweck: int, kontakt_id: int, beleg_id: int}|null null if it is not one of ours or invalid
     */
    public static function lies(?string $referenz): ?array
    {
        $r = strtoupper(preg_replace('/\s+/', '', (string) $referenz));

        if (preg_match('/^RF(\d{2})(\d{18})$/', $r, $m)) {
            if (Iban::mod97($m[2].'RF'.$m[1]) !== 1) {
                return null;
            }
            $nutzlast = $m[2];
        } elseif (preg_match('/^\d{27}$/', $r)) {
            if (self::mod10(substr($r, 0, 26)) !== (int) $r[26] || substr($r, 0, 8) !== '00000000') {
                return null;
            }
            $nutzlast = substr($r, 8, 18);
        } else {
            return null;
        }

        return ['zweck' => (int) substr($nutzlast, 0, 2), 'kontakt_id' => (int) substr($nutzlast, 2, 8), 'beleg_id' => (int) substr($nutzlast, 10, 8)];
    }

    /** 'QRR' for a QR reference, 'SCOR' for a creditor reference (RF), null if it is neither or its check digit is wrong. */
    public static function art(string $referenz): ?string
    {
        $r = strtoupper(str_replace(' ', '', $referenz));
        if (preg_match('/^\d{27}$/', $r)) {
            return self::mod10(substr($r, 0, 26)) === (int) $r[26] ? 'QRR' : null;
        }
        if (preg_match('/^RF\d{2}[A-Z0-9]{1,21}$/', $r)) {
            return Iban::mod97(substr($r, 4).substr($r, 0, 4)) === 1 ? 'SCOR' : null;
        }

        return null;
    }

    /** Recursive modulo 10 check digit as used by Swiss QR references. */
    public static function mod10(string $ziffern): int
    {
        $tabelle = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5];
        $uebertrag = 0;
        foreach (str_split($ziffern) as $z) {
            $uebertrag = $tabelle[($uebertrag + (int) $z) % 10];
        }

        return (10 - $uebertrag) % 10;
    }

    /** Groups for display: QR reference in blocks of 5 from the right, RF in blocks of 4. */
    public static function formatiere(string $referenz): string
    {
        if (str_starts_with($referenz, 'RF')) {
            return trim(chunk_split($referenz, 4, ' '));
        }

        return trim(strrev(chunk_split(strrev($referenz), 5, ' ')));
    }
}
