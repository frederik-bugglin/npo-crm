@extends('installation.layout')
@section('titel', 'Installation abgeschlossen')
@section('inhalt')
    <header class="grid gap-2">
        <h1 class="text-2xl font-semibold">npo-crm ist eingerichtet</h1>
        <p>Noch ein Schritt: Damit Mails, Erinnerungen und Aufräumarbeiten laufen, braucht npo-crm einen regelmässigen Aufruf (Cron), am besten jede Minute, mindestens alle fünf Minuten.</p>
    </header>

    <section aria-labelledby="cron-url" class="grid gap-2 rounded-lg border p-4">
        <h2 id="cron-url" class="font-semibold">Variante 1: Webadresse aufrufen</h2>
        <p class="text-sm">Für Hoster, deren Kundenbereich nur Adressen aufrufen kann. Trage diese Adresse dort ein:</p>
        <code class="bg-muted block rounded p-2 text-sm break-all">{{ $cronUrl }}</code>
        <p class="text-sm font-medium">Diese Adresse wird nur jetzt angezeigt. Sie steht in der Datei .env unter CRON_TOKEN, falls du sie später brauchst. Gib sie nicht weiter.</p>
    </section>

    <section aria-labelledby="cron-befehl" class="grid gap-2 rounded-lg border p-4">
        <h2 id="cron-befehl" class="font-semibold">Variante 2: Befehl ausführen</h2>
        <p class="text-sm">Für Hoster mit Cron-Befehlen:</p>
        <code class="bg-muted block rounded p-2 text-sm break-all">php {{ $pfad }}/artisan schedule:run</code>
    </section>

    <p><a href="/login" class="bg-primary text-primary-foreground inline-flex h-11 items-center rounded-md px-6 font-medium">Zur Anmeldung</a></p>
@endsection
