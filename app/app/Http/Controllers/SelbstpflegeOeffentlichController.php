<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\SelbstpflegeAnfrage;
use App\Rules\Postleitzahl;
use App\Services\Selbstpflege\Selbstpflege;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public page where members check their details; reached only with a personal link or letter code. */
class SelbstpflegeOeffentlichController extends Controller
{
    public function __construct(private Selbstpflege $selbstpflege) {}

    public function code(): Response
    {
        return Inertia::render('selbstpflege/code');
    }

    public function codePruefen(Request $request): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $a = $this->selbstpflege->finde($code, 'code');

        return $a
            ? redirect('/p/'.$a->token)
            : back()->withErrors(['code' => 'Diesen Code kennen wir nicht. Prüf die Schreibweise im Brief.']);
    }

    public function show(string $token): Response
    {
        $a = $this->selbstpflege->finde($token);
        if (! $a || ! $a->offenFuerAntwort()) {
            return $this->ungueltig($a);
        }
        $a->geoeffnet_am ??= now();
        $a->save();
        $k = $a->kontakt;
        $felder = Selbstpflege::felder($k);
        $vorschlag = collect($a->aenderungen ?? [])->map(fn ($w) => $w[1]);

        return Inertia::render('selbstpflege/oeffentlich', [
            'organisation' => $a->organisation->only(['name', 'email', 'telefon']),
            'typ' => $k->typ,
            'felder' => $felder,
            // A member who comes back sees what they sent, not the old values.
            'werte' => collect($felder)->mapWithKeys(fn ($f) => [$f => (string) ($vorschlag[$f] ?? $k->{$f} ?? '')]),
            'nachricht' => $a->nachricht ?? '',
            'stand' => $a->status,
            'frist' => $a->runde->frist->format('Y-m-d'),
            'anreden' => Kontakt::ANREDEN,
            'laender' => Kontakt::LAENDER,
        ]);
    }

    public function speichern(Request $request, string $token): RedirectResponse
    {
        $a = $this->selbstpflege->finde($token);
        abort_if(! $a || ! $a->offenFuerAntwort(), 404);
        $k = $a->kontakt;

        if ($request->boolean('alles_stimmt')) {
            $this->selbstpflege->einreichen($a, $k->only(Selbstpflege::felder($k)), null);

            return redirect('/p/'.$token)->with('status', 'danke');
        }

        $istPerson = $k->typ !== 'organisation';
        $daten = $request->validate([
            'anrede' => [Rule::excludeIf(! $istPerson), 'nullable', Rule::in(array_keys(Kontakt::ANREDEN))],
            'titel' => [Rule::excludeIf(! $istPerson), 'nullable', 'string', 'max:40'],
            'vorname' => [Rule::excludeIf(! $istPerson), 'nullable', 'string', 'max:70'],
            'nachname' => [Rule::excludeIf(! $istPerson), 'required', 'string', 'max:70'],
            'firma' => [Rule::excludeIf($istPerson), 'required', 'string', 'max:70'],
            'adresszusatz' => ['nullable', 'string', 'max:70'],
            'strasse' => ['nullable', 'string', 'max:70'],
            'postfach' => ['nullable', 'string', 'max:40'],
            'plz' => ['nullable', 'string', 'max:10', new Postleitzahl($request->input('land', 'CH'))],
            'ort' => ['nullable', 'string', 'max:35'],
            'land' => ['required', Rule::in(array_keys(Kontakt::LAENDER))],
            'email' => ['nullable', 'email', 'max:255'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'nachricht' => ['nullable', 'string', 'max:1000'],
        ], [], ['plz' => 'PLZ', 'email' => 'E-Mail']);

        $this->selbstpflege->einreichen($a, $daten, $daten['nachricht'] ?? null);

        return redirect('/p/'.$token)->with('status', 'danke');
    }

    private function ungueltig(?SelbstpflegeAnfrage $a): Response
    {
        return Inertia::render('selbstpflege/ungueltig', [
            'grund' => match (true) {
                $a === null => 'unbekannt',
                in_array($a->status, ['uebernommen', 'abgelehnt'], true) => 'erledigt',
                default => 'abgelaufen',
            },
            'organisation' => $a?->organisation->only(['name', 'email', 'telefon']),
        ]);
    }
}
