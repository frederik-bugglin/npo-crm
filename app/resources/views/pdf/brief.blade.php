@php
    $rand = (int) $design->rand;
    $titelSchrift = $design->datei('schrift_titel');
    $textSchrift = $design->datei('schrift_text');
    // Swiss envelope windows (C5/C6): address field 50 mm from the top, left or right.
    $adresseLinks = $design->adressfeld === 'links' ? 22 : 118;
    $logo = $design->logoDataUri();
    // Page margins for continuation pages; the first page's header sits in a block that offsets them.
    $oben = 18;
    $unten = 16;
    $mitZahlteil = collect($briefe)->contains(fn ($b) => ! empty($b['zahlteil_html']));
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<style>
    @page { margin: {{ $oben }}mm 0 {{ $unten }}mm 0; size: A4 portrait; }
    {{-- One uploaded file serves every weight; without the bold face the renderer would fall back to Helvetica. --}}
    @foreach (['Titel' => $titelSchrift, 'Text' => $textSchrift] as $familie => $datei)
        @if ($datei)
            @font-face { font-family: '{{ $familie }}'; font-weight: normal; src: url('{{ $datei }}') format('truetype'); }
            @font-face { font-family: '{{ $familie }}'; font-weight: bold; src: url('{{ $datei }}') format('truetype'); }
        @endif
    @endforeach
    body { margin: 0; font-family: {!! $textSchrift ? "'Text', " : '' !!}Helvetica, Arial, sans-serif; font-size: 10.5pt; line-height: 1.4; color: #111; }
    {{-- A long letter flows onto further pages instead of being cut off. --}}
    .brief { page-break-before: always; }
    .brief.erster { page-break-before: auto; }
    .kopf { position: relative; height: {{ 92 - $oben }}mm; }
    {{-- With a payment part only 100 mm remain above it: the text starts right below the address window. --}}
    .mit-zahlteil .kopf { height: {{ 84 - $oben }}mm; }
    .mit-zahlteil .datum { margin-bottom: 4mm; }
    .mit-zahlteil h1 { margin-bottom: 4mm; }
    .logo { position: absolute; top: {{ $rand - $oben }}mm; {{ $design->logo_position === 'rechts' ? 'right' : 'left' }}: {{ $rand }}mm; width: {{ (int) $design->logo_breite }}mm; }
    .absender-kopf { position: absolute; top: {{ $rand - $oben }}mm; {{ $design->logo_position === 'rechts' ? 'left' : 'right' }}: {{ $rand }}mm; text-align: {{ $design->logo_position === 'rechts' ? 'left' : 'right' }}; font-size: 8.5pt; color: #444; }
    .adresse { position: absolute; top: {{ 50 - $oben }}mm; left: {{ $adresseLinks }}mm; width: 80mm; }
    .absenderzeile { font-size: 7pt; color: #555; border-bottom: 0.2mm solid #999; margin-bottom: 2mm; padding-bottom: 0.5mm; }
    .inhalt { margin: 0 {{ $rand }}mm 0 {{ $rand + 5 }}mm; }
    .datum { margin-bottom: 6mm; }
    .zuwendungen { width: 100%; border-collapse: collapse; margin: 0 0 3mm; font-size: 9pt; }
    .zuwendungen th { text-align: left; font-weight: bold; border-bottom: 0.3mm solid #333; padding: 1mm 1.5mm 1mm 0; }
    .zuwendungen td { padding: 0.8mm 1.5mm 0.8mm 0; border-bottom: 0.1mm solid #ccc; }
    .zuwendungen tfoot td { font-weight: bold; border-bottom: 0; border-top: 0.3mm solid #333; }
    .zuwendungen .betrag { text-align: right; white-space: nowrap; }
    .selbstpflege { margin: 1mm 0 4mm; border-collapse: collapse; }
    .selbstpflege td { vertical-align: middle; padding: 0 4mm 0 0; }
    .selbstpflege .qr img { width: 28mm; height: 28mm; display: block; }
    .selbstpflege .code { font-size: 14pt; letter-spacing: 1mm; margin-top: 2mm; font-weight: bold; }
    .kleingedruckt { font-size: 8pt; color: #444; }
    .unterschriften { margin-top: 2mm; border-collapse: collapse; }
    .unterschriften td { width: 60mm; padding: 0 8mm 0 0; vertical-align: bottom; }
    .unterschriften img { max-height: 12mm; max-width: 50mm; display: block; margin-bottom: 1mm; }
    .unterschriften .ohne-bild { height: 4mm; }
    .unterschriften .funktion { color: #555; }
    .unterschriften .person { border-collapse: collapse; }
    .unterschriften .person td { width: auto; padding: 0; vertical-align: bottom; }
    .unterschriften td.portraet { width: 16mm; }
    .unterschriften td.portraet img { width: 13mm; height: 13mm; max-height: none; max-width: none; margin: 0 3mm 0 0; }
    .randfotos { float: right; width: 24mm; margin: 0 0 2mm 6mm; text-align: center; font-size: 8pt; color: #555; }
    .randfotos img { width: 24mm; height: 24mm; display: block; }
    .randname { margin: 1mm 0 3mm; }
    h1 { font-family: {!! $titelSchrift ? "'Titel', " : '' !!}Helvetica, Arial, sans-serif; font-size: 13pt; font-weight: bold; color: {{ $design->farbe }}; margin: 0 0 5mm; }
    p { margin: 0 0 3.5mm; }
    .fusszeile { position: fixed; bottom: {{ 8 - $unten }}mm; left: {{ $rand + 5 }}mm; right: {{ $rand }}mm; font-size: 7.5pt; color: #666; border-top: 0.2mm solid #ccc; padding-top: 1.5mm; }
    {{-- Reserves the payment part's height; if the page is too full, it moves to a new page, always at the bottom edge. --}}
    .zahlteil-platz { height: {{ 105 - $unten }}mm; page-break-inside: avoid; }
    .zahlteil { position: absolute; bottom: -{{ $unten }}mm; left: 0; width: 210mm; height: 105mm; }
    table.liste { width: 100%; border-collapse: collapse; margin: 2mm 0 5mm; }
    table.liste th, table.liste td { text-align: left; padding: 1mm 0; border-bottom: 0.2mm solid #ddd; }
    table.liste td.betrag, table.liste th.betrag { text-align: right; }
    .klein { font-size: 8.5pt; color: #444; }
</style>
</head>
<body>
{{-- Runs of letters share one kind: either all carry a payment part or the footer repeats on every page. --}}
@if (! $mitZahlteil && $design->fusszeile)
    <div class="fusszeile">{{ $design->fusszeile }}</div>
@endif
@foreach ($briefe as $brief)
    <div class="brief{{ $loop->first ? ' erster' : '' }}{{ ! empty($brief['zahlteil_html']) ? ' mit-zahlteil' : '' }}" data-brief="{{ $loop->index }}" data-seite="{{ __('brief.seite', [], $brief['sprache'] ?? 'de') }}" data-kopfzeile="{{ implode(' · ', array_filter([$brief['empfaenger'][0] ?? null, $brief['betreff'] ?? null])) }}">
        <div class="kopf">
        @if ($logo)
            <img class="logo" src="{{ $logo }}" alt="">
        @endif
        <div class="absender-kopf">
            @foreach ($organisation->adresszeilen() as $zeile)
                {{ $zeile }}<br>
            @endforeach
            @if ($organisation->email) {{ $organisation->email }}<br> @endif
            @if ($organisation->website) {{ $organisation->website }} @endif
        </div>

        <div class="adresse">
            <div class="absenderzeile">{{ implode(', ', $organisation->adresszeilen()) }}</div>
            @foreach ($brief['empfaenger'] as $zeile)
                {{ $zeile }}<br>
            @endforeach
        </div>
        </div>

        <div class="inhalt">
            <div class="datum">{{ $organisation->ort ? $organisation->ort.', ' : '' }}{{ $brief['datum'] }}</div>
            <h1>{{ $brief['betreff'] }}</h1>
            @php($randFotos = $brief['foto_platz'] === 'rand' ? array_filter($brief['unterschriften'], fn ($u) => $u['foto']) : [])
            @if ($randFotos)
                <div class="randfotos">
                    @foreach ($randFotos as $u)
                        <img src="{{ $u['foto'] }}" alt="">
                        <div class="randname">{{ $u['name'] }}</div>
                    @endforeach
                </div>
            @endif
            @foreach ($brief['absaetze'] as $i => $absatz)
                @if (! empty($brief['zusatz']) && ($brief['zusatz_nach'] ?? null) === $i)
                    {!! $brief['zusatz'] !!}
                @endif
                <p>{!! nl2br(e($absatz)) !!}</p>
            @endforeach
            {{-- Placed at the end when no position is given or the placeholder was the last paragraph. --}}
            @if (! empty($brief['zusatz']) && (! is_int($brief['zusatz_nach'] ?? null) || $brief['zusatz_nach'] >= count($brief['absaetze'])))
                {!! $brief['zusatz'] !!}
            @endif
            @if (count($brief['unterschriften']))
                <table class="unterschriften">
                    <tr>
                        @foreach ($brief['unterschriften'] as $u)
                            <td>
                                @php($portraet = $brief['foto_platz'] === 'unterschrift' ? $u['foto'] : null)
                                <table class="person"><tr>
                                    @if ($portraet)
                                        <td class="portraet"><img src="{{ $portraet }}" alt=""></td>
                                    @endif
                                    <td>
                                        @if ($u['bild'])
                                            <img src="{{ $u['bild'] }}" alt="">
                                        @else
                                            <div class="ohne-bild"></div>
                                        @endif
                                        <div>{{ $u['name'] }}</div>
                                        @if ($u['funktion'])
                                            <div class="funktion">{{ $u['funktion'] }}</div>
                                        @endif
                                    </td>
                                </tr></table>
                            </td>
                        @endforeach
                    </tr>
                </table>
            @else
                <p>{{ $organisation->name }}</p>
            @endif
        </div>

        @if ($brief['zahlteil_html'])
            <div class="zahlteil-platz"><div class="zahlteil">{!! $brief['zahlteil_html'] !!}</div></div>
        @endif
    </div>
@endforeach
</body>
</html>
