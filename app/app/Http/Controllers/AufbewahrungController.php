<?php

namespace App\Http\Controllers;

use App\Services\Datenschutz\Aufbewahrung;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Anonymised contacts and when they are deleted for good. */
class AufbewahrungController extends Controller
{
    public function index(Aufbewahrung $aufbewahrung): Response
    {
        $liste = $aufbewahrung->uebersicht();

        return Inertia::render('aufbewahrung/index', [
            'jahre' => Aufbewahrung::JAHRE,
            'faellig' => $liste->filter(fn ($z) => $z['ab']->lte(today()))->count(),
            'kontakte' => $liste->map(fn ($z) => [
                'id' => $z['kontakt']->id,
                'name' => $z['kontakt']->anzeigename(),
                'anonymisiert' => $z['kontakt']->anonymisiert_am->format('d.m.Y'),
                'letztes_jahr' => $z['letztes_jahr'],
                'ab' => $z['ab']->format('d.m.Y'),
                'faellig' => $z['ab']->lte(today()),
            ])->values(),
        ]);
    }

    public function destroy(Aufbewahrung $aufbewahrung): RedirectResponse
    {
        $n = $aufbewahrung->loescheFaellige();

        return back()->with('status', $n === 1 ? '1 Kontakt endgültig gelöscht.' : "{$n} Kontakte endgültig gelöscht.");
    }
}
