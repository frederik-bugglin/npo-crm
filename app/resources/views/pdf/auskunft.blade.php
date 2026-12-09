<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 18mm 20mm; }
    body { font-family: {!! $organisation->design()->schrift('text') !!}; font-size: 9.5pt; color: #111; line-height: 1.35; }
    h1, h2 { font-family: {!! $organisation->design()->schrift('titel') !!}; }
    h1 { font-size: 15pt; margin: 0 0 1mm; }
    .unter { color: #555; margin: 0 0 6mm; }
    h2 { font-size: 11pt; margin: 6mm 0 2mm; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-weight: bold; border-bottom: 0.6pt solid #111; padding: 1mm 2mm 1mm 0; }
    td { border-bottom: 0.3pt solid #bbb; padding: 1mm 2mm 1mm 0; vertical-align: top; }
    .leer { color: #555; }
    .fuss { margin-top: 8mm; color: #555; font-size: 8.5pt; }
</style>
</head>
<body>
    <h1>Auskunft über gespeicherte Daten</h1>
    <p class="unter">{{ $name }} · {{ $organisation->name }} · Stand {{ now()->format('d.m.Y') }}</p>
    @foreach ($bereiche as $b)
        <h2>{{ $b['titel'] }}</h2>
        @if (count($b['zeilen']) === 0)
            <p class="leer">Keine Einträge.</p>
        @else
            <table>
                <thead><tr>@foreach ($b['spalten'] as $s)<th>{{ $s }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($b['zeilen'] as $z)
                        <tr>@foreach ($z as $wert)<td>{{ $wert }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
    <p class="fuss">Diese Auskunft enthält alle Daten, die {{ $organisation->name }} in seiner Mitgliederverwaltung über {{ ($sie ?? false) ? 'Sie' : 'dich' }} gespeichert hat. Fragen dazu oder ein Wunsch nach Berichtigung oder Löschung: {{ $organisation->email ?? $organisation->name }}.</p>
</body>
</html>
