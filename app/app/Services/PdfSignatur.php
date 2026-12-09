<?php

namespace App\Services;

use App\Models\Organisation;
use Carbon\CarbonImmutable;
use ddn\sapp\PDFDoc;
use RuntimeException;

/**
 * Digital signature of PDFs with the organisation's own certificate. Anyone can check in a PDF
 * reader that the document is unchanged and who signed it. A self-signed certificate shows as
 * "issuer unknown" until the reader trusts it; a bought document certificate can be uploaded instead.
 */
class PdfSignatur
{
    /** Letter kinds that are signed as single documents (mail attachment, download). */
    public const ARTEN = ['spendenbescheinigung'];

    public const GUELTIG_JAHRE = 10;

    public function erzeuge(Organisation $o): void
    {
        // openssl may warn that it cannot save its random seed in the home directory; the key is fine.
        $schluessel = @openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $name = array_filter([
            'commonName' => mb_substr($o->name, 0, 64),
            'organizationName' => mb_substr($o->name, 0, 64),
            'localityName' => $o->ort ? mb_substr($o->ort, 0, 64) : null,
            'countryName' => $o->land ?: 'CH',
        ]);
        $optionen = ['digest_alg' => 'sha256'];
        $antrag = $schluessel ? @openssl_csr_new($name, $schluessel, $optionen) : false;
        $tage = (int) now()->diffInDays(now()->addYears(self::GUELTIG_JAHRE));
        $zertifikat = $antrag ? @openssl_csr_sign($antrag, null, $schluessel, $tage, $optionen, random_int(1, PHP_INT_MAX)) : false;
        if (! $zertifikat || ! openssl_x509_export($zertifikat, $cert) || ! openssl_pkey_export($schluessel, $pkey)) {
            throw new RuntimeException('Das Zertifikat konnte nicht erzeugt werden. Fehlt auf dem Server die PHP-Erweiterung OpenSSL?');
        }

        $o->update(['signatur' => ['cert' => $cert, 'pkey' => $pkey, 'extracerts' => null, 'selbst' => true]]);
    }

    /** Reads a PKCS#12 file (.p12/.pfx). Returns an error message for the person, or null when stored. */
    public function importiere(Organisation $o, string $inhalt, string $passwort): ?string
    {
        if (! openssl_pkcs12_read($inhalt, $teile, $passwort)) {
            return 'Die Datei liess sich nicht öffnen. Stimmt das Passwort? Ältere Dateien (RC2-Verschlüsselung) musst du zuerst neu exportieren.';
        }
        $daten = openssl_x509_parse($teile['cert']);
        if (! $daten || ($daten['validTo_time_t'] ?? 0) < time()) {
            return 'Das Zertifikat ist abgelaufen.';
        }
        $pkey = '';
        if (! openssl_pkey_export($teile['pkey'], $pkey)) {
            return 'Der private Schlüssel in der Datei ist nicht lesbar.';
        }
        $kette = implode('', $teile['extracerts'] ?? []);

        $o->update(['signatur' => ['cert' => $teile['cert'], 'pkey' => $pkey, 'extracerts' => $kette ?: null, 'selbst' => false]]);

        return null;
    }

    /** What the settings show; null without a certificate. */
    public function info(Organisation $o): ?array
    {
        $s = $o->signatur;
        $daten = $s ? openssl_x509_parse($s['cert']) : false;
        if (! $daten) {
            return null;
        }
        $bis = CarbonImmutable::createFromTimestamp($daten['validTo_time_t']);

        return [
            'name' => $daten['subject']['CN'] ?? $daten['subject']['O'] ?? '',
            'aussteller' => $daten['issuer']['CN'] ?? $daten['issuer']['O'] ?? '',
            'selbst' => (bool) ($s['selbst'] ?? false),
            'gueltig_bis' => $bis->format('d.m.Y'),
            'abgelaufen' => $bis->isPast(),
            'fingerabdruck' => implode(':', str_split(strtoupper((string) openssl_x509_fingerprint($s['cert'], 'sha256')), 2)),
        ];
    }

    public function kannSignieren(Organisation $o): bool
    {
        $info = $this->info($o);

        return $info !== null && ! $info['abgelaufen'];
    }

    /** Returns the PDF signed, or unchanged when the organisation has no valid certificate. */
    public function signiere(string $pdf, Organisation $o, string $grund): string
    {
        if (! $this->kannSignieren($o)) {
            return $pdf;
        }
        $s = $o->signatur;
        $dokument = PDFDoc::from_string($pdf);
        if ($dokument === false || ! $dokument->set_signature_certificate(['cert' => $s['cert'], 'pkey' => $s['pkey'], 'extracerts' => $s['extracerts'] ?? null])) {
            throw new RuntimeException('Das PDF konnte nicht signiert werden.');
        }
        $dokument->set_metadata_props($o->name, $grund, $o->ort ?: '', $o->email ?: '');
        $signiert = $dokument->to_pdf_file_s();
        if (! is_string($signiert) || $signiert === '') {
            throw new RuntimeException('Das PDF konnte nicht signiert werden.');
        }

        return $signiert;
    }
}
