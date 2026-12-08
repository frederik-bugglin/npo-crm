{{-- Table of donations; shared by receipts and thank-you letters. Expects $positionen, $total, $totalText. --}}
<table class="zuwendungen">
    <thead>
        <tr><th>Datum</th><th>Zuwendung</th><th class="betrag">CHF</th></tr>
    </thead>
    <tbody>
        @foreach ($positionen as $p)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($p['datum'])->format('d.m.Y') }}</td>
                <td>{{ $p['art'] }}{{ filled($p['zweck'] ?? null) && $p['art'] === 'Spende' ? ', '.$p['zweck'] : '' }}</td>
                <td class="betrag">{{ \App\Support\Betrag::formatiere($p['betrag_rappen']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="2">{{ $totalText }}</td><td class="betrag">{{ \App\Support\Betrag::formatiere($total) }}</td></tr>
    </tfoot>
</table>
