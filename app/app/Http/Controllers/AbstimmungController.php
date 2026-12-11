<?php

namespace App\Http\Controllers;

use App\Models\Abstimmung;
use App\Models\AbstimmungFrage;
use App\Models\Sitzung;
use App\Services\Abstimmungen\Abstimmungen;
use App\Services\Sitzungen\Einladung;
use App\Services\Versand\Versand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Preparing, starting and closing a vote by personal link, and its result. */
class AbstimmungController extends Controller
{
    public function __construct(private Abstimmungen $abstimmungen) {}

    public function create(Sitzung $sitzung): Response
    {
        // Closes when the meeting starts at the latest, so nobody votes twice on the same question.
        $frist = $sitzung->beginn->copy()->subDay()->setTime(23, 59);

        return Inertia::render('abstimmungen/form', [
            'sitzung' => $this->sitzung($sitzung),
            'abstimmung' => ['titel' => '', 'datum' => $frist->isFuture() ? $frist->toDateString() : '', 'zeit' => '23:59', 'fragen' => [['text' => '', 'erlaeuterung' => '']], 'status' => 'entwurf'],
        ]);
    }

    public function store(Request $request, Sitzung $sitzung): RedirectResponse
    {
        $a = DB::transaction(function () use ($request, $sitzung) {
            $d = $this->validiere($request, $sitzung);
            $a = Abstimmung::create(['sitzung_id' => $sitzung->id, 'titel' => $d['titel'], 'frist' => $d['frist']]);
            $this->fragenSpeichern($a, $d['fragen']);

            return $a;
        });

        return to_route('abstimmungen.show', $a)->with('status', 'Abstimmung gespeichert. Starte sie, wenn die Fragen stimmen.');
    }

    public function show(Abstimmung $abstimmung): Response
    {
        $abstimmung->load(['fragen', 'sitzung']);
        $status = $abstimmung->status();

        return Inertia::render('abstimmungen/form', [
            'sitzung' => $this->sitzung($abstimmung->sitzung),
            'abstimmung' => [
                'id' => $abstimmung->id,
                'titel' => $abstimmung->titel,
                'datum' => $abstimmung->frist->toDateString(),
                'zeit' => $abstimmung->frist->format('H:i'),
                'fragen' => $abstimmung->fragen->map(fn (AbstimmungFrage $f) => ['text' => $f->text, 'erlaeuterung' => (string) $f->erlaeuterung])->values(),
                'status' => $status,
                'frist_text' => Einladung::datum($abstimmung->frist).', '.$abstimmung->frist->format('H:i'),
            ],
            'stimmberechtigt' => $abstimmung->sitzung->teilnahmen()->where('stimmberechtigt', true)->count(),
            'beteiligung' => $status === 'entwurf' ? null : Abstimmungen::beteiligung($abstimmung),
            // The result stays hidden while the vote runs, so it cannot sway those still to vote.
            'ergebnis' => $status === 'beendet' ? Abstimmungen::ergebnis($abstimmung) : null,
        ]);
    }

    public function update(Request $request, Abstimmung $abstimmung): RedirectResponse
    {
        if ($abstimmung->gestartet_am) {
            return back()->with('fehler', 'Eine gestartete Abstimmung lässt sich nicht mehr ändern.');
        }
        DB::transaction(function () use ($request, $abstimmung) {
            $d = $this->validiere($request, $abstimmung->sitzung);
            $abstimmung->update(['titel' => $d['titel'], 'frist' => $d['frist']]);
            $this->fragenSpeichern($abstimmung, $d['fragen']);
        });

        return back()->with('status', 'Abstimmung gespeichert.');
    }

    public function destroy(Abstimmung $abstimmung): RedirectResponse
    {
        if ($abstimmung->gestartet_am) {
            return back()->with('fehler', 'Eine gestartete Abstimmung bleibt erhalten.');
        }
        $sitzung = $abstimmung->sitzung_id;
        $abstimmung->delete();

        return to_route('sitzungen.show', $sitzung)->with('status', 'Abstimmung gelöscht.');
    }

    public function starten(Abstimmung $abstimmung, Versand $versand): RedirectResponse
    {
        $fehler = match (true) {
            $abstimmung->gestartet_am !== null => 'Die Abstimmung läuft bereits.',
            $abstimmung->frist->isPast() => 'Die Frist ist schon vorbei. Setze eine neue.',
            $abstimmung->fragen()->doesntExist() => 'Die Abstimmung hat noch keine Fragen.',
            $abstimmung->sitzung->teilnahmen()->where('stimmberechtigt', true)->doesntExist() => 'Auf der Liste der Sitzung ist noch niemand mit Stimmrecht.',
            default => null,
        };
        if ($fehler) {
            return back()->with('fehler', $fehler);
        }
        $zahl = $this->abstimmungen->starten($abstimmung, $versand);

        return back()->with('status', 'Abstimmung gestartet. '.VersandController::zusammenfassung($zahl, 'Links'));
    }

    public function beenden(Abstimmung $abstimmung): RedirectResponse
    {
        if ($abstimmung->status() !== 'offen') {
            return back()->with('fehler', 'Die Abstimmung läuft nicht.');
        }
        $abstimmung->update(['beendet_am' => now()]);

        return back()->with('status', 'Abstimmung beendet.');
    }

    private function sitzung(Sitzung $s): array
    {
        return ['id' => $s->id, 'titel' => $s->titel, 'wann' => Einladung::datum($s->beginn).', '.$s->beginn->format('H:i')];
    }

    private function validiere(Request $request, Sitzung $s): array
    {
        $d = $request->validate([
            'titel' => ['required', 'string', 'max:150'],
            'datum' => ['required', 'date_format:Y-m-d'],
            'zeit' => ['required', 'date_format:H:i'],
            'fragen' => ['required', 'array', 'min:1', 'max:20'],
            'fragen.*.text' => ['required', 'string', 'max:300'],
            'fragen.*.erlaeuterung' => ['nullable', 'string', 'max:2000'],
        ], [
            'titel.required' => 'Gib der Abstimmung einen Titel.',
            'datum.required' => 'Gib an, bis wann abgestimmt werden kann.',
            'fragen.required' => 'Die Abstimmung braucht mindestens eine Frage.',
            'fragen.*.text.required' => 'Jede Frage braucht einen Text. Leere bitte entfernen.',
        ]);
        $frist = Carbon::createFromFormat('Y-m-d H:i', $d['datum'].' '.$d['zeit']);
        if ($frist->gt($s->beginn)) {
            throw ValidationException::withMessages(['datum' => 'Die Abstimmung muss spätestens bei Sitzungsbeginn enden. Sonst könnte jemand online und vor Ort abstimmen.']);
        }
        if ($frist->isPast()) {
            throw ValidationException::withMessages(['datum' => 'Die Frist liegt in der Vergangenheit.']);
        }

        return ['titel' => $d['titel'], 'frist' => $frist, 'fragen' => $d['fragen']];
    }

    private function fragenSpeichern(Abstimmung $a, array $fragen): void
    {
        $a->fragen()->delete();
        foreach (array_values($fragen) as $i => $f) {
            AbstimmungFrage::create(['abstimmung_id' => $a->id, 'position' => $i + 1, 'text' => $f['text'], 'erlaeuterung' => filled($f['erlaeuterung'] ?? null) ? $f['erlaeuterung'] : null]);
        }
    }
}
