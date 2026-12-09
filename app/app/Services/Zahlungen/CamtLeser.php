<?php

namespace App\Services\Zahlungen;

use App\Support\Betrag;
use App\Support\Iban;
use RuntimeException;
use SimpleXMLElement;

/**
 * Reads ISO 20022 bank statements: camt.053 (statement) and camt.054 (notification), any version.
 * Namespaces are ignored on purpose, versions differ only there for the fields we need.
 * Batch entries (several transactions in one entry, as with QR references) become one row per transaction.
 */
class CamtLeser
{
    /**
     * @return array{format: string, konto_iban: ?string, buchungen: list<array<string, mixed>>}
     */
    public function lies(string $xml): array
    {
        $vorher = libxml_use_internal_errors(true);
        // LIBXML_NONET: never load external entities or DTDs from uploaded files.
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($vorher);
        if ($doc === false) {
            throw new RuntimeException('Die Datei ist kein gültiges XML.');
        }

        $berichte = $this->alle($doc, 'Stmt') ?: $this->alle($doc, 'Ntfctn') ?: $this->alle($doc, 'Rpt');
        if (! $berichte) {
            throw new RuntimeException('Die Datei ist kein camt-Kontoauszug (camt.053 oder camt.054).');
        }
        $format = $this->alle($doc, 'Stmt') ? 'camt.053' : ($this->alle($doc, 'Ntfctn') ? 'camt.054' : 'camt.052');

        $konto = null;
        $buchungen = [];
        foreach ($berichte as $bericht) {
            $konto ??= $this->text($bericht, 'Acct/Id/IBAN');
            foreach ($this->alle($bericht, 'Ntry') as $eintrag) {
                $details = $this->alle($eintrag, 'NtryDtls/TxDtls') ?: [null];
                foreach ($details as $i => $tx) {
                    $buchungen[] = $this->buchung($eintrag, $tx, $i, count($details));
                }
            }
        }

        return ['format' => $format, 'konto_iban' => $konto ? Iban::normalisiere($konto) : null, 'buchungen' => $buchungen];
    }

    private function buchung(SimpleXMLElement $eintrag, ?SimpleXMLElement $tx, int $index, int $anzahl): array
    {
        $richtung = ($this->text($tx, 'CdtDbtInd') ?? $this->text($eintrag, 'CdtDbtInd')) === 'DBIT' ? 'belastung' : 'gutschrift';
        // The single transaction amount; the entry amount only when the entry has one transaction.
        $betrag = $this->text($tx, 'Amt') ?? $this->text($tx, 'AmtDtls/TxAmt/Amt') ?? ($anzahl === 1 ? $this->text($eintrag, 'Amt') : null);
        $waehrung = $this->attribut($tx, 'Amt', 'Ccy') ?? $this->attribut($tx, 'AmtDtls/TxAmt/Amt', 'Ccy') ?? $this->attribut($eintrag, 'Amt', 'Ccy') ?? Betrag::waehrung();

        // The other party: the debtor of a credit, the creditor of a debit.
        $seite = $richtung === 'gutschrift' ? 'Dbtr' : 'Cdtr';
        $partei = $this->knoten($tx, "RltdPties/{$seite}/Pty") ?? $this->knoten($tx, "RltdPties/{$seite}");
        $name = $this->text($partei, 'Nm');
        $iban = $this->text($tx, "RltdPties/{$seite}Acct/Id/IBAN");

        $subfamilie = $this->text($tx, 'BkTxCd/Domn/Fmly/SubFmlyCd') ?? $this->text($eintrag, 'BkTxCd/Domn/Fmly/SubFmlyCd');
        $rueckbuchung = $this->text($eintrag, 'RvslInd') === 'true'
            || $this->knoten($tx, 'RtrInf') !== null
            || in_array($subfamilie, ['RRTN', 'RPCR', 'ARET', 'AREV', 'PRCT', 'REFD'], true);

        $valuta = $this->text($eintrag, 'ValDt/Dt') ?? substr((string) $this->text($eintrag, 'ValDt/DtTm'), 0, 10);
        $buchungsdatum = $this->text($eintrag, 'BookgDt/Dt') ?? substr((string) $this->text($eintrag, 'BookgDt/DtTm'), 0, 10);
        $referenz = $this->text($tx, 'RmtInf/Strd/CdtrRefInf/Ref');
        $mitteilung = trim(implode(' ', array_filter([
            ...array_map('strval', $this->alle($tx, 'RmtInf/Ustrd')),
            ...array_map('strval', $this->alle($tx, 'RmtInf/Strd/AddtlRmtInf')),
        ])));

        $bankreferenz = $this->text($tx, 'Refs/AcctSvcrRef');
        if (! $bankreferenz) {
            $eintragsRef = $this->text($eintrag, 'AcctSvcrRef') ?? $this->text($eintrag, 'NtryRef');
            $bankreferenz = $eintragsRef
                ? $eintragsRef.($anzahl > 1 ? '#'.($index + 1) : '')
                // Without any bank reference, a fingerprint keeps re-imports of the same file idempotent.
                : 'fp:'.sha1(implode('|', [$valuta, $richtung, $betrag, $iban, $referenz, $mitteilung, $this->text($tx, 'Refs/EndToEndId'), $index]));
        }

        // A payment in another currency: the amount the bank sent, next to the debit in the account's currency.
        $instdBetrag = $this->text($tx, 'AmtDtls/InstdAmt/Amt');
        $instdWaehrung = $this->attribut($tx, 'AmtDtls/InstdAmt/Amt', 'Ccy');
        $endToEnd = $this->text($tx, 'Refs/EndToEndId');

        if ($betrag === null || ! $valuta) {
            throw new RuntimeException("Eine Buchung ohne Betrag oder Valuta lässt sich nicht lesen (Referenz {$bankreferenz}).");
        }

        return [
            'bankreferenz' => mb_substr($bankreferenz, 0, 120),
            'richtung' => $richtung,
            'ist_rueckbuchung' => $rueckbuchung,
            'betrag_rappen' => (int) round(((float) $betrag) * 100),
            'waehrung' => strtoupper((string) $waehrung),
            'valuta' => $valuta,
            'buchungsdatum' => $buchungsdatum ?: null,
            'gegenpartei_name' => $name ? mb_substr($name, 0, 255) : null,
            'gegenpartei_adresse' => $this->adresse($partei),
            'gegenpartei_land' => $this->land($partei),
            'gegenpartei_iban' => $iban ? Iban::normalisiere($iban) : null,
            'referenz' => $referenz ? mb_substr(preg_replace('/\s+/', '', $referenz), 0, 35) : null,
            'mitteilung' => $mitteilung !== '' ? $mitteilung : null,
            'end_to_end_id' => $endToEnd && $endToEnd !== 'NOTPROVIDED' ? mb_substr($endToEnd, 0, 35) : null,
            'instd_betrag_rappen' => $instdBetrag !== null && $instdWaehrung ? (int) round(((float) $instdBetrag) * 100) : null,
            'instd_waehrung' => $instdBetrag !== null && $instdWaehrung ? strtoupper($instdWaehrung) : null,
        ];
    }

    private function adresse(?SimpleXMLElement $partei): ?string
    {
        if (! $partei) {
            return null;
        }
        $strasse = trim(($this->text($partei, 'PstlAdr/StrtNm') ?? '').' '.($this->text($partei, 'PstlAdr/BldgNb') ?? ''));
        $ort = trim(($this->text($partei, 'PstlAdr/PstCd') ?? '').' '.($this->text($partei, 'PstlAdr/TwnNm') ?? ''));
        $zeilen = array_filter([$strasse, $ort, ...array_map('strval', $this->alle($partei, 'PstlAdr/AdrLine'))]);

        return $zeilen ? mb_substr(implode(', ', $zeilen), 0, 255) : null;
    }

    private function land(?SimpleXMLElement $partei): ?string
    {
        $land = strtoupper((string) $this->text($partei, 'PstlAdr/Ctry'));

        return preg_match('/^[A-Z]{2}$/', $land) ? $land : null;
    }

    /** @return list<SimpleXMLElement> */
    private function alle(?SimpleXMLElement $basis, string $pfad): array
    {
        if (! $basis) {
            return [];
        }
        $teile = array_map(fn ($t) => "*[local-name()='{$t}']", explode('/', $pfad));
        $treffer = $basis->xpath('.//'.array_shift($teile).($teile ? '/'.implode('/', $teile) : ''));

        return $treffer ?: [];
    }

    private function knoten(?SimpleXMLElement $basis, string $pfad): ?SimpleXMLElement
    {
        if (! $basis) {
            return null;
        }
        $teile = array_map(fn ($t) => "*[local-name()='{$t}']", explode('/', $pfad));
        $treffer = $basis->xpath('./'.implode('/', $teile));

        return $treffer[0] ?? null;
    }

    private function text(?SimpleXMLElement $basis, string $pfad): ?string
    {
        $k = $this->knoten($basis, $pfad);
        $wert = $k !== null ? trim((string) $k) : '';

        return $wert !== '' ? $wert : null;
    }

    private function attribut(?SimpleXMLElement $basis, string $pfad, string $name): ?string
    {
        $k = $this->knoten($basis, $pfad);

        return $k !== null && isset($k[$name]) ? (string) $k[$name] : null;
    }
}
