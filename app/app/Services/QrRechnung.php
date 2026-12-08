<?php

namespace App\Services;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Support\Iban;
use App\Support\Referenz;
use RuntimeException;
use Sprain\SwissQrBill\DataGroup\Element\AdditionalInformation;
use Sprain\SwissQrBill\DataGroup\Element\CreditorInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentAmountInformation;
use Sprain\SwissQrBill\DataGroup\Element\PaymentReference;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;
use Sprain\SwissQrBill\QrBill;

/** Builds the Swiss QR bill (payment part) for a contact, following the SIX implementation guidelines. */
class QrRechnung
{
    /**
     * @param  int|null  $rappen  null leaves the amount open (donations)
     */
    public function erstelle(Organisation $organisation, ?Kontakt $kontakt, ?int $rappen, int $zweck, int $belegId = 0, ?string $mitteilung = null): QrBill
    {
        if (! $organisation->kannZahlteilErstellen()) {
            throw new RuntimeException('Für Einzahlungsscheine fehlen Konto oder Adresse der Organisation.');
        }

        // A QR-IBAN only accepts QR references; a normal IBAN gets a creditor reference.
        $qrIban = $organisation->qr_iban && Iban::istQrIban($organisation->qr_iban);
        $iban = $qrIban ? $organisation->qr_iban : $organisation->iban;
        $kontaktId = $kontakt?->id ?? 0;

        $rechnung = QrBill::create();
        $rechnung->setCreditorInformation(CreditorInformation::create($iban));
        $rechnung->setCreditor($this->adresse($organisation->name, $organisation->strasse, $organisation->plz, $organisation->ort, $organisation->land));
        $rechnung->setPaymentAmountInformation(PaymentAmountInformation::create($organisation->waehrung ?: 'CHF', $rappen !== null ? $rappen / 100 : null));
        $rechnung->setPaymentReference($qrIban
            ? PaymentReference::create(PaymentReference::TYPE_QR, Referenz::qr($zweck, $kontaktId, $belegId))
            : PaymentReference::create(PaymentReference::TYPE_SCOR, Referenz::scor($zweck, $kontaktId, $belegId)));
        if ($mitteilung) {
            $rechnung->setAdditionalInformation(AdditionalInformation::create(mb_substr($mitteilung, 0, 140)));
        }
        if ($kontakt && $kontakt->hatPostadresse() && filled($kontakt->plz)) {
            $rechnung->setUltimateDebtor($this->adresse($kontakt->anzeigename(), $kontakt->strasse, $kontakt->plz, $kontakt->ort, $kontakt->land));
        }

        if (! $rechnung->isValid()) {
            $fehler = [];
            foreach ($rechnung->getViolations() as $v) {
                $fehler[] = $v->getPropertyPath().': '.$v->getMessage();
            }
            throw new RuntimeException('Einzahlungsschein ungültig: '.implode('; ', $fehler));
        }

        return $rechnung;
    }

    private function adresse(string $name, ?string $strasse, ?string $plz, ?string $ort, ?string $land): StructuredAddress
    {
        $name = mb_substr($name, 0, 70);

        return filled($strasse)
            ? StructuredAddress::createWithStreet($name, mb_substr((string) $strasse, 0, 70), null, (string) $plz, (string) $ort, $land ?: 'CH')
            : StructuredAddress::createWithoutStreet($name, (string) $plz, (string) $ort, $land ?: 'CH');
    }
}
