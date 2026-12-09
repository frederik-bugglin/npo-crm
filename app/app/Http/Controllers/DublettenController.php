<?php

namespace App\Http\Controllers;

use App\Models\Anrede;
use App\Models\Kontakt;
use App\Services\KontaktZusammenfuehrung;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DublettenController extends Controller
{
    public function index(KontaktZusammenfuehrung $dienst): Response
    {
        $paare = $dienst->moeglicheDubletten()->map(fn ($p) => [
            'a' => ['id' => $p['a']->id, 'name' => $p['a']->listenname(), 'ort' => $p['a']->ort, 'email' => $p['a']->email],
            'b' => ['id' => $p['b']->id, 'name' => $p['b']->listenname(), 'ort' => $p['b']->ort, 'email' => $p['b']->email],
            'grund' => $p['grund'],
        ]);

        return Inertia::render('kontakte/dubletten', ['paare' => $paare]);
    }

    public function vergleich(Kontakt $kontakt, Kontakt $dublette): Response
    {
        abort_if($kontakt->is($dublette), 404);
        // Values as people read them (Frau, Schweiz), not as stored (frau, CH).
        $lesbar = fn (Kontakt $k) => [
            'typ' => Kontakt::TYPEN[$k->typ] ?? $k->typ,
            'anrede' => Anrede::optionen()[$k->anrede] ?? $k->anrede,
            'land' => Kontakt::LAENDER[$k->land] ?? $k->land,
            'sprache' => Kontakt::SPRACHEN[$k->sprache] ?? $k->sprache,
            'geburtsdatum' => $k->geburtsdatum?->format('d.m.Y'),
        ];
        $zeige = fn (Kontakt $k) => [
            ...$k->only(Kontakt::FELDER),
            ...$lesbar($k),
            'id' => $k->id,
            'name' => $k->anzeigename(),
            'anzahl' => [
                'Mitgliedschaften' => $k->mitgliedschaften()->count(),
                'Bankverbindungen' => $k->bankverbindungen()->count(),
            ],
        ];

        return Inertia::render('kontakte/zusammenfuehren', [
            'bleibt' => $zeige($kontakt),
            'dublette' => $zeige($dublette),
            'felder' => [
                'typ' => 'Art', 'anrede' => 'Anrede', 'titel' => 'Titel', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'firma' => 'Organisation',
                'adresszusatz' => 'Adresszusatz', 'strasse' => 'Strasse', 'postfach' => 'Postfach', 'plz' => 'PLZ', 'ort' => 'Ort', 'land' => 'Land',
                'email' => 'E-Mail', 'telefon' => 'Telefon', 'sprache' => 'Sprache', 'geburtsdatum' => 'Geburtsdatum', 'notiz' => 'Notiz',
            ],
        ]);
    }

    public function zusammenfuehren(Request $request, Kontakt $kontakt, Kontakt $dublette, KontaktZusammenfuehrung $dienst): RedirectResponse
    {
        abort_if($kontakt->is($dublette), 404);
        $wahl = $request->validate(['wahl' => ['array'], 'wahl.*' => [Rule::in(['bleibt', 'dublette'])]])['wahl'] ?? [];

        $werte = [];
        foreach ($wahl as $feld => $quelle) {
            if (in_array($feld, Kontakt::FELDER, true)) {
                $werte[$feld] = ($quelle === 'dublette' ? $dublette : $kontakt)->getAttribute($feld);
            }
        }
        $dienst->fuehreZusammen($kontakt, $dublette, $werte);

        return to_route('kontakte.edit', $kontakt)->with('status', 'Kontakte zusammengeführt.');
    }
}
