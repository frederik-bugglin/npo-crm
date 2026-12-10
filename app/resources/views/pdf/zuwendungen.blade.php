{{-- Table of donations; shared by receipts and thank-you letters. Expects $positionen (optional key person), $total, $totalText, $sprache. --}}
@php
    $sprache ??= 'de';
    // Positions are stored in German; their kind and the fee year are shown in the recipient's language.
    $art = fn (string $a) => match ($a) { 'Spende' => __('brief.spende', [], $sprache), 'Gönnerbeitrag' => __('brief.goennerbeitrag', [], $sprache), default => $a };
    $zweck = fn (?string $z) => $z !== null && preg_match('/^Beitrag (\d{4})$/', $z, $m) ? __('brief.beitrag', ['jahr' => $m[1]], $sprache) : $z;
@endphp
<table class="zuwendungen">
    <thead>
        <tr><th>{{ __('brief.datum', [], $sprache) }}</th><th>{{ __('brief.zuwendung', [], $sprache) }}</th><th class="betrag">{{ \App\Support\Betrag::waehrung() }}</th></tr>
    </thead>
    <tbody>
        @foreach ($positionen as $p)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($p['datum'])->format('d.m.Y') }}</td>
                <td>{{ $art($p['art']) }}{{ filled($p['zweck'] ?? null) && $p['art'] === 'Spende' ? ', '.$zweck($p['zweck']) : '' }}{{ filled($p['person'] ?? null) ? ' ('.$p['person'].')' : '' }}</td>
                <td class="betrag">{{ \App\Support\Betrag::formatiere($p['betrag_rappen']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="2">{{ $totalText }}</td><td class="betrag">{{ \App\Support\Betrag::formatiere($total) }}</td></tr>
    </tfoot>
</table>
