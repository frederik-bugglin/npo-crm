<?php

namespace App\Http\Controllers;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Kalenderschritt;
use App\Models\OnlineSpende;
use App\Models\Organisation;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Sendung;
use App\Services\Kalender\Jahreskalender;
use App\Services\Verdankungen\Verdankungen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Start page: the association's year with the next step, and what is waiting to be done. */
class StartseiteController extends Controller
{
    public function __construct(private Jahreskalender $kalender) {}

    public function __invoke(Request $request): Response
    {
        $schritte = $this->kalender->uebersicht();

        return Inertia::render('dashboard', [
            'durchgang' => Jahreskalender::durchgangText($this->kalender->durchgang(), $this->kalender->start()),
            'schritte' => $schritte,
            'naechster' => collect($schritte)->firstWhere('status', '!=', 'erledigt')['id'] ?? null,
            'aufgaben' => $request->user()->darfBearbeiten() ? $this->aufgaben() : [],
        ]);
    }

    public function markieren(Request $request, Kalenderschritt $schritt): RedirectResponse
    {
        $erledigt = $request->boolean('erledigt');
        $this->kalender->markiere($schritt, $erledigt);

        return back()->with('status', $erledigt ? "«{$schritt->titel}» als erledigt markiert." : "«{$schritt->titel}» wieder offen.");
    }

    /** @return list<array{text: string, anzahl: int, link: string}> */
    private function aufgaben(): array
    {
        $o = Organisation::aktuelle();
        $liste = [
            ['Zahlungen zu prüfen', Bankbuchung::pruefliste()->count(), '/zahlungen?status=vorgeschlagen'],
            ['Online-Spenden zu prüfen', OnlineSpende::pruefliste()->count(), '/online-spenden'],
            ['Änderungen aus der Selbstpflege', SelbstpflegeAnfrage::where('status', 'eingereicht')->count(), '/selbstpflege'],
            ['Spender zu verdanken', app(Verdankungen::class)->offen($o)->count(), '/verdankungen'],
            ['Briefe zu drucken', Sendung::postOffen()->count(), '/versand'],
            ['E-Mails nicht zugestellt', Sendung::where('status', 'fehler')->count(), '/versand'],
            ['Beiträge überfällig', Beitragsrechnung::whereIn('status', ['offen', 'teilweise'])->where('faellig_am', '<', today())->count(), '/beitraege?status=offen'],
        ];

        return collect($liste)->filter(fn ($a) => $a[1] > 0)
            ->map(fn ($a) => ['text' => $a[0], 'anzahl' => $a[1], 'link' => $a[2]])->values()->all();
    }
}
