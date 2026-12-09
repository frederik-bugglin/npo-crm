<?php

namespace App\Services\Kreditoren;

use App\Models\Eingangsrechnung;
use App\Models\Organisation;
use App\Support\Iban;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Credit transfer file for the e-banking: pain.001.001.09 after the Swiss Payment Standards 2022.
 * One transaction per invoice; domestic payments in blocks booked as one debit, SEPA payments abroad debited one by one.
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

        $kopf = $this->kind($init, 'GrpHdr');
        $this->kind($kopf, 'MsgId', $msgId);
        $this->kind($kopf, 'CreDtTm', now()->format('Y-m-d\TH:i:s'));
        $this->kind($kopf, 'NbOfTxs', (string) $rechnungen->count());
        $this->kind($kopf, 'CtrlSum', $this->summe($rechnungen));
        $this->kind($this->kind($kopf, 'InitgPty'), 'Nm', $this->text($org->name, 70));

        // One payment block per kind and currency: domestic CHF, domestic EUR, SEPA abroad. A SEPA payment is debited
        // one by one, because its amount in the account's currency is only known at the bank's rate.
        $bloecke = $rechnungen->groupBy(fn (Eingangsrechnung $r) => self::art($r).'-'.$r->zahlwaehrung());
        $nr = 0;
        foreach ($bloecke as $schluessel => $gruppe) {
            $sepa = str_starts_with($schluessel, 'sepa');
            $block = $this->kind($init, 'PmtInf');
            $this->kind($block, 'PmtInfId', $msgId.'-'.++$nr);
            $this->kind($block, 'PmtMtd', 'TRF');
            $this->kind($block, 'BtchBookg', $sepa ? 'false' : 'true');
            $this->kind($block, 'NbOfTxs', (string) $gruppe->count());
            $this->kind($block, 'CtrlSum', $this->summe($gruppe));
            if ($sepa) {
                $this->kind($this->kind($this->kind($block, 'PmtTpInf'), 'SvcLvl'), 'Cd', 'SEPA');
            }
            $this->kind($this->kind($block, 'ReqdExctnDt'), 'Dt', $ausfuehrung);
            $this->schuldner($block, $org);
            $iban = Iban::normalisiere($org->iban);
            $this->kind($this->kind($this->kind($block, 'DbtrAcct'), 'Id'), 'IBAN', $iban);
            // Swiss accounts name their bank by the institution id inside the IBAN.
            $mitglied = $this->kind($this->kind($this->kind($block, 'DbtrAgt'), 'FinInstnId'), 'ClrSysMmbId');
            $this->kind($this->kind($mitglied, 'ClrSysId'), 'Cd', 'CHBCC');
            $this->kind($mitglied, 'MmbId', ltrim(substr($iban, 4, 5), '0') ?: '0');
            if ($sepa) {
                // SEPA: each side pays its own bank.
                $this->kind($block, 'ChrgBr', 'SLEV');
            }
            foreach ($gruppe as $r) {
                $this->transaktion($block, $r, $msgId);
            }
        }

        return (string) $doc->saveXML();
    }

    /** domestic (Swiss or Liechtenstein account) or sepa (abroad); other payments are refused when the invoice is entered. */
    public static function art(Eingangsrechnung $r): string
    {
        return Iban::istInland($r->iban) ? 'inland' : 'sepa';
    }

    public static function endToEndId(string $msgId, Eingangsrechnung $r): string
    {
        return "{$msgId}-R{$r->id}";
    }

    private function transaktion(DOMElement $block, Eingangsrechnung $r, string $msgId): void
    {
        $tx = $this->kind($block, 'CdtTrfTxInf');
        $id = $this->kind($tx, 'PmtId');
        $this->kind($id, 'InstrId', "R{$r->id}");
        $this->kind($id, 'EndToEndId', self::endToEndId($msgId, $r));
        $betrag = $this->kind($this->kind($tx, 'Amt'), 'InstdAmt', $this->betrag($r->zahlbetragRappen()));
        $betrag->setAttribute('Ccy', $r->zahlwaehrung());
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

    /** The paying organisation with its address, which SEPA payments from outside the EEA must carry. */
    private function schuldner(DOMElement $block, Organisation $org): void
    {
        $dbtr = $this->kind($block, 'Dbtr');
        $this->kind($dbtr, 'Nm', $this->text($org->name, 70));
        if (! $org->ort || ! $org->land) {
            return;
        }
        $adr = $this->kind($dbtr, 'PstlAdr');
        foreach (['StrtNm' => [$org->strasse, 70], 'PstCd' => [$org->plz, 16], 'TwnNm' => [$org->ort, 35]] as $feld => [$wert, $max]) {
            if (trim((string) $wert) !== '') {
                $this->kind($adr, $feld, $this->text($wert, $max));
            }
        }
        $this->kind($adr, 'Ctry', strtoupper($org->land));
    }

    /** @param Collection<int, Eingangsrechnung> $rechnungen the plain sum of the amounts, whatever their currency */
    private function summe(Collection $rechnungen): string
    {
        return $this->betrag((int) $rechnungen->sum(fn (Eingangsrechnung $r) => $r->zahlbetragRappen()));
    }

    private function betrag(int $rappen): string
    {
        return number_format($rappen / 100, 2, '.', '');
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
