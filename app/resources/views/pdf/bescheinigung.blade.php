{{-- List of donations on a receipt; part of the letter body, so it uses the letter's fonts. --}}
<table class="zuwendungen">
    <thead>
        <tr><th>Datum</th><th>Zuwendung</th><th class="betrag">CHF</th></tr>
    </thead>
    <tbody>
        @foreach ($b->positionen as $p)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($p['datum'])->format('d.m.Y') }}</td>
                <td>{{ $p['art'] }}{{ filled($p['zweck']) && $p['art'] === 'Spende' ? ', '.$p['zweck'] : '' }}</td>
                <td class="betrag">{{ \App\Support\Betrag::formatiere($p['betrag_rappen']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="2">Total {{ $b->jahr }}</td><td class="betrag">{{ \App\Support\Betrag::formatiere($b->betrag_rappen) }}</td></tr>
    </tfoot>
</table>
<p class="kleingedruckt">
    Bescheinigung Nr. {{ $b->nummer }}{{ $b->version > 1 ? ', korrigierte Fassung '.$b->version.': ersetzt alle früheren Fassungen dieser Nummer' : '' }}.
    {{ $hinweis }}
    {{ $organisation->uid ? 'UID '.$organisation->uid.'.' : '' }}
</p>
