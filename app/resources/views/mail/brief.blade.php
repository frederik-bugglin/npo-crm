@foreach ($absaetze as $absatz)
{!! $absatz !!}

@endforeach
@if ($mitZahlteil)
Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.
@endif
