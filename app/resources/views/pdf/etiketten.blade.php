@php
    // Lines as printed, long ones wrap: up to 5 fit in normal size, up to 8 in small print.
    $groesse = function (iterable $zeilen) {
        $anzahl = collect($zeilen)->sum(fn (string $z) => (int) ceil(mb_strlen($z) / 30));

        return $anzahl > 8 ? 'sehr-eng' : ($anzahl > 5 ? 'eng' : '');
    };
@endphp
{{-- Label sheets A4, 3 × 8 labels of 70 × 36 mm, 4.5 mm margin at the top and bottom, none at the sides. --}}
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; size: A4 portrait; }
    body { margin: 0; font-family: {!! $organisation->design()->schrift('text') !!}; font-size: 9.5pt; line-height: 0.95; color: #111; }
    .bogen { position: relative; width: 210mm; height: 290mm; page-break-before: always; }
    .bogen.erster { page-break-before: auto; }
    {{-- Most printers cannot print the outer 5 mm, hence the wide inner margin. --}}
    .etikett { position: absolute; width: 56mm; height: 30mm; overflow: hidden; }
    {{-- dompdf adds the font's own leading: 0.95 gives about 1.2. The town stands last, so long addresses shrink instead of being cut off. --}}
    .eng { font-size: 8pt; }
    .sehr-eng { font-size: 7pt; }
</style>
</head>
<body>
    @foreach ($boegen as $boegenNr => $bogen)
        <div class="bogen {{ $boegenNr === 0 ? 'erster' : '' }}">
            @foreach ($bogen as $i => $zeilen)
                <div class="etikett {{ $groesse($zeilen) }}" style="left: {{ ($i % 3) * 70 + 8 }}mm; top: {{ intdiv($i, 3) * 36 + 4.5 + 5 }}mm">
                    @foreach ($zeilen as $zeile)
                        {{ $zeile }}@if (! $loop->last)<br>@endif

                    @endforeach
                </div>
            @endforeach
        </div>
    @endforeach
</body>
</html>
