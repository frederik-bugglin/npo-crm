<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Verdankung;
use App\Services\Dokument;
use App\Services\Verdankungen\Verdankungen;
use App\Services\Versand\Versand;
use App\Support\Betrag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Open thank-yous grouped by how to thank, plus the latest ones done. */
class VerdankungController extends Controller
{
    public function __construct(private Verdankungen $verdankungen) {}

    public function index(): Response
    {
        $o = Organisation::aktuelle();
        $offen = $this->verdankungen->offen($o);

        return Inertia::render('verdankungen/index', [
            'gruppen' => collect(Verdankungen::GRUPPEN)->map(fn ($titel, $key) => [
                'key' => $key,
                'titel' => $titel,
                'eintraege' => $offen->where('gruppe', $key)->values()->map(fn ($z) => [
                    'kontakt_id' => $z['kontakt']->id,
                    'name' => $z['kontakt']->listenname(),
                    'betrag' => Betrag::formatiere($z['betrag_rappen']),
                    'anzahl' => $z['spenden']->count(),
                    'letzte' => $z['spenden']->last()->datum->format('Y-m-d'),
                    'zwecke' => $z['spenden']->pluck('zweck')->filter()->unique()->values(),
                    'erste' => $z['erste'],
                    'kanal' => $z['kontakt']->istPerMailErreichbar() ? 'E-Mail' : ($z['kontakt']->hatPostadresse() && ! $z['kontakt']->keine_post ? 'Post' : null),
                ]),
            ])->values(),
            'zuletzt' => Verdankung::with('kontakt')->latest()->limit(10)->get()->map(fn (Verdankung $v) => [
                'id' => $v->id,
                'kontakt_id' => $v->kontakt_id,
                'name' => $v->kontakt->listenname(),
                'art' => Verdankung::ARTEN[$v->art],
                'betrag' => Betrag::formatiere($v->betrag_rappen),
                'datum' => $v->created_at->format('Y-m-d'),
                'notiz' => $v->notiz,
            ]),
            'schwellen' => [
                'ab' => $o->dank_ab_rappen ? Betrag::formatiere($o->dank_ab_rappen) : null,
                'persoenlich' => $o->dank_persoenlich_ab_rappen !== null ? Betrag::formatiere($o->dank_persoenlich_ab_rappen) : null,
            ],
            'wartend' => $this->verdankungen->wartend(),
            'darfEinstellen' => request()->user()->can('verwalten'),
        ]);
    }

    public function versenden(Request $request, Versand $versand): RedirectResponse
    {
        $ids = $this->kontaktIds($request);
        $zahl = $this->verdankungen->briefeVorbereiten($versand, $ids);

        return back()->with('status', VersandController::zusammenfassung($zahl, 'Dankesbriefe'));
    }

    public function persoenlich(Request $request, Kontakt $kontakt): RedirectResponse
    {
        $notiz = $request->validate(['notiz' => ['nullable', 'string', 'max:500']])['notiz'] ?? null;
        $v = $this->verdankungen->persoenlichVerdankt($kontakt, $notiz);

        return back()->with('status', $v ? "{$kontakt->anzeigename()}: persönlich verdankt." : 'Keine offenen Spenden mehr.');
    }

    public function keinDank(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'kontakte' => ['required_without:gruppe', 'array'],
            'kontakte.*' => ['integer'],
            'gruppe' => ['nullable', Rule::in(array_keys(Verdankungen::GRUPPEN))],
        ]);
        $ids = isset($daten['gruppe'])
            ? $this->verdankungen->offen()->where('gruppe', $daten['gruppe'])->map(fn ($z) => $z['kontakt']->id)->all()
            : Kontakt::whereIn('id', $daten['kontakte'])->pluck('id')->all();
        $anzahl = $this->verdankungen->keinDank($ids);

        return back()->with('status', "{$anzahl} Spenden als «kein Dank nötig» markiert.");
    }

    public function vorschau(Kontakt $kontakt, Dokument $dokument): HttpResponse
    {
        $entwurf = $this->verdankungen->entwurf($kontakt);
        abort_if(! $entwurf, 404);
        $o = Organisation::aktuelle();

        return response($dokument->briefe($o, [$this->verdankungen->brief($entwurf, $o)]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="dankesbrief-vorschau.pdf"',
        ]);
    }

    /** Selected donors; ids from other organisations drop out through the tenant scope. */
    private function kontaktIds(Request $request): ?array
    {
        $ids = $request->validate(['kontakte' => ['nullable', 'array'], 'kontakte.*' => ['integer']])['kontakte'] ?? null;

        return $ids === null ? null : Kontakt::whereIn('id', $ids)->pluck('id')->all();
    }
}
