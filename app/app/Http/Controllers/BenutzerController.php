<?php

namespace App\Http\Controllers;

use App\Enums\Rolle;
use App\Models\Protokoll;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The administration gives people access, changes their role and locks them out.
 * Like the audit access, a person gets a personal link and sets the password with it.
 */
class BenutzerController extends Controller
{
    public function index(Request $request): Response
    {
        $ich = $request->user();
        $liste = User::where('organisation_id', $ich->organisation_id)->where('rolle', '!=', Rolle::Revision)
            ->orderByRaw('gesperrt_am IS NOT NULL')->orderBy('name')->get();

        return Inertia::render('benutzer/index', [
            'benutzer' => $liste->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'rolle' => $u->rolle->value,
                'stand' => $u->gesperrt_am ? 'gesperrt' : ($u->einladung_angenommen_am ? 'aktiv' : 'eingeladen'),
                'ich' => $u->id === $ich->id,
            ]),
            'rollen' => Rolle::optionen(),
            'link' => $request->session()->get('einladung'),
            'linkFuer' => $request->session()->get('einladung_fuer'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'rolle' => ['required', Rule::in(array_keys(Rolle::optionen()))],
        ], ['email.unique' => 'Diese E-Mail-Adresse hat schon einen Zugang.'], ['name' => 'Name', 'rolle' => 'Rolle']);

        $user = User::create($d + [
            // Unknown to everyone: the person sets a password with the link.
            'password' => Hash::make(Str::random(40)),
            'organisation_id' => $request->user()->organisation_id,
        ]);
        $user->neueEinladungsMarke();
        $user->forceFill(['email_verified_at' => now()])->save();
        Protokoll::schreibe('erstellt', $user, ['rolle' => [null, $user->rolle->bezeichnung()]]);

        return back()->with(['einladung' => $this->link($user), 'einladung_fuer' => $user->name])
            ->with('status', "Zugang für {$user->name} erstellt. Gib den Link persönlich weiter.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->pruefe($request, $user);
        $d = $request->validate(['rolle' => ['required', Rule::in(array_keys(Rolle::optionen()))]]);
        $neu = Rolle::from($d['rolle']);
        if ($user->rolle === Rolle::Administration && $neu !== Rolle::Administration) {
            $this->nichtLetzteAdministration($user);
        }
        $vorher = $user->rolle->bezeichnung();
        $user->update(['rolle' => $neu]);
        Protokoll::schreibe('geändert', $user, ['rolle' => [$vorher, $neu->bezeichnung()]]);

        return back()->with('status', "{$user->name} hat jetzt die Rolle {$neu->bezeichnung()}.");
    }

    public function sperren(Request $request, User $user): RedirectResponse
    {
        $this->pruefe($request, $user);
        if ($user->istAdministration()) {
            $this->nichtLetzteAdministration($user);
        }
        $user->neueEinladungsMarke();
        $user->forceFill(['gesperrt_am' => now(), 'remember_token' => Str::random(60)])->save();
        Protokoll::schreibe('gesperrt', $user, []);

        return back()->with('status', "Zugang für {$user->name} gesperrt. Eine laufende Sitzung endet beim nächsten Klick.");
    }

    public function entsperren(Request $request, User $user): RedirectResponse
    {
        $this->pruefe($request, $user);
        $user->forceFill(['gesperrt_am' => null])->save();
        Protokoll::schreibe('entsperrt', $user, []);

        return back()->with('status', "Zugang für {$user->name} wieder offen.");
    }

    /**
     * Only for people who have not set a password yet. For everyone else a link would let the
     * administration take over the account, e.g. to give both releases of a payment alone.
     */
    public function linkNeu(Request $request, User $user): RedirectResponse
    {
        $this->pruefe($request, $user);
        abort_if($user->gesperrt_am !== null, 422, 'Entsperre den Zugang zuerst.');
        abort_if($user->einladung_angenommen_am !== null, 422, 'Wer schon ein Passwort hat, setzt es über «Passwort vergessen» auf der Anmeldeseite neu.');
        $user->neueEinladungsMarke();
        $user->save();
        Protokoll::schreibe('Link ausgestellt', $user, []);

        return back()->with(['einladung' => $this->link($user), 'einladung_fuer' => $user->name])
            ->with('status', "Neuer Link für {$user->name}. Er gilt sieben Tage und nur einmal, frühere Links gelten nicht mehr.");
    }

    public function einladung(Request $request, User $user): Response
    {
        $this->pruefeEinladung($request, $user);

        return Inertia::render('auth/einladung', [
            'name' => $user->name,
            'email' => $user->email,
            'organisation' => $user->organisation?->name,
            'rolle' => $user->rolle->bezeichnung(),
            'url' => $request->fullUrl(),
        ]);
    }

    public function annehmen(Request $request, User $user): RedirectResponse
    {
        $this->pruefeEinladung($request, $user);
        $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);

        $user->forceFill(['password' => Hash::make($request->string('password')), 'einladung_angenommen_am' => $user->einladung_angenommen_am ?? now()])->save();
        Protokoll::schreibe('Einladung angenommen', $user, []);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    private function link(User $user): string
    {
        return URL::temporarySignedRoute('benutzer.einladung', now()->addDays(7), ['user' => $user->id, 'marke' => $user->einladungsMarke()]);
    }

    /** Only people of the own organisation, never the own account. */
    private function pruefe(Request $request, User $user): void
    {
        abort_unless($user->organisation_id === $request->user()->organisation_id && ! $user->istRevision(), 404);
        abort_if($user->id === $request->user()->id, 403, 'Dein eigenes Konto änderst du unter Einstellungen.');
    }

    private function nichtLetzteAdministration(User $user): void
    {
        $andere = User::where('organisation_id', $user->organisation_id)->where('rolle', Rolle::Administration)
            ->whereNull('gesperrt_am')->where('id', '!=', $user->id)->exists();
        abort_unless($andere, 422, 'Es braucht mindestens eine Person mit der Rolle Administration.');
    }

    private function pruefeEinladung(Request $request, User $user): void
    {
        abort_unless($request->hasValidSignature(), 403, 'Dieser Link ist abgelaufen oder ungültig. Bitte die Administration um einen neuen.');
        abort_if($user->istRevision() || $user->gesperrt_am !== null, 403, 'Dieser Zugang ist gesperrt.');
        abort_unless(hash_equals($user->einladungsMarke(), (string) $request->query('marke')), 403, 'Dieser Link wurde schon verwendet. Melde dich mit deinem Passwort an.');
    }
}
