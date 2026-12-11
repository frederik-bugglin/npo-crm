<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 18mm 20mm; }
    body { font-family: {!! $organisation->design()->schrift('text') !!}; font-size: 9.5pt; color: #111; line-height: 1.35; }
    h1, h2 { font-family: {!! $organisation->design()->schrift('titel') !!}; }
    h1 { font-size: 15pt; margin: 0 0 1mm; }
    .unter { color: #555; margin: 0 0 4mm; }
    h2 { font-size: 11pt; margin: 6mm 0 2mm; }
    table.kopf td { padding: 0.5mm 4mm 0.5mm 0; vertical-align: top; }
    .eintrag { border-bottom: 0.3pt solid #bbb; padding: 1.5mm 0; }
    .art { font-weight: bold; text-transform: uppercase; font-size: 8pt; letter-spacing: 0.04em; }
    .details { color: #555; }
    .leer { color: #555; }
    .erledigt { text-decoration: line-through; color: #555; }
    .fuss { margin-top: 12mm; }
    .fuss td { width: 50%; padding-top: 12mm; border-top: 0.3pt solid #111; }
</style>
</head>
<body>
    <h1>Protokoll: {{ $sitzung['titel'] }}</h1>
    <p class="unter">{{ $organisation->name }} · {{ $sitzung['art'] }}</p>
    <table class="kopf">
        <tr><td><strong>Datum</strong></td><td>{{ $sitzung['wann'] }}</td></tr>
        @if ($sitzung['ort'])<tr><td><strong>Ort</strong></td><td>{{ $sitzung['ort'] }}</td></tr>@endif
        @if ($sitzung['vorsitz'])<tr><td><strong>Vorsitz</strong></td><td>{{ $sitzung['vorsitz'] }}</td></tr>@endif
        @if ($sitzung['protokoll_fuehrung'])<tr><td><strong>Protokoll</strong></td><td>{{ $sitzung['protokoll_fuehrung'] }}</td></tr>@endif
        <tr><td><strong>Präsenz</strong></td><td>{{ $praesenz['anwesend'] }} anwesend, davon {{ $praesenz['stimmen'] }} stimmberechtigt{{ $praesenz['stimmen'] > 0 ? "; absolutes Mehr {$praesenz['mehr']}, Zweidrittelmehr {$praesenz['zweidrittel']}" : '' }}</td></tr>
    </table>

    @foreach ($abstimmungen as $a)
        <h2>Online-Abstimmung: {{ $a['titel'] }}</h2>
        <p class="details">{{ $a['beteiligung']['abgestimmt'] }} von {{ $a['beteiligung']['berechtigt'] }} haben abgestimmt.</p>
        @foreach ($a['ergebnis'] as $f)
            <div class="eintrag">
                {{ $f['text'] }}<br>
                <span class="details">{{ $f['angenommen'] ? 'Angenommen' : 'Abgelehnt' }}: Ja {{ $f['ja'] }} · Nein {{ $f['nein'] }} · Enthaltung {{ $f['enthaltung'] }}</span>
            </div>
        @endforeach
    @endforeach

    @foreach ($abschnitte as $abschnitt)
        <h2>{{ $abschnitt['titel'] }}</h2>
        @forelse ($abschnitt['eintraege'] as $e)
            <div class="eintrag">
                <span class="art">{{ $e['art_text'] }}</span><br>
                <span class="{{ $e['erledigt'] ? 'erledigt' : '' }}">{!! nl2br(e($e['text'])) !!}</span>
                @php
                    $details = array_filter([
                        $e['ergebnis'],
                        $e['art'] === 'wahl' && $e['person'] ? 'Gewählt: '.$e['person'] : null,
                        $e['stimmen'],
                        $e['art'] === 'pendenz' && $e['person'] ? 'Wer: '.$e['person'] : null,
                        $e['faellig'] ? 'Bis '.$e['faellig'] : null,
                    ]);
                @endphp
                @if ($details)<br><span class="details">{{ implode(', ', $details) }}</span>@endif
            </div>
        @empty
            <p class="leer">Keine Einträge.</p>
        @endforelse
    @endforeach

    <table class="fuss"><tr>
        <td>Vorsitz{{ $sitzung['vorsitz'] ? ': '.$sitzung['vorsitz'] : '' }}</td>
        <td>Protokoll{{ $sitzung['protokoll_fuehrung'] ? ': '.$sitzung['protokoll_fuehrung'] : '' }}</td>
    </tr></table>
</body>
</html>
