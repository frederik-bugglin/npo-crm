<?php

namespace Tests\Support;

/** Builds small camt.053 / camt.054 files for tests, shaped like PostFinance statements. */
final class Camt
{
    /**
     * @param  list<array{ref?: string, betrag: string, richtung?: string, name?: string, iban?: string, referenz?: string, mitteilung?: string, valuta?: string, rueck?: bool, adresse?: array, e2e?: string, instd?: array{0: string, 1: string}}>  $buchungen
     */
    public static function auszug(array $buchungen, string $art = '053'): string
    {
        $container = $art === '054' ? 'Ntfctn' : 'Stmt';
        $nachricht = $art === '054' ? 'BkToCstmrDbtCdtNtfctn' : 'BkToCstmrStmt';
        $eintraege = '';
        foreach ($buchungen as $i => $b) {
            $richtung = ($b['richtung'] ?? 'gutschrift') === 'gutschrift' ? 'CRDT' : 'DBIT';
            $seite = $richtung === 'CRDT' ? 'Dbtr' : 'Cdtr';
            $adresse = isset($b['adresse']) ? '<PstlAdr><StrtNm>'.$b['adresse'][0].'</StrtNm><PstCd>'.$b['adresse'][1].'</PstCd><TwnNm>'.$b['adresse'][2].'</TwnNm><Ctry>'.($b['adresse'][3] ?? 'CH').'</Ctry></PstlAdr>' : '';
            $partei = isset($b['name']) ? "<{$seite}><Pty><Nm>{$b['name']}</Nm>{$adresse}</Pty></{$seite}>" : '';
            $konto = isset($b['iban']) ? "<{$seite}Acct><Id><IBAN>{$b['iban']}</IBAN></Id></{$seite}Acct>" : '';
            $strd = isset($b['referenz']) ? '<Strd><CdtrRefInf><Tp><CdOrPrtry><Prtry>QRR</Prtry></CdOrPrtry></Tp><Ref>'.$b['referenz'].'</Ref></CdtrRefInf></Strd>' : '';
            $ustrd = isset($b['mitteilung']) ? '<Ustrd>'.$b['mitteilung'].'</Ustrd>' : '';
            $rueck = ! empty($b['rueck']) ? '<RtrInf><Rsn><Cd>AC04</Cd></Rsn></RtrInf>' : '';
            $valuta = $b['valuta'] ?? '2026-03-15';
            $ref = $b['ref'] ?? 'BANKREF'.($i + 1);
            $ccy = $b['waehrung'] ?? 'CHF';
            $e2e = $b['e2e'] ?? 'NOTPROVIDED';
            // A payment sent in another currency: the bank reports the amount it sent next to the debit.
            $instd = isset($b['instd']) ? '<AmtDtls><InstdAmt><Amt Ccy="'.$b['instd'][1].'">'.$b['instd'][0].'</Amt></InstdAmt></AmtDtls>' : '';
            $eintraege .= <<<XML
                <Ntry>
                    <Amt Ccy="{$ccy}">{$b['betrag']}</Amt><CdtDbtInd>{$richtung}</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts>
                    <BookgDt><Dt>{$valuta}</Dt></BookgDt><ValDt><Dt>{$valuta}</Dt></ValDt>
                    <BkTxCd><Domn><Cd>PMNT</Cd><Fmly><Cd>RCDT</Cd><SubFmlyCd>AUTT</SubFmlyCd></Fmly></Domn></BkTxCd>
                    <NtryDtls><TxDtls>
                        <Refs><AcctSvcrRef>{$ref}</AcctSvcrRef><EndToEndId>{$e2e}</EndToEndId></Refs>
                        <Amt Ccy="{$ccy}">{$b['betrag']}</Amt><CdtDbtInd>{$richtung}</CdtDbtInd>{$instd}
                        <RltdPties>{$partei}{$konto}</RltdPties>
                        <RmtInf>{$ustrd}{$strd}</RmtInf>{$rueck}
                    </TxDtls></NtryDtls>
                </Ntry>
            XML;
        }

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.{$art}.001.08">
              <{$nachricht}>
                <GrpHdr><MsgId>TEST</MsgId><CreDtTm>2026-03-16T08:00:00</CreDtTm></GrpHdr>
                <{$container}><Id>1</Id><Acct><Id><IBAN>CH9300762011623852957</IBAN></Id></Acct>{$eintraege}</{$container}>
              </{$nachricht}>
            </Document>
            XML;
    }
}
