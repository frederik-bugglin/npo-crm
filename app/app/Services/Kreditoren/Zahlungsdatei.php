<?php

namespace App\Services\Kreditoren;

use App\Models\Eingangsrechnung;
use App\Models\Organisation;
use App\Support\Betrag;
use App\Support\Iban;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Credit transfer file for the e-banking: pain.001.001.09 after the Swiss Payment Standards 2022.
 * One payment block, booked as one debit, one transaction per invoice.
 */
class Zahlungsdatei
{
    private const NS = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09';

    /** @param Collection<int, Eingangsrechnung> $rechnungen */
    public function erstelle(Organisation $org, Collection $rechnungen, string $ausfuehrung, string $msgId): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElementNS(self::NS, 'Document'));
        $init = $this->kind($root, 'CstmrCdtTrfInitn');
        $summe = number_format($rechnungen->sum('betrag_rappen') / 100, 2, '.', '');

        $kopf = $this->kind($init, 'GrpHdr');
        $this->kind($kopf, 'MsgId', $msgId);
        $this->kind($kopf, 'CreDtTm', now()->format('Y-m-d\TH:i:s'));
        $this->kind($kopf, 'NbOfTxs', (string) $rechnungen->count());
        $this->kind($kopf, 'CtrlSum', $summe);
        $this->kind($this->kind($kopf, 'InitgPty'), 'Nm', $this->text($org->name, 70));

        $block = $this->kind($init, 'PmtInf');
        $this->kind($block, 'PmtInfId', $msgId.'-1');
        $this->kind($block, 'PmtMtd', 'TRF');
        $this->kind($block, 'BtchBookg', 'true');
        $this->kind($block, 'NbOfTxs', (string) $rechnungen->count());
        $this->kind($block, 'CtrlSum', $summe);
        $this->kind($this->kind($block, 'ReqdExctnDt'), 'Dt', $ausfuehrung);
        $this->kind($this->kind($block, 'Dbtr'), 'Nm', $this->text($org->name, 70));
        $iban = Iban::normalisiere($org->iban);
        $this->kind($this->kind($this->kind($block, 'DbtrAcct'), 'Id'), 'IBAN', $iban);
        // Swiss accounts name their bank by the institution id inside the IBAN.
        $mitglied = $this->kind($this->kind($this->kind($block, 'DbtrAgt'), 'FinInstnId'), 'ClrSysMmbId');
        $this->kind($this->kind($mitglied, 'ClrSysId'), 'Cd', 'CHBCC');
        $this->kind($mitglied, 'MmbId', ltrim(substr($iban, 4, 5), '0') ?: '0');

        foreach ($rechnungen as $r) {
            $tx = $this->kind($block, 'CdtTrfTxInf');
            $id = $this->kind($tx, 'PmtId');
            $this->kind($id, 'InstrId', "R{$r->id}");
            $this->kind($id, 'EndToEndId', "{$msgId}-R{$r->id}");
            $betrag = $this->kind($this->kind($tx, 'Amt'), 'InstdAmt', number_format($r->betrag_rappen / 100, 2, '.', ''));
            $betrag->setAttribute('Ccy', Betrag::waehrung());
            $cdtr = $this->kind($tx, 'Cdtr');
            $this->kind($cdtr, 'Nm', $this->text($r->lieferant, 70));
            // Structured address (SPS 2022); town and country are what a bank needs at least.
            if ($r->ort && $r->land) {
                $adr = $this->kind($cdtr, 'PstlAdr');
                foreach (['StrtNm' => [$r->strasse, 70], 'BldgNb' => [$r->hausnummer, 16], 'PstCd' => [$r->plz, 16], 'TwnNm' => [$r->ort, 35]] as $feld => [$wert, $max]) {
                    if (trim((string) $wert) !== '') {
                        $this->kind($adr, $feld, $this->text($wert, $max));
                    }
                }
                $this->kind($adr, 'Ctry', $r->land);
            }
            $this->kind($this->kind($this->kind($tx, 'CdtrAcct'), 'Id'), 'IBAN', $r->iban);
            $rmt = $this->kind($tx, 'RmtInf');
            if ($r->referenz) {
                $ref = $this->kind($this->kind($rmt, 'Strd'), 'CdtrRefInf');
                $art = $this->kind($this->kind($ref, 'Tp'), 'CdOrPrtry');
                str_starts_with($r->referenz, 'RF') ? $this->kind($art, 'Cd', 'SCOR') : $this->kind($art, 'Prtry', 'QRR');
                $this->kind($ref, 'Ref', $r->referenz);
            } else {
                $this->kind($rmt, 'Ustrd', $this->text($r->mitteilung ?: $r->text, 140));
            }
        }

        return (string) $doc->saveXML();
    }

    public static function neueMsgId(): string
    {
        return 'NPO'.now()->format('ymdHis').strtoupper(Str::random(4));
    }

    private function kind(DOMElement|\DOMNode $eltern, string $name, ?string $wert = null): DOMElement
    {
        $doc = $eltern instanceof DOMDocument ? $eltern : $eltern->ownerDocument;
        $el = $doc->createElementNS(self::NS, $name);
        if ($wert !== null) {
            $el->appendChild($doc->createTextNode($wert));
        }
        $eltern->appendChild($el);

        return $el;
    }

    /** Swiss payments accept a restricted Latin character set; anything else becomes a dot. */
    private function text(string $wert, int $laenge): string
    {
        $erlaubt = preg_replace('/[^\x20-\x7E\x{A0}-\x{17F}\x{218}-\x{21B}\x{20AC}]/u', '.', trim($wert)) ?? '';

        return mb_substr($erlaubt, 0, $laenge);
    }
}
