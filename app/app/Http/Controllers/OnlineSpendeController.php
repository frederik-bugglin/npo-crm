<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\OnlineSpende;
use App\Services\OnlineSpenden\OnlineSpenden;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Online donations from payment providers: import, review list and decision per donation. */
class OnlineSpendeController extends Controller
{
    public function __construct(private OnlineSpenden $online) {}

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), OnlineSpende::STATUS) ? $request->query('status') : 'vorgeschlagen';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $q = trim((string) $request->query('q'));

        $spenden = OnlineSpende::query()
            ->where('status', $status)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('nachname', 'like', "%{$q}%")->orWhere('vorname', 'like', "%{$q}%")
                ->orWhere('firma', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('transaktions_id', 'like', "%{$q}%")))
            ->with('kontakt')
            ->orderBy('datum', $dir)->orderBy('id', $dir)
            ->paginate($proSeite)->withQueryString()
            ->through(fn (OnlineSpende $s) => [
                'id' => $s->id,
                'datum' => $s->datum->format('Y-m-d'),
                'betrag' => Betrag::formatiere($s->betrag_rappen),
                'spender' => $s->spenderName(),
                'anbieter' => OnlineSpende::ANBIETER[$s->anbieter],
                'kontakt' => $s->kontakt?->anzeigename(),
                'hinweis' => $s->hinweis,
            ]);

        return Inertia::render('online/index', [
            'spenden' => $spenden,
            'filter' => ['q' => $q, 'status' => $status, 'sort' => 'datum', 'dir' => $dir, 'pro_seite' => $proSeite],
            'optionen' => ['status' => OnlineSpende::STATUS, 'anbieter' => OnlineSpende::ANBIETER],
            'anzahlPruefen' => OnlineSpende::pruefliste()->count(),
            'anzahlNeu' => OnlineSpende::pruefliste()->whereNull('kontakt_id')->where('hinweis', 'Neue Spenderin oder neuer Spender.')->count(),
            'auszahlungen' => $this->online->offeneAuszahlungen()->values()->map(fn ($a) => $this->auszahlung($a)),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'anbieter' => ['required', Rule::in(array_keys(OnlineSpende::ANBIETER))],
            'datei' => ['required', 'file', 'max:10240'],
        ], ['datei.required' => 'Wähle die Exportdatei des Anbieters aus.', 'anbieter.required' => 'Wähle den Anbieter.']);
        try {
            $zahl = $this->online->importiere($request->file('datei')->getRealPath(), $daten['anbieter']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['datei' => $e->getMessage()]);
        }
        $teile = ["{$zahl['neu']} neue Spenden"];
        foreach (['automatisch' => 'automatisch zugeordnet', 'bekannt' => 'schon importiert', 'erstattet' => 'als erstattet storniert', 'uebersprungen' => 'übersprungen (nicht bezahlt)'] as $k => $text) {
            if ($zahl[$k]) {
                $teile[] = "{$zahl[$k]} {$text}";
            }
        }
        $antwort = to_route('online.index')->with('status', 'Export eingelesen: '.implode(', ', $teile).'.');

        return $zahl['fehler'] ? $antwort->with('fehler', implode(' ', array_slice($zahl['fehler'], 0, 5)).(count($zahl['fehler']) > 5 ? ' Weitere Zeilen mit Fehlern.' : '')) : $antwort;
    }

    public function show(OnlineSpende $spende): Response
    {
        $spende->load(['kontakt', 'bankbuchung', 'spende']);

        return Inertia::render('online/show', [
            'spende' => [
                'id' => $spende->id,
                'status' => $spende->status,
                'status_text' => OnlineSpende::STATUS[$spende->status],
                'anbieter' => OnlineSpende::ANBIETER[$spende->anbieter],
                'transaktions_id' => $spende->transaktions_id,
                'datum' => $spende->datum->format('Y-m-d'),
                'betrag' => Betrag::formatiere($spende->betrag_rappen),
                'waehrung' => $spende->waehrung,
                'gebuehr' => $spende->gebuehr_rappen !== null ? Betrag::formatiere($spende->gebuehr_rappen) : null,
                'zahlart' => $spende->zahlart,
                'zweck' => $spende->zweck,
                'spender' => $spende->spenderName(),
                'email' => $spende->email,
                'adresse' => collect([$spende->strasse, trim(($spende->plz ?? '').' '.($spende->ort ?? '')), $spende->land])->filter()->implode(', ') ?: null,
                'hinweis' => $spende->hinweis,
                'kontakt' => $spende->kontakt ? ['id' => $spende->kontakt->id, 'name' => $spende->kontakt->anzeigename()] : null,
                'bankbuchung' => $spende->bankbuchung ? ['id' => $spende->bankbuchung->id, 'text' => 'Gutschrift vom '.$spende->bankbuchung->valuta->format('d.m.Y').', CHF '.Betrag::formatiere($spende->bankbuchung->betrag_rappen)] : null,
                'kann_anlegen' => filled($spende->nachname) || filled($spende->firma),
            ],
        ]);
    }

    public function bestaetigen(Request $request, OnlineSpende $spende): RedirectResponse
    {
        $daten = $request->validate(
            ['kontakt_id' => ['required', 'integer', Rule::exists('kontakte', 'id')->where('organisation_id', $spende->organisation_id)]],
            ['kontakt_id.required' => 'Wähle einen Kontakt.'],
        );

        return $this->entscheide(fn () => $this->online->bestaetige($spende, Kontakt::findOrFail($daten['kontakt_id'])), 'Spende zugeordnet.');
    }

    public function kontaktAnlegen(OnlineSpende $spende): RedirectResponse
    {
        abort_if(blank($spende->nachname) && blank($spende->firma), 422);

        return $this->entscheide(fn () => $this->online->kontaktAnlegen($spende), 'Kontakt angelegt und Spende zugeordnet.');
    }

    public function ignorieren(OnlineSpende $spende): RedirectResponse
    {
        return $this->entscheide(fn () => $this->online->ignoriere($spende), 'Als «keine Spende» abgelegt.');
    }

    public function alleNeuenAnlegen(): RedirectResponse
    {
        $zahl = $this->online->alleNeuenAnlegen();

        return to_route('online.index')->with('status', $zahl === 0 ? 'Keine neuen Spender anzulegen.' : "{$zahl} Spenden neuen Kontakten zugeordnet. Prüfe die neuen Kontakte bei Gelegenheit.");
    }

    private function entscheide(callable $schritt, string $meldung): RedirectResponse
    {
        try {
            $schritt();
        } catch (RuntimeException $e) {
            return back()->with('fehler', $e->getMessage());
        }
        $naechste = OnlineSpende::pruefliste()->orderBy('datum')->orderBy('id')->first();

        return $naechste
            ? to_route('online.show', $naechste)->with('status', $meldung.' Weiter mit der nächsten Spende.')
            : to_route('online.index')->with('status', $meldung.' Die Prüfliste ist leer.');
    }

    /** @return array<string, mixed> */
    public static function auszahlung(array $a): array
    {
        return [
            'gruppe' => $a['gruppe'],
            'text' => OnlineSpende::ANBIETER[$a['anbieter']].($a['auszahlung'] ? " {$a['auszahlung']}" : ' (Import)').", {$a['anzahl']} Spenden bis ".now()->parse($a['bis'])->format('d.m.Y'),
            'brutto' => Betrag::formatiere($a['brutto']),
            'netto' => $a['gebuehr_bekannt'] ? Betrag::formatiere($a['netto']) : null,
        ];
    }
}
