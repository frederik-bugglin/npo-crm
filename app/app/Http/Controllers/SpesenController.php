<?php

namespace App\Http\Controllers;

use App\Models\Eingangsrechnung;
use App\Models\Spesenzugang;
use App\Rules\GueltigeIban;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The cashier hands out personal links for expenses; what comes in waits under Rechnungen. */
class SpesenController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('buchhaltung/spesen', [
            'zugaenge' => Spesenzugang::withCount(['abrechnungen as offen' => fn ($q) => $q->where('status', 'eingereicht')])
                ->orderByDesc('aktiv')->orderBy('name')->get()
                ->map(fn (Spesenzugang $z) => [
                    'id' => $z->id, 'name' => $z->name, 'aktiv' => $z->aktiv, 'offen' => $z->offen,
                    'link' => $z->aktiv ? $z->link() : null,
                ]),
            'zuPruefen' => Eingangsrechnung::where('status', 'eingereicht')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'iban' => ['nullable', 'string', 'max:42', new GueltigeIban],
        ], [], ['name' => 'Name']);
        $z = new Spesenzugang($d + ['erstellt_von' => $request->user()->id]);
        $z->neuerToken();
        $z->save();

        return back()->with('status', "Link für {$z->name} erstellt. Kopiere ihn und gib ihn der Person weiter.");
    }

    public function linkNeu(Spesenzugang $spesenzugang): RedirectResponse
    {
        $spesenzugang->neuerToken();
        $spesenzugang->aktiv = true;
        $spesenzugang->save();

        return back()->with('status', "Neuer Link für {$spesenzugang->name}. Der alte gilt nicht mehr.");
    }

    public function beenden(Spesenzugang $spesenzugang): RedirectResponse
    {
        $spesenzugang->update(['aktiv' => false]);

        return back()->with('status', "Link für {$spesenzugang->name} gesperrt. Eingereichte Spesen bleiben erhalten.");
    }
}
