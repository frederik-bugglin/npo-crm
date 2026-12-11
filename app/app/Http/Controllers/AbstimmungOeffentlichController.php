<?php

namespace App\Http\Controllers;

use App\Models\AbstimmungFrage;
use App\Models\AbstimmungZugang;
use App\Services\Abstimmungen\Abstimmungen;
use App\Services\Sitzungen\Einladung;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public page where a member votes with their personal link, without an account. */
class AbstimmungOeffentlichController extends Controller
{
    public function __construct(private Abstimmungen $abstimmungen) {}

    public function show(string $token): Response
    {
        $z = AbstimmungZugang::finde($token);
        if (! $z || $z->abstimmung->status() === 'entwurf') {
            return Inertia::render('abstimmungen/ungueltig');
        }
        $a = $z->abstimmung;

        return Inertia::render('abstimmungen/oeffentlich', [
            'organisation' => $z->organisation->only(['name', 'email', 'telefon']),
            'titel' => $a->titel,
            'sitzung' => $a->sitzung->titel,
            'frist' => Einladung::datum($a->frist).', '.$a->frist->format('H:i'),
            'stand' => match (true) {
                $z->abgestimmt_am !== null => 'abgestimmt',
                $a->status() === 'beendet' => 'beendet',
                default => 'offen',
            },
            'fragen' => $a->fragen->map(fn (AbstimmungFrage $f) => ['id' => $f->id, 'text' => $f->text, 'erlaeuterung' => $f->erlaeuterung])->values(),
            'antworten' => AbstimmungFrage::ANTWORTEN,
        ]);
    }

    public function abstimmen(Request $request, string $token): RedirectResponse
    {
        $z = AbstimmungZugang::finde($token);
        abort_if(! $z || $z->abstimmung->status() !== 'offen', 404);
        $fragen = $z->abstimmung->fragen;
        $regeln = $fragen->mapWithKeys(fn (AbstimmungFrage $f) => ["antworten.{$f->id}" => ['required', Rule::in(array_keys(AbstimmungFrage::ANTWORTEN))]])->all();
        $nachrichten = $fragen->mapWithKeys(fn (AbstimmungFrage $f) => ["antworten.{$f->id}.required" => "Bitte beantworte «{$f->text}». Wer sich nicht festlegen will, wählt Enthaltung."])->all();
        $antworten = $request->validate($regeln, $nachrichten)['antworten'];

        if (! $this->abstimmungen->abstimmen($z, $antworten)) {
            return back()->with('fehler', 'Mit diesem Link wurde bereits abgestimmt.');
        }

        return redirect('/a/'.$token)->with('status', 'Danke, deine Stimme ist gezählt.');
    }
}
