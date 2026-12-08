@extends('installation.layout')
@section('titel', 'Update')
@section('inhalt')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <header class="grid gap-2">
        <h1 class="text-2xl font-semibold">Update auf Version {{ $nachher }}</h1>
        @if ($noetig)
            <p>Die neuen Dateien sind hochgeladen. Jetzt wird die Datenbank angepasst ({{ $offen }} {{ $offen === 1 ? 'Schritt' : 'Schritte' }}). Vorher entsteht automatisch eine Sicherung der Datenbank. Bis das Update fertig ist, sehen andere Personen einen Hinweis statt npo-crm.</p>
        @endif
    </header>

    <section aria-live="polite" class="grid gap-3 rounded-lg border p-4" id="update" data-phase="{{ $phase }}">
        <p id="update-text" class="font-medium">
            @switch($phase)
                @case('fertig') Das Update ist abgeschlossen. @break
                @case('sicherung') Sicherung läuft … @break
                @case('migration') Datenbank wird angepasst … @break
                @case('fehler') Das Update wurde angehalten. @break
                @default Bereit.
            @endswitch
        </p>
        <p id="update-meldung" class="text-sm text-red-700 {{ $meldung ? '' : 'hidden' }}">{{ $meldung }}</p>

        @if ($phase === 'fertig')
            <p><a href="/dashboard" class="bg-primary text-primary-foreground inline-flex h-11 items-center rounded-md px-6 font-medium">Zur Übersicht</a></p>
        @elseif (in_array($phase, ['bereit', 'fehler'], true))
            <form method="post" action="/aktualisieren">
                @csrf
                <button type="submit" class="bg-primary text-primary-foreground h-11 rounded-md px-6 font-medium">{{ $phase === 'fehler' ? 'Erneut versuchen' : 'Update starten' }}</button>
            </form>
        @endif
    </section>

    @if (in_array($phase, ['sicherung', 'migration'], true))
        <script>
            // Drives the update one step per request until it is done or stopped.
            (async () => {
                const token = document.querySelector('meta[name=csrf-token]').content;
                const text = document.getElementById('update-text');
                for (;;) {
                    let d;
                    try {
                        const r = await fetch('/aktualisieren/weiter', { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
                        d = await r.json();
                    } catch (e) {
                        await new Promise((r) => setTimeout(r, 2000));
                        continue;
                    }
                    if (d.phase === 'sicherung') text.textContent = `Sicherung läuft … ${d.sicherung ?? 0} %`;
                    if (d.phase === 'migration') text.textContent = `Datenbank wird angepasst … noch ${d.offen} ${d.offen === 1 ? 'Schritt' : 'Schritte'}`;
                    if (d.phase === 'fertig' || d.phase === 'fehler') { location.reload(); return; }
                }
            })();
        </script>
    @endif
@endsection
