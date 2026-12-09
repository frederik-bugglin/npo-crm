<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Kostenstelle;
use App\Models\Organisation;
use App\Models\Spende;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Donations: the list in the books (also for auditors) and those entered by hand on a contact
 * (cash, cheque, earlier years). Bank donations come from the import.
 */
class SpendeController extends Controller
{
    public function index(Request $request): Response
    {
        $sort = in_array($request->query('sort'), ['datum', 'betrag'], true) ? $request->query('sort') : 'datum';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $jahre = Spende::query()->pluck('datum')->map(fn ($d) => (string) $d->year)->unique()->sortDesc()->values();
        $jahr = $jahre->contains($request->query('jahr')) ? $request->query('jahr') : '';
        $ks = (string) $request->query('kostenstelle', '');

        $abfrage = Spende::query()
            ->when($jahr !== '', fn ($q) => $q->whereYear('datum', (int) $jahr))
            ->when($ks === 'ohne', fn ($q) => $q->whereNull('kostenstelle_id'))
            ->when($ks !== '' && $ks !== 'ohne', fn ($q) => $q->where('kostenstelle_id', (int) $ks))
            ->when($request->query('zahlungsart'), fn ($q, $a) => $q->where('zahlungsart', $a))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('zweck', 'like', "%{$s}%")
                ->orWhereHas('kontakt', fn ($k) => $k->suche($s))));
        $summe = (clone $abfrage)->gueltig()->sum('betrag_rappen');

        $alle = Kostenstelle::all();
        $spenden = $abfrage->with(['kontakt', 'kostenstelle'])
            ->orderBy($sort === 'betrag' ? 'betrag_rappen' : 'datum', $dir)->orderBy('id', $dir)
            ->paginate($proSeite)->withQueryString()
            ->through(fn (Spende $s) => [
                'id' => $s->id,
                'datum' => $s->datum->format('Y-m-d'),
                'kontakt_id' => $s->kontakt_id,
                'name' => $s->kontakt?->listenname() ?? 'Ohne Kontakt',
                'betrag' => Betrag::formatiere($s->betrag_rappen),
                'art' => Spende::ZAHLUNGSARTEN[$s->zahlungsart] ?? $s->zahlungsart,
                'zweck' => $s->zweck,
                'kostenstelle' => $s->kostenstelle_id ? (string) $s->kostenstelle_id : '',
                'kostenstelle_name' => $s->kostenstelle?->bezeichnung(),
                // Without an assignment the booking follows the purpose; show where that leads.
                'aus_zweck' => $s->kostenstelle_id ? null : Kostenstelle::ausZweck($s->zweck, $s->datum, $alle)?->bezeichnung(),
                'storniert' => $s->storniert_am !== null,
            ]);

        return Inertia::render('buchhaltung/spenden', [
            'spenden' => $spenden,
            'summe' => Betrag::formatiere((int) $summe),
            'filter' => [
                'q' => $request->query('q', ''), 'jahr' => $jahr, 'kostenstelle' => $ks,
                'zahlungsart' => (string) $request->query('zahlungsart', ''), 'sort' => $sort, 'dir' => $dir, 'pro_seite' => $proSeite,
            ],
            'optionen' => [
                'jahre' => $jahre->mapWithKeys(fn ($j) => [$j => $j]),
                // + keeps the numeric ids as keys, a spread would renumber them.
                'kostenstellen' => ['ohne' => 'Nicht zugewiesen'] + $this->kostenstellen(false),
                'zuweisbar' => $this->kostenstellen(true),
                'zahlungsarten' => Spende::ZAHLUNGSARTEN,
            ],
            'darfZuweisen' => (bool) $request->user()?->darfBearbeiten(),
            'mitKontaktLink' => ! $request->user()?->istRevision(),
        ]);
    }

    /** Assigns a cost centre to any donation, also to one from the bank or a provider. */
    public function kostenstelle(Request $request, Spende $spende): RedirectResponse
    {
        $spende->update(['kostenstelle_id' => $this->kostenstelleAusAnfrage($request)]);

        return back()->with('status', $spende->kostenstelle_id ? 'Kostenstelle zugewiesen, die Buchung ist angepasst.' : 'Kostenstelle entfernt, die Buchung ist angepasst.');
    }

    public function store(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $kontakt->spenden()->create([...$this->validiere($request), 'herkunft' => 'manuell']);

        return back()->with('status', 'Spende erfasst.');
    }

    public function update(Request $request, Spende $spende): RedirectResponse
    {
        abort_if($spende->herkunft === 'bank', 403);
        $spende->update($this->validiere($request));

        return back()->with('status', 'Spende gespeichert.');
    }

    public function destroy(Spende $spende): RedirectResponse
    {
        if ($spende->herkunft === 'bank') {
            return back()->with('fehler', 'Diese Spende stammt aus dem Kontoauszug. Hebe die Zuordnung bei der Zahlung auf.');
        }
        $spende->delete();

        return back()->with('status', 'Spende entfernt.');
    }

    private function validiere(Request $request): array
    {
        $daten = $request->validate([
            'betrag' => ['required', 'string', 'max:20'],
            'datum' => ['required', 'date', 'before_or_equal:today'],
            'zahlungsart' => ['required', Rule::in(array_keys(Spende::ZAHLUNGSARTEN))],
            'zweck' => ['nullable', 'string', 'max:100'],
            'vermerk' => ['nullable', 'string', 'max:255'],
        ], ['datum.before_or_equal' => 'Das Datum darf nicht in der Zukunft liegen.']);
        $daten['kostenstelle_id'] = $this->kostenstelleAusAnfrage($request);
        $daten['kasse_id'] = $daten['zahlungsart'] === 'bar' ? self::kasseAusAnfrage($request) : null;
        unset($daten['kostenstelle']);
        $rappen = Betrag::lies($daten['betrag']);
        if (! $rappen || $rappen <= 0) {
            throw ValidationException::withMessages(['betrag' => 'Gib einen Betrag über 0 ein, z.B. 50 oder 50.00.']);
        }
        unset($daten['betrag']);

        return [...$daten, 'betrag_rappen' => $rappen];
    }

    /** The cash box a cash payment goes into; empty means the main cash box. */
    public static function kasseAusAnfrage(Request $request): ?int
    {
        $request->validate(['kasse' => ['nullable', 'integer',
            Rule::exists('kassen', 'id')->where('organisation_id', Organisation::aktuelleId())->where('aktiv', true)]],
            ['kasse.exists' => 'Bitte eine Kasse aus der Liste wählen.']);

        return $request->integer('kasse') ?: null;
    }

    private function kostenstelleAusAnfrage(Request $request): ?int
    {
        $request->validate(['kostenstelle' => ['nullable', 'integer',
            Rule::exists('kostenstellen', 'id')->where('organisation_id', Organisation::aktuelleId())->where('aktiv', true)]],
            ['kostenstelle.exists' => 'Bitte eine Kostenstelle aus der Liste wählen.']);

        return $request->integer('kostenstelle') ?: null;
    }

    /** @return array<string, string> active cost centres, or all of them for filtering */
    private function kostenstellen(bool $nurAktive): array
    {
        return Kostenstelle::when($nurAktive, fn ($q) => $q->where('aktiv', true))->orderBy('nummer')->orderBy('name')->get()
            ->mapWithKeys(fn (Kostenstelle $k) => [(string) $k->id => $k->bezeichnung()])->all();
    }
}
