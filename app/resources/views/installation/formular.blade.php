@extends('installation.layout')
@section('titel', 'Installation')
@section('inhalt')
    <header class="grid gap-2">
        <h1 class="text-2xl font-semibold">npo-crm einrichten</h1>
        <p class="text-muted-foreground">Ein Formular, danach ist npo-crm bereit. Du brauchst den Zugang zur Datenbank, den dir dein Hoster gibt.</p>
    </header>

    @if ($fehler->isNotEmpty())
        <div role="alert" tabindex="-1" id="fehler" class="grid gap-2 rounded-lg border border-red-600 p-4" autofocus>
            <h2 class="font-semibold">Bitte prüfe {{ $fehler->count() === 1 ? 'diesen Punkt' : 'diese '.$fehler->count().' Punkte' }}</h2>
            <ul class="list-disc pl-5 text-sm">
                @foreach ($fehler->keys() as $feld)
                    <li>@if ($feld === 'installation'){{ $fehler->first($feld) }}@else<a class="underline" href="#{{ $feld }}">{{ $fehler->first($feld) }}</a>@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section aria-labelledby="pruefung" class="grid gap-2 rounded-lg border p-4">
        <h2 id="pruefung" class="font-semibold">{{ $bereit ? 'Dein Webhosting erfüllt alle Voraussetzungen' : 'Auf deinem Webhosting fehlt noch etwas' }}</h2>
        <ul class="grid gap-1 text-sm">
            @foreach ($voraussetzungen as $v)
                @if (! $bereit || ! $v['ok'])
                    <li><span class="{{ $v['ok'] ? 'text-green-700' : 'font-semibold text-red-700' }}">{{ $v['ok'] ? 'Erfüllt' : 'Fehlt' }}:</span> {{ $v['text'] }}</li>
                @endif
            @endforeach
        </ul>
        @if (! $bereit)
            <p class="text-sm">Die meisten Hoster schalten fehlende PHP-Erweiterungen im Kundenbereich frei. Schreibrechte setzt du in deinem FTP-Programm. Lade die Seite danach neu.</p>
        @endif
    </section>

    @if ($bereit)
        <form method="post" action="/installieren" class="grid gap-8" novalidate>
            <fieldset class="grid gap-4">
                <legend class="mb-2 text-lg font-semibold">Installationscode</legend>
                <p class="text-muted-foreground -mt-2 text-sm">Damit nur du installieren kannst: Öffne mit deinem FTP-Programm die Datei <code class="bg-muted rounded px-1">{{ $codeDatei }}</code> und gib den Code daraus ein.</p>
                @include('installation.feld', ['name' => 'code', 'label' => 'Code', 'auto' => 'off', 'typ' => 'password'])
            </fieldset>

            <fieldset class="grid gap-4">
                <legend class="mb-2 text-lg font-semibold">Organisation</legend>
                @include('installation.feld', ['name' => 'organisation', 'label' => 'Name der Organisation', 'auto' => 'organization'])
                <div class="grid gap-1.5">
                    <label for="land" class="text-sm font-medium">Land</label>
                    <select id="land" name="land" class="border-input bg-background h-11 rounded-md border px-3 text-base">
                        @foreach (['CH' => 'Schweiz', 'DE' => 'Deutschland', 'AT' => 'Österreich'] as $code => $text)
                            <option value="{{ $code }}" @selected(($alt['land'] ?? 'CH') === $code)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            </fieldset>

            <fieldset class="grid gap-4">
                <legend class="mb-2 text-lg font-semibold">Dein Zugang</legend>
                <p class="text-muted-foreground -mt-2 text-sm">Damit meldest du dich an und verwaltest alles Weitere, auch weitere Personen.</p>
                @include('installation.feld', ['name' => 'name', 'label' => 'Dein Name', 'auto' => 'name'])
                @include('installation.feld', ['name' => 'email', 'label' => 'E-Mail', 'typ' => 'email', 'auto' => 'email'])
                @include('installation.feld', ['name' => 'passwort', 'label' => 'Passwort', 'typ' => 'password', 'auto' => 'new-password', 'hinweis' => 'Mindestens 10 Zeichen.'])
                @include('installation.feld', ['name' => 'passwort_confirmation', 'label' => 'Passwort wiederholen', 'typ' => 'password', 'auto' => 'new-password'])
            </fieldset>

            <fieldset class="grid gap-4">
                <legend class="mb-2 text-lg font-semibold">Datenbank</legend>
                <div class="grid gap-2">
                    @foreach (['mysql' => 'MySQL oder MariaDB (empfohlen, bei den meisten Hostern vorhanden)', 'sqlite' => 'SQLite-Datei (nur zum Ausprobieren oder für sehr kleine Vereine)'] as $wert => $text)
                        <label class="flex items-start gap-2 text-sm"><input type="radio" name="db" value="{{ $wert }}" class="mt-1 size-4" @checked(($alt['db'] ?? 'mysql') === $wert)> {{ $text }}</label>
                    @endforeach
                </div>
                <p class="text-muted-foreground text-sm">Bei SQLite bleiben die folgenden Felder leer.</p>
                @include('installation.feld', ['name' => 'db_host', 'label' => 'Server', 'hinweis' => 'Meist «localhost», sonst steht er im Kundenbereich deines Hosters.'])
                @include('installation.feld', ['name' => 'db_port', 'label' => 'Port', 'typ' => 'number'])
                @include('installation.feld', ['name' => 'db_name', 'label' => 'Name der Datenbank', 'hinweis' => 'Lege sie vorher leer an.'])
                @include('installation.feld', ['name' => 'db_benutzer', 'label' => 'Benutzer', 'auto' => 'off'])
                @include('installation.feld', ['name' => 'db_passwort', 'label' => 'Passwort der Datenbank', 'typ' => 'password', 'auto' => 'off', 'pflicht' => false])
            </fieldset>

            <fieldset class="grid gap-4">
                <legend class="mb-2 text-lg font-semibold">E-Mail-Versand <span class="text-muted-foreground text-sm font-normal">(optional)</span></legend>
                <p class="text-muted-foreground -mt-2 text-sm">Ohne Angaben verschickt npo-crm noch keine Mails. Du kannst das später nachtragen, die Daten stehen beim Postfach deiner Organisation.</p>
                @include('installation.feld', ['name' => 'mail_host', 'label' => 'SMTP-Server', 'pflicht' => false])
                @include('installation.feld', ['name' => 'mail_port', 'label' => 'Port', 'typ' => 'number', 'pflicht' => false, 'hinweis' => 'Meist 587.'])
                @include('installation.feld', ['name' => 'mail_benutzer', 'label' => 'Benutzer', 'auto' => 'off', 'pflicht' => false])
                @include('installation.feld', ['name' => 'mail_passwort', 'label' => 'Passwort', 'typ' => 'password', 'auto' => 'off', 'pflicht' => false])
                @include('installation.feld', ['name' => 'mail_absender', 'label' => 'Absender-Adresse', 'typ' => 'email', 'pflicht' => false, 'hinweis' => 'Leer: deine E-Mail von oben.'])
            </fieldset>

            <div><button type="submit" class="bg-primary text-primary-foreground h-11 rounded-md px-6 font-medium">Installieren</button></div>
        </form>
    @endif
@endsection
