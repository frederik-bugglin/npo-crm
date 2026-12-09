@php
    $chf = fn (?int $r) => $r === null ? '' : number_format($r / 100, 2, '.', "'");
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 18mm 20mm; }
    body { font-family: {!! $organisation->design()->schrift('text') !!}; font-size: 9.5pt; color: #000; line-height: 1.35; }
    h1, h2 { font-family: {!! $organisation->design()->schrift('titel') !!}; }
    h1 { font-size: 15pt; margin: 0 0 1mm; }
    .unter { margin: 0 0 6mm; }
    h2 { font-size: 11pt; margin: 7mm 0 2mm; page-break-after: avoid; }
    h3 { font-size: 9.5pt; margin: 4mm 0 1mm; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-weight: bold; border-bottom: 0.6pt solid #000; padding: 1mm 2mm 1mm 0; }
    td { border-bottom: 0.3pt solid #000; padding: 1mm 2mm 1mm 0; vertical-align: top; }
    .betrag { text-align: right; width: 28mm; white-space: nowrap; }
    tr.e1 td { font-weight: bold; }
    tr.e2 td { font-weight: bold; border-bottom: 0.9pt solid #000; }
    .text { white-space: pre-line; }
    .hinweis { font-size: 8pt; margin-top: 8mm; }
</style>
</head>
<body>
    <h1>{{ $titel }}</h1>
    <p class="unter">{{ $organisation->name }} · {{ $jahr->beginn->format('d.m.Y') }} bis {{ $jahr->ende->format('d.m.Y') }}
        · {{ $jahr->istAbgeschlossen() ? 'abgeschlossen am '.$jahr->abgeschlossen_am->format('d.m.Y') : 'nicht abgeschlossen, Stand '.now()->format('d.m.Y') }}
        · Darstellung nach Swiss GAAP FER 21</p>

    @foreach ([['Bilanz per '.$jahr->ende->format('d.m.Y'), [['Aktiven', $fer['bilanz']['aktiven']], ['Passiven', $fer['bilanz']['passiven']]]], ['Betriebsrechnung', [[null, $fer['betrieb']]]], ['Geldflussrechnung', [[null, $fer['geldfluss']]]]] as [$abschnitt, $teile])
        <h2>{{ $abschnitt }}</h2>
        @foreach ($teile as [$teil, $zeilen])
            @if ($teil)<h3>{{ $teil }}</h3>@endif
            <table>
                <thead><tr><th></th><th class="betrag">{{ $jahr->bezeichnung() }}</th>@if ($vorjahr)<th class="betrag">{{ $vorjahr }}</th>@endif</tr></thead>
                <tbody>
                    @foreach ($zeilen as $z)
                        <tr class="e{{ $z['ebene'] }}"><td>{{ $z['titel'] }}</td><td class="betrag">{{ $chf($z['betrag']) }}</td>@if ($vorjahr)<td class="betrag">{{ $chf($z['vorjahr']) }}</td>@endif</tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endforeach

    <h2>Rechnung über die Veränderung des Kapitals</h2>
    <table>
        <thead><tr><th></th><th class="betrag">Anfang</th><th class="betrag">Zuweisung</th><th class="betrag">Verwendung</th><th class="betrag">Ende</th></tr></thead>
        <tbody>
            @foreach ($fer['kapital']['fonds'] as $f)
                <tr><td>{{ $f['name'] }}</td><td class="betrag">{{ $chf($f['anfang']) }}</td><td class="betrag">{{ $chf($f['zugang']) }}</td><td class="betrag">{{ $chf($f['verwendung']) }}</td><td class="betrag">{{ $chf($f['ende']) }}</td></tr>
            @endforeach
            @php $o = $fer['kapital']['organisation']; @endphp
            <tr class="e1"><td>Organisationskapital</td><td class="betrag">{{ $chf($o['anfang']) }}</td><td class="betrag">{{ $chf($o['ergebnis']) }}</td><td class="betrag"></td><td class="betrag">{{ $chf($o['ende']) }}</td></tr>
        </tbody>
    </table>

    @foreach ([['Anhang', $jahr->anhang], ['Leistungsbericht', $jahr->leistungsbericht]] as [$t, $text])
        @if (trim((string) $text) !== '')
            <h2>{{ $t }}</h2>
            <p class="text">{{ $text }}</p>
        @endif
    @endforeach

    <p class="hinweis">Aufwand nach Funktion gemäss Zuordnung der Konten und Kostenstellen. Fondskapital aus den zweckgebundenen Fonds der Buchhaltung.</p>
</body>
</html>
