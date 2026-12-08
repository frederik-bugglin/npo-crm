{{-- Donations and legal note of a receipt; part of the letter body, so it uses the letter's fonts. --}}
@include('pdf.zuwendungen', ['positionen' => $b->positionen, 'total' => $b->betrag_rappen, 'totalText' => __('brief.total', [], $sprache).' '.$b->jahr, 'sprache' => $sprache])
<p class="kleingedruckt">
    {{ __('brief.bescheinigung_nr', ['nummer' => $b->nummer], $sprache) }}{{ $b->version > 1 ? __('brief.korrigiert', ['version' => $b->version], $sprache) : '' }}.
    {{ $hinweis }}
    {{ $organisation->uid ? 'UID '.$organisation->uid.'.' : '' }}
</p>
