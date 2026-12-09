@php
    $chf = fn (?int $r) => $r === null ? '' : number_format($r / 100, 2, '.', "'");
    $gruppen = collect($bericht['gruppen'])->keyBy('art');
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
    h2 { font-size: 11pt; margin: 7mm 0 2mm; }
    h3 { font-size: 9.5pt; margin: 4mm 0 1mm; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-weight: bold; border-bottom: 0.6pt solid #000; padding: 1mm 2mm 1mm 0; }
    td { border-bottom: 0.3pt solid #000; padding: 1mm 2mm 1mm 0; vertical-align: top; }
    .nr { width: 14mm; }
    .betrag { text-align: right; width: 28mm; white-space: nowrap; }
    tr.summe td { font-weight: bold; border-bottom: 0.6pt solid #000; }
    .leer { margin: 1mm 0; }
</style>
</head>
<body>
    <h1>{{ $titel }}</h1>
    <p class="unter">{{ $organisation->name }} · {{ $jahr->beginn->format('d.m.Y') }} bis {{ $jahr->ende->format('d.m.Y') }}
        · {{ $jahr->istAbgeschlossen() ? 'abgeschlossen am '.$jahr->abgeschlossen_am->format('d.m.Y') : 'nicht abgeschlossen, Stand '.now()->format('d.m.Y') }}</p>

    @foreach ([['Bilanz per '.$jahr->ende->format('d.m.Y'), ['aktiv', 'passiv']], ['Erfolgsrechnung', ['ertrag', 'aufwand']]] as [$abschnitt, $arten])
        <h2>{{ $abschnitt }}</h2>
        @foreach ($arten as $art)
            @php $g = $gruppen[$art]; @endphp
            <h3>{{ $g['titel'] }}</h3>
            <table>
                <thead><tr><th class="nr">Konto</th><th>Bezeichnung</th><th class="betrag">{{ $jahr->bezeichnung() }}</th>@if ($vorjahr)<th class="betrag">{{ $vorjahr }}</th>@endif</tr></thead>
                <tbody>
                    @forelse ($g['konten'] as $k)
                        <tr><td class="nr">{{ $k['nummer'] }}</td><td>{{ $k['name'] }}</td><td class="betrag">{{ $chf($k['betrag']) }}</td>@if ($vorjahr)<td class="betrag">{{ $chf($k['vorjahr']) }}</td>@endif</tr>
                    @empty
                        <tr><td colspan="{{ $vorjahr ? 4 : 3 }}">Keine Beträge.</td></tr>
                    @endforelse
                    <tr class="summe"><td></td><td>Total {{ $g['titel'] }}</td><td class="betrag">{{ $chf($g['summe']) }}</td>@if ($vorjahr)<td class="betrag">{{ $chf($g['vorjahr']) }}</td>@endif</tr>
                </tbody>
            </table>
        @endforeach
        @if ($arten[0] === 'ertrag')
            <table>
                <tbody><tr class="summe"><td class="nr"></td><td>{{ $bericht['ergebnis'] >= 0 ? 'Jahresergebnis (Überschuss)' : 'Jahresergebnis (Fehlbetrag)' }}</td><td class="betrag">{{ $chf($bericht['ergebnis']) }}</td>@if ($vorjahr)<td class="betrag">{{ $chf($bericht['ergebnis_vorjahr']) }}</td>@endif</tr></tbody>
            </table>
        @endif
    @endforeach

    @if (count($fonds) > 0)
        <h2>Veränderung der zweckgebundenen Fonds</h2>
        <table>
            <thead><tr><th>Fonds</th><th class="betrag">Anfang</th><th class="betrag">Zugang</th><th class="betrag">Verwendung</th><th class="betrag">Ende</th></tr></thead>
            <tbody>
                @foreach ($fonds as $f)
                    <tr><td>{{ $f['name'] }}</td><td class="betrag">{{ $chf($f['anfang']) }}</td><td class="betrag">{{ $chf($f['zugang']) }}</td><td class="betrag">{{ $chf($f['verwendung']) }}</td><td class="betrag">{{ $chf($f['ende']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
