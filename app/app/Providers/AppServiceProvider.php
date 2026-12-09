<?php

namespace App\Providers;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\OnlineSpende;
use App\Models\Organisation;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Spende;
use App\Models\User;
use App\Services\Buchhaltung\Buchhaltung;
use App\Services\Buchhaltung\Verbuchung;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    private static function pruefeOffen(Spende|Beitragszahlung $m, bool $loeschen): void
    {
        // Bank records are booked with their statement line and checked there.
        if (Buchhaltung::istEingerichtet() && ! $m->bankbuchung_id && ! $m->getOriginal('bankbuchung_id')) {
            app(Verbuchung::class)->pruefeOffen($m, $loeschen);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lesen sees everything; Kasse and Administration change data; only Administration manages users and settings.
        // Money records keep their journal entries in step.
        foreach ([Spende::class, Beitragszahlung::class, Guthaben::class, Bankbuchung::class, OnlineSpende::class, Beitragsrechnung::class, Eingangsrechnung::class] as $modell) {
            $modell::saved(fn ($m) => Verbuchung::vormerke($m));
            $modell::deleted(fn ($m) => Verbuchung::vormerke($m));
        }
        // Records entered by hand must not change a closed year or cash period: refuse instead of leaving the books behind.
        foreach ([Spende::class, Beitragszahlung::class] as $modell) {
            $modell::saving(fn ($m) => self::pruefeOffen($m, false));
            $modell::deleting(fn ($m) => self::pruefeOffen($m, true));
        }
        Gate::define('bearbeiten', fn (User $user) => $user->darfBearbeiten());
        Gate::define('verwalten', fn (User $user) => $user->istAdministration());
        Gate::define('sichern', fn (User $user) => $user->istAdministration() && Organisation::count() === 1);
        Route::model('dublette', Kontakt::class);
        Route::model('buchung', Bankbuchung::class);
        // Journal entries; "buchung" already names bank transactions.
        Route::model('buchungseintrag', Buchung::class);
        Route::model('rechnung', Beitragsrechnung::class);
        Route::model('anfrage', SelbstpflegeAnfrage::class);

        // Links sent by mail are built from APP_URL, never from the request's Host header,
        // so a forged Host cannot redirect a password reset token to a foreign server.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => self::absolut(
            route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)
        ));
        VerifyEmail::createUrlUsing(fn (User $user) => self::absolut(URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
            false
        )));
    }

    private static function absolut(string $pfad): string
    {
        return rtrim((string) config('app.url'), '/').$pfad;
    }
}
