<?php

use App\Models\Sicherung;
use App\Services\Betrieb\Sicherungslauf;
use App\Services\Buchhaltung\Verbuchung;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// In-process on purpose: shared hosting often disables proc_open, which Schedule::command needs.
Schedule::call(fn () => Artisan::call('versand:abarbeiten'))
    ->name('versand:abarbeiten')
    ->everyMinute()
    ->withoutOverlapping(10);

// Nightly check that every money record has its journal entry, e.g. after bulk changes.
Schedule::call(fn () => Verbuchung::fuerAlleOrganisationen())
    ->name('buchhaltung:nachfuehren')
    ->dailyAt('03:15')
    ->withoutOverlapping(30);

Schedule::call(fn () => Artisan::call('datenschutz:aufraeumen'))
    ->name('datenschutz:aufraeumen')
    ->daily();

// Continues running backups step by step, and starts the regular one.
Schedule::call(function () {
    $lauf = app(Sicherungslauf::class);
    Sicherung::where('status', 'laufend')->get()->each(fn ($s) => $lauf->weiter($s));
})->name('sicherung:weiter')->everyMinute()->withoutOverlapping(10);

$regelmaessig = Schedule::call(function () {
    if (! Sicherung::where('status', 'laufend')->exists()) {
        app(Sicherungslauf::class)->starte('cron');
    }
})->name('sicherung:regelmaessig');
match (config('app.sicherung_regelmaessig')) {
    'taeglich' => $regelmaessig->daily(),
    'aus' => $regelmaessig->when(fn () => false),
    default => $regelmaessig->weekly()->sundays(),
};
$regelmaessig->at('02:30');
