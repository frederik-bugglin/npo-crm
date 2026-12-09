<?php

namespace App\Http\Controllers;

use App\Enums\Rolle;
use App\Models\Protokoll;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read access to the books for the auditors, limited in time.
 * The administration hands over a personal link; with it the auditor sets a password once.
 */
class RevisionController extends Controller
{
    public function index(Request $request): Response
    {
        $zugaenge = User::where('organisation_id', $request->user()->organisation_id)
            ->where('rolle', Rolle::Revision)->orderByDesc('gueltig_bis')->get();

        return Inertia::render('buchhaltung/revision', [
            'zugaenge' => $zugaenge->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'gueltigBis' => $u->gueltig_bis?->format('d.m.Y'),
                'status' => $u->revisionAbgelaufen() ? 'beendet' : ($u->einladung_angenommen_am ? 'aktiv' : 'eingeladen'),
            ]),
            'vorschlag' => today()->addDays(30)->toDateString(),
            'link' => $request->session()->get('einladung'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'gueltig_bis' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addYear()->toDateString()],
        ], [
            'email.unique' => 'Diese E-Mail-Adresse hat schon einen Zugang.',
            'gueltig_bis.after_or_equal' => 'Das Datum darf nicht in der Vergangenheit liegen.',
            'gueltig_bis.before_or_equal' => 'Ein Revisionszugang gilt höchstens ein Jahr.',
        ]);

        $user = User::create([
            'name' => $daten['name'],
            'email' => $daten['email'],
            // Unknown to everyone: the auditor sets a password with the link.
            'password' => Hash::make(Str::random(40)),
            'organisation_id' => $request->user()->organisation_id,
            'rolle' => Rolle::Revision,
            'gueltig_bis' => $daten['gueltig_bis'],
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        Protokoll::schreibe('erstellt', $user, ['gueltig_bis' => [null, $user->gueltig_bis->toDateString()]]);

        return back()->with('einladung', $this->link($user))
            ->with('status', "Zugang für {$user->name} erstellt. Gib den Link unten persönlich weiter.");
    }

    public function linkNeu(Request $request, User $user): RedirectResponse
    {
        $this->eigener($request, $user);
        abort_if($user->revisionAbgelaufen(), 404);

        return back()->with('einladung', $this->link($user))->with('status', "Neuer Link für {$user->name}. Frühere Links gelten nicht mehr, sobald ein Passwort gesetzt ist.");
    }

    public function beenden(Request $request, User $user): RedirectResponse
    {
        $this->eigener($request, $user);
        $vorher = $user->gueltig_bis?->toDateString();
        $user->update(['gueltig_bis' => today()->subDay()]);
        Protokoll::schreibe('geändert', $user, ['gueltig_bis' => [$vorher, $user->gueltig_bis->toDateString()]]);

        return back()->with('status', "Zugang für {$user->name} beendet.");
    }

    public function einladung(Request $request, User $user): Response|RedirectResponse
    {
        $this->pruefeEinladung($request, $user);

        return Inertia::render('auth/revision-einladung', [
            'name' => $user->name,
            'email' => $user->email,
            'organisation' => $user->organisation?->name,
            'gueltigBis' => $user->gueltig_bis->format('d.m.Y'),
            'url' => $request->fullUrl(),
        ]);
    }

    public function annehmen(Request $request, User $user): RedirectResponse
    {
        $this->pruefeEinladung($request, $user);
        $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);

        $user->forceFill(['password' => Hash::make($request->string('password')), 'einladung_angenommen_am' => $user->einladung_angenommen_am ?? now()])->save();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('buchhaltung.index');
    }

    private function link(User $user): string
    {
        // Valid for two weeks, and never longer than the access itself.
        $ende = Carbon::parse($user->gueltig_bis)->endOfDay()->min(now()->addDays(14));

        return URL::temporarySignedRoute('revision.einladung', $ende, ['user' => $user->id, 'marke' => $user->einladungsMarke()]);
    }

    private function eigener(Request $request, User $user): void
    {
        abort_unless($user->istRevision() && $user->organisation_id === $request->user()->organisation_id, 404);
    }

    private function pruefeEinladung(Request $request, User $user): void
    {
        abort_unless($request->hasValidSignature(), 403, 'Dieser Link ist abgelaufen oder ungültig.');
        abort_unless($user->istRevision() && ! $user->revisionAbgelaufen(), 403, 'Dieser Zugang ist beendet.');
        abort_unless(hash_equals($user->einladungsMarke(), (string) $request->query('marke')), 403, 'Dieser Link wurde schon verwendet. Melde dich mit deinem Passwort an.');
    }
}
