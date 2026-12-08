@php
    // Payment part per SIX style guide: 210 x 105 mm, receipt 62 mm, QR code 46 mm, Helvetica/Arial,
    // headings 6 pt (receipt) / 8 pt (payment part), values 8 pt / 10 pt.
    $t = fn (string $k) => \Sprain\SwissQrBill\PaymentPart\Translation\Translation::get($k, $sprache);
    $info = $rechnung->getCreditorInformation();
    $betrag = $rechnung->getPaymentAmountInformation();
    $ref = $rechnung->getPaymentReference();
    $zusatz = $rechnung->getAdditionalInformation()?->getFormattedString();
    $schuldner = $rechnung->getUltimateDebtor();
    $zeilen = fn (?string $s) => $s ? nl2br(e(trim($s))) : '';
@endphp
<div style="position: absolute; top: 0; left: 0; width: 210mm; height: 105mm; font-family: Helvetica, Arial, sans-serif; color: #000;">
    <div style="position: absolute; top: -3.5mm; left: 0; width: 210mm; text-align: center; font-size: 6.5pt;">{{ $t('separate') }}</div>
    <div style="position: absolute; top: 0; left: 0; width: 210mm; border-top: 0.2mm dashed #000;"></div>
    <div style="position: absolute; top: 0; left: 62mm; height: 105mm; border-left: 0.2mm dashed #000;"></div>

    {{-- Receipt --}}
    <div style="position: absolute; top: 5mm; left: 5mm; width: 52mm;">
        <div style="font-size: 11pt; font-weight: bold; margin-bottom: 3mm;">{{ $t('receipt') }}</div>
        <div style="font-size: 6pt; font-weight: bold;">{{ $t('creditor') }}</div>
        <div style="font-size: 8pt; line-height: 9pt; margin-bottom: 2.5mm;">{{ $info->getFormattedIban() }}<br>{!! $zeilen($rechnung->getCreditor()->getFullAddress(true)) !!}</div>
        @if ($ref->getType() !== 'NON')
            <div style="font-size: 6pt; font-weight: bold;">{{ $t('reference') }}</div>
            <div style="font-size: 8pt; line-height: 9pt; margin-bottom: 2.5mm;">{{ $ref->getFormattedReference() }}</div>
        @endif
        <div style="font-size: 6pt; font-weight: bold;">{{ $schuldner ? $t('payableBy') : $t('payableByName') }}</div>
        @if ($schuldner)
            <div style="font-size: 8pt; line-height: 9pt;">{!! $zeilen($schuldner->getFullAddress(true)) !!}</div>
        @else
            @include('pdf.zahlteil-feld', ['breite' => 52, 'hoehe' => 20])
        @endif
    </div>
    <div style="position: absolute; top: 68mm; left: 5mm; width: 52mm;">
        <table style="border-collapse: collapse;"><tr>
            <td style="padding: 0; width: 13mm; vertical-align: top;"><div style="font-size: 6pt; font-weight: bold;">{{ $t('currency') }}</div><div style="font-size: 8pt;">{{ $betrag->getCurrency() }}</div></td>
            <td style="padding: 0; vertical-align: top;"><div style="font-size: 6pt; font-weight: bold;">{{ $t('amount') }}</div><div style="font-size: 8pt;">@if ($betrag->getAmount() !== null){{ $betrag->getFormattedAmount() }}@endif</div></td>
        </tr></table>
        @if ($betrag->getAmount() === null)
            <div style="position: absolute; top: 2.5mm; left: 22mm;">@include('pdf.zahlteil-feld', ['breite' => 30, 'hoehe' => 10])</div>
        @endif
    </div>
    <div style="position: absolute; top: 86mm; left: 5mm; width: 52mm; text-align: right; font-size: 6pt; font-weight: bold;">{{ $t('acceptancePoint') }}</div>

    {{-- Payment part --}}
    <div style="position: absolute; top: 5mm; left: 67mm; font-size: 11pt; font-weight: bold;">{{ $t('paymentPart') }}</div>
    <img src="{{ $rechnung->getQrCode('svg')->getDataUri('svg') }}" style="position: absolute; top: 17mm; left: 67mm; width: 46mm; height: 46mm;" alt="">
    <div style="position: absolute; top: 68mm; left: 67mm; width: 46mm;">
        <table style="border-collapse: collapse;"><tr>
            <td style="padding: 0; width: 15mm; vertical-align: top;"><div style="font-size: 8pt; font-weight: bold;">{{ $t('currency') }}</div><div style="font-size: 10pt;">{{ $betrag->getCurrency() }}</div></td>
            <td style="padding: 0; vertical-align: top;"><div style="font-size: 8pt; font-weight: bold;">{{ $t('amount') }}</div><div style="font-size: 10pt;">@if ($betrag->getAmount() !== null){{ $betrag->getFormattedAmount() }}@endif</div></td>
        </tr></table>
        @if ($betrag->getAmount() === null)
            <div style="position: absolute; top: 4mm; left: 15mm;">@include('pdf.zahlteil-feld', ['breite' => 40, 'hoehe' => 15])</div>
        @endif
    </div>
    <div style="position: absolute; top: 5mm; left: 118mm; width: 87mm;">
        <div style="font-size: 8pt; font-weight: bold;">{{ $t('creditor') }}</div>
        <div style="font-size: 10pt; line-height: 11pt; margin-bottom: 3mm;">{{ $info->getFormattedIban() }}<br>{!! $zeilen($rechnung->getCreditor()->getFullAddress()) !!}</div>
        @if ($ref->getType() !== 'NON')
            <div style="font-size: 8pt; font-weight: bold;">{{ $t('reference') }}</div>
            <div style="font-size: 10pt; line-height: 11pt; margin-bottom: 3mm;">{{ $ref->getFormattedReference() }}</div>
        @endif
        @if ($zusatz)
            <div style="font-size: 8pt; font-weight: bold;">{{ $t('additionalInformation') }}</div>
            <div style="font-size: 10pt; line-height: 11pt; margin-bottom: 3mm;">{!! $zeilen($zusatz) !!}</div>
        @endif
        <div style="font-size: 8pt; font-weight: bold;">{{ $schuldner ? $t('payableBy') : $t('payableByName') }}</div>
        @if ($schuldner)
            <div style="font-size: 10pt; line-height: 11pt;">{!! $zeilen($schuldner->getFullAddress()) !!}</div>
        @else
            @include('pdf.zahlteil-feld', ['breite' => 65, 'hoehe' => 25])
        @endif
    </div>
</div>
