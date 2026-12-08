{{-- Donations and legal note of a receipt; part of the letter body, so it uses the letter's fonts. --}}
@include('pdf.zuwendungen', ['positionen' => $b->positionen, 'total' => $b->betrag_rappen, 'totalText' => 'Total '.$b->jahr])
<p class="kleingedruckt">
    Bescheinigung Nr. {{ $b->nummer }}{{ $b->version > 1 ? ', korrigierte Fassung '.$b->version.': ersetzt alle früheren Fassungen dieser Nummer' : '' }}.
    {{ $hinweis }}
    {{ $organisation->uid ? 'UID '.$organisation->uid.'.' : '' }}
</p>
