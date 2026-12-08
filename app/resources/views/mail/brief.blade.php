@foreach ($absaetze as $absatz)
{!! $absatz !!}

@endforeach
@foreach ($zusatz as $absatz)
{!! $absatz !!}

@endforeach
@forelse ($unterschriften as $u)
{!! $u['name'] !!}{!! $u['funktion'] ? ', '.$u['funktion'] : '' !!}
@empty
{!! $organisation !!}
@endforelse
