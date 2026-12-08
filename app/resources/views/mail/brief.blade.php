@foreach ($absaetze as $absatz)
{!! $absatz !!}

@endforeach
@forelse ($unterschriften as $u)
{!! $u['name'] !!}{!! $u['funktion'] ? ', '.$u['funktion'] : '' !!}
@empty
{!! $organisation !!}
@endforelse
@if ($mitZahlteil)

Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.
@endif
