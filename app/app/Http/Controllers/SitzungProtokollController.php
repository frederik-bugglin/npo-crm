<?php

namespace App\Http\Controllers;

use App\Models\Abstimmung;
use App\Models\Organisation;
use App\Models\Sitzung;
use App\Models\SitzungEintrag;
use App\Models\Traktandum;
use App\Services\Abstimmungen\Abstimmungen;
use App\Services\Dokument;
use App\Services\Sitzungen\Einladung;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Minutes of a meeting with decisions, elections and open tasks, and the list of open tasks. */
class SitzungProtokollController extends Controller
{
    public function show(Sitzung $sitzung): Response
    {
        return Inertia::render('sitzungen/protokoll', [
            ...$this->daten($sitzung),
            'arten' => SitzungEintrag::ARTEN,
            'ergebnisse' => SitzungEintrag::ERGEBNISSE,
        ]);
    }

    public function kopf(Request $request, Sitzung $sitzung): RedirectResponse
    {
        abort_if($sitzung->protokoll_abgeschlossen_am !== null, 409, 'Das Protokoll ist abgeschlossen.');
        $sitzung->update($request->validate(['vorsitz' => ['nullable', 'string', 'max:150'], 'protokoll_fuehrung' => ['nullable', 'string', 'max:150']]));

        return back()->with('status', 'Gespeichert.');
    }

    public function eintragSpeichern(Request $request, Sitzung $sitzung): RedirectResponse
    {
        if ($sitzung->protokoll_abgeschlossen_am) {
            return back()->with('fehler', 'Das Protokoll ist abgeschlossen. Öffne es wieder, um etwas zu ändern.');
        }
        $d = $request->validate([
            'traktandum_id' => ['nullable', 'integer', Rule::exists('traktanden', 'id')->where('sitzung_id', $sitzung->id)],
            'art' => ['required', Rule::in(array_keys(SitzungEintrag::ARTEN))],
            'text' => ['required', 'string', 'max:5000'],
            'ergebnis' => ['nullable', 'required_if:art,beschluss', Rule::in(array_keys(SitzungEintrag::ERGEBNISSE))],
            'ja' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'nein' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'enthaltung' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'person' => ['nullable', 'required_if:art,wahl', 'string', 'max:150'],
            'faellig_am' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'text.required' => 'Schreib etwas in den Text.',
            'ergebnis.required_if' => 'Wähle, ob der Antrag angenommen oder abgelehnt wurde.',
            'person.required_if' => 'Gib an, wer gewählt wurde.',
        ]);
        $art = $d['art'];
        SitzungEintrag::create([
            'sitzung_id' => $sitzung->id,
            'traktandum_id' => $d['traktandum_id'] ?? null,
            'art' => $art,
            'text' => $d['text'],
            'ergebnis' => $art === 'beschluss' ? $d['ergebnis'] : null,
            'ja' => in_array($art, ['beschluss', 'wahl'], true) ? ($d['ja'] ?? null) : null,
            'nein' => $art === 'beschluss' ? ($d['nein'] ?? null) : null,
            'enthaltung' => $art === 'beschluss' ? ($d['enthaltung'] ?? null) : null,
            'person' => in_array($art, ['wahl', 'pendenz'], true) ? ($d['person'] ?? null) : null,
            'faellig_am' => $art === 'pendenz' ? ($d['faellig_am'] ?? null) : null,
        ]);

        return back()->with('status', SitzungEintrag::ARTEN[$art].' festgehalten.');
    }

    public function eintragEntfernen(SitzungEintrag $eintrag): RedirectResponse
    {
        if ($eintrag->sitzung->protokoll_abgeschlossen_am) {
            return back()->with('fehler', 'Das Protokoll ist abgeschlossen. Öffne es wieder, um etwas zu ändern.');
        }
        $eintrag->delete();

        return back()->with('status', 'Eintrag entfernt.');
    }

    /** Open tasks can be ticked off also after the minutes are closed: that is their whole point. */
    public function erledigt(Request $request, SitzungEintrag $eintrag): RedirectResponse
    {
        abort_unless($eintrag->art === 'pendenz', 404);
        $eintrag->update(['erledigt_am' => $request->boolean('erledigt') ? now() : null]);

        return back();
    }

    public function abschliessen(Sitzung $sitzung): RedirectResponse
    {
        $sitzung->update(['protokoll_abgeschlossen_am' => now()]);

        return back()->with('status', 'Protokoll abgeschlossen.');
    }

    public function oeffnen(Sitzung $sitzung): RedirectResponse
    {
        $sitzung->update(['protokoll_abgeschlossen_am' => null]);

        return back()->with('status', 'Protokoll wieder offen.');
    }

    public function pdf(Sitzung $sitzung, Dokument $dokument): HttpResponse
    {
        $titel = "Protokoll {$sitzung->titel}";
        $pdf = $dokument->seite(Organisation::aktuelle(), 'pdf.protokoll', ['titel' => $titel, ...$this->daten($sitzung)]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.str($titel)->slug().'.pdf"']);
    }

    /** Open tasks of all meetings, oldest due date first. */
    public function pendenzen(): Response
    {
        return Inertia::render('sitzungen/pendenzen', [
            'pendenzen' => SitzungEintrag::where('art', 'pendenz')->with('sitzung')
                ->orderByRaw('erledigt_am IS NOT NULL')->orderByRaw('faellig_am IS NULL')->orderBy('faellig_am')->orderBy('id')
                ->get()->filter(fn (SitzungEintrag $e) => ! $e->erledigt_am || $e->erledigt_am->gt(now()->subDays(30)))
                ->values()->map(fn (SitzungEintrag $e) => $this->eintrag($e) + ['sitzung' => ['id' => $e->sitzung_id, 'titel' => $e->sitzung->titel]]),
        ]);
    }

    private function daten(Sitzung $s): array
    {
        $s->load(['traktanden', 'eintraege']);
        $nachTraktandum = $s->eintraege->groupBy(fn (SitzungEintrag $e) => (string) $e->traktandum_id);
        $abschnitte = $s->traktanden->values()->map(fn (Traktandum $t, int $i) => [
            'id' => $t->id,
            'titel' => ($i + 1).'. '.$t->titel,
            'eintraege' => ($nachTraktandum->get((string) $t->id) ?? collect())->map(fn ($e) => $this->eintrag($e))->values(),
        ]);
        $ohne = $nachTraktandum->get('') ?? collect();
        if ($ohne->isNotEmpty() || $abschnitte->isEmpty()) {
            $abschnitte->push(['id' => null, 'titel' => 'Ohne Traktandum', 'eintraege' => $ohne->map(fn ($e) => $this->eintrag($e))->values()]);
        }

        return [
            'sitzung' => [
                'id' => $s->id,
                'titel' => $s->titel,
                'art' => Sitzung::ARTEN[$s->art] ?? $s->art,
                'wann' => Einladung::datum($s->beginn).', '.$s->beginn->format('H:i'),
                'ort' => $s->ort,
                'vorsitz' => (string) $s->vorsitz,
                'protokoll_fuehrung' => (string) $s->protokoll_fuehrung,
                'abgeschlossen' => $s->protokoll_abgeschlossen_am?->format('d.m.Y'),
            ],
            'praesenz' => Einladung::praesenz($s),
            'abschnitte' => $abschnitte->values(),
            'abstimmungen' => Abstimmung::where('sitzung_id', $s->id)->whereNotNull('gestartet_am')->with('fragen')->get()
                ->filter(fn (Abstimmung $a) => $a->status() === 'beendet')->values()
                ->map(fn (Abstimmung $a) => ['titel' => $a->titel, 'beteiligung' => Abstimmungen::beteiligung($a), 'ergebnis' => Abstimmungen::ergebnis($a)]),
        ];
    }

    private function eintrag(SitzungEintrag $e): array
    {
        return [
            'id' => $e->id,
            'art' => $e->art,
            'art_text' => SitzungEintrag::ARTEN[$e->art] ?? $e->art,
            'text' => $e->text,
            'ergebnis' => $e->ergebnis ? SitzungEintrag::ERGEBNISSE[$e->ergebnis] : null,
            'stimmen' => $this->stimmen($e),
            'person' => $e->person,
            'faellig' => $e->faellig_am?->format('d.m.Y'),
            'erledigt' => $e->erledigt_am !== null,
        ];
    }

    private function stimmen(SitzungEintrag $e): ?string
    {
        if ($e->art === 'wahl') {
            return $e->ja !== null ? "{$e->ja} Stimmen" : null;
        }
        $teile = array_filter(['Ja' => $e->ja, 'Nein' => $e->nein, 'Enthaltung' => $e->enthaltung], fn ($n) => $n !== null);

        return $teile ? collect($teile)->map(fn ($n, $k) => "{$k} {$n}")->implode(' · ') : null;
    }
}
