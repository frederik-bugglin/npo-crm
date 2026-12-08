@foreach ($absaetze as $absatz)
{!! $absatz !!}

@endforeach
@if ($art === 'spendenbescheinigung')
Die Bescheinigung mit allen Zuwendungen findest du als PDF im Anhang. Bewahre sie für deine Steuererklärung auf.

@endif
@forelse ($unterschriften as $u)
{!! $u['name'] !!}{!! $u['funktion'] ? ', '.$u['funktion'] : '' !!}
@empty
{!! $organisation !!}
@endforelse
@if ($mitZahlteil)

Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.
@endif
