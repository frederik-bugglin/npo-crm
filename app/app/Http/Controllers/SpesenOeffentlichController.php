<?php

namespace App\Http\Controllers;

use App\Enums\Rolle;
use App\Mail\SpesenEingangMail;
use App\Models\Beleg;
use App\Models\Eingangsrechnung;
use App\Models\Organisation;
use App\Models\Spesenzugang;
use App\Models\User;
use App\Rules\GueltigeIban;
use App\Services\Buchhaltung\Buchhaltung;
use App\Support\Betrag;
use App\Support\Iban;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Expenses handed in with a personal link, without an account. */
class SpesenOeffentlichController extends Controller
{
    private const STAND = [
        'eingereicht' => 'wird geprüft', 'offen' => 'geprüft', 'freigegeben' => 'freigegeben',
        'in_zahlung' => 'wird überwiesen', 'bezahlt' => 'bezahlt', 'storniert' => 'abgelehnt',
    ];

    public function show(string $token): Response
    {
        $z = Spesenzugang::finde($token);
        if (! $z || ! Buchhaltung::istEingerichtet()) {
            return Inertia::render('spesen/ungueltig');
        }
        $letzte = $z->abrechnungen()->latest('id')->first();

        return Inertia::render('spesen/oeffentlich', [
            'organisation' => $z->organisation->only(['name', 'email', 'telefon']),
            'name' => $z->name,
            'iban' => $letzte?->iban ?? $z->iban ?? '',
            'heute' => today()->toDateString(),
            'bisher' => $z->abrechnungen()->latest('id')->limit(10)->get()->map(fn (Eingangsrechnung $r) => [
                'id' => $r->id, 'datum' => $r->rechnungsdatum->format('d.m.Y'), 'betrag' => Betrag::formatiere($r->betrag_rappen),
                'stand' => $r->status === 'bezahlt' && $r->bezahlt_am ? 'bezahlt am '.$r->bezahlt_am->format('d.m.Y') : self::STAND[$r->status],
            ]),
        ]);
    }

    public function einreichen(Request $request, string $token): RedirectResponse
    {
        $z = Spesenzugang::finde($token);
        abort_unless($z && Buchhaltung::istEingerichtet(), 404);
        $d = $request->validate([
            'iban' => ['required', 'string', 'max:42', new GueltigeIban],
            'positionen' => ['required', 'array', 'min:1', 'max:30'],
            'positionen.*.datum' => ['required', 'date', 'before_or_equal:today'],
            'positionen.*.text' => ['required', 'string', 'max:100'],
            'positionen.*.betrag' => ['required', 'string', 'max:20'],
            'belege' => ['required', 'array', 'min:1', 'max:10'],
            'belege.*' => BelegController::regeln(),
        ], [
            'belege.required' => 'Bitte mindestens eine Quittung anhängen.',
            'positionen.*.datum.before_or_equal' => 'Das Datum liegt in der Zukunft.',
            ...BelegController::meldungen(),
        ], [
            'iban' => 'IBAN', 'positionen.*.datum' => 'Datum', 'positionen.*.text' => 'Wofür', 'positionen.*.betrag' => 'Betrag',
        ]);
        $positionen = [];
        foreach ($d['positionen'] as $i => $p) {
            $rappen = Betrag::lies($p['betrag']);
            if ($rappen === null || $rappen <= 0) {
                throw ValidationException::withMessages(["positionen.{$i}.betrag" => 'Bitte einen Betrag grösser als null eingeben, z.B. 24.50.']);
            }
            $positionen[] = ['datum' => $p['datum'], 'text' => trim($p['text']), 'betrag_rappen' => $rappen];
        }
        $summe = array_sum(array_column($positionen, 'betrag_rappen'));
        $text = 'Spesen: '.implode(', ', array_column($positionen, 'text'));

        $r = DB::transaction(function () use ($z, $d, $positionen, $summe, $text, $request) {
            $r = Eingangsrechnung::create([
                'lieferant' => $z->name, 'iban' => Iban::normalisiere($d['iban']), 'betrag_rappen' => $summe,
                'rechnungsdatum' => today(), 'faellig_am' => today()->addDays(30),
                'text' => mb_substr($text, 0, 200), 'mitteilung' => 'Spesen '.today()->format('d.m.Y'),
                'status' => 'eingereicht', 'spesenzugang_id' => $z->id, 'positionen' => $positionen,
            ]);
            foreach ($request->file('belege', []) as $datei) {
                Beleg::ablegen($datei, null, $r);
            }

            return $r;
        });
        $this->benachrichtige($r);

        return back()->with('status', 'Danke. Deine Spesen sind eingereicht. Die Kasse prüft sie und überweist den Betrag auf dein Konto.');
    }

    /** Mail to the cashiers, or to the administration where nobody holds that role. A failed mail never loses the submission. */
    private function benachrichtige(Eingangsrechnung $r): void
    {
        $o = Organisation::aktuelle();
        $empfaenger = User::where('organisation_id', $o->id)->where('rolle', Rolle::Kasse)->get();
        if ($empfaenger->isEmpty()) {
            $empfaenger = User::where('organisation_id', $o->id)->where('rolle', Rolle::Administration)->get();
        }
        foreach ($empfaenger as $u) {
            try {
                Mail::to($u->email, $u->name)->send(new SpesenEingangMail($o, $r));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
