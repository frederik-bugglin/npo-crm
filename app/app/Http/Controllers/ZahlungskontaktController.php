<?php

namespace App\Http\Controllers;

use App\Models\Bankbuchung;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Rules\Postleitzahl;
use App\Support\KontaktVorschlag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** A new contact for a payment nobody could be matched to, from the payer's details checked by a person. */
class ZahlungskontaktController extends Controller
{
    private const FELDER = ['typ', 'vorname', 'nachname', 'firma', 'strasse', 'plz', 'ort', 'land', 'sprache'];

    /** @return array<string, string> the form's starting values, as the bank reported the payer */
    public static function vorlage(Bankbuchung $buchung): array
    {
        $daten = KontaktVorschlag::ausBuchung($buchung) ?? ['typ' => 'person', 'land' => Organisation::aktuelle()?->land ?? 'CH', 'sprache' => 'de'];

        return array_map(strval(...), [...array_fill_keys(self::FELDER, ''), ...$daten]);
    }

    public function __invoke(Request $request, Bankbuchung $buchung): RedirectResponse
    {
        abort_unless($buchung->istGutschrift(), 422);
        $daten = $request->validate([
            'typ' => ['required', Rule::in(array_keys(Kontakt::TYPEN))],
            'vorname' => ['nullable', 'string', 'max:100'],
            'nachname' => ['nullable', 'required_if:typ,person', 'string', 'max:100'],
            'firma' => ['nullable', 'required_if:typ,organisation', 'string', 'max:255'],
            'strasse' => ['nullable', 'string', 'max:255'],
            'plz' => ['nullable', new Postleitzahl((string) $request->input('land', 'CH'))],
            'ort' => ['nullable', 'string', 'max:255'],
            'land' => ['required', Rule::in(array_keys(Kontakt::LAENDER))],
            'sprache' => ['required', Rule::in(array_keys(Kontakt::SPRACHEN))],
        ], [
            'nachname.required_if' => 'Nachname ist ein Pflichtfeld.',
            'firma.required_if' => 'Name der Organisation ist ein Pflichtfeld.',
        ], ['firma' => 'Name der Organisation']);
        // Switching between person and organisation leaves the other name behind in the form.
        $daten = [...$daten, ...($daten['typ'] === 'person' ? ['firma' => null] : ['vorname' => null, 'nachname' => null])];

        $kontakt = DB::transaction(function () use ($buchung, $daten) {
            $b = Bankbuchung::lockForUpdate()->findOrFail($buchung->id);
            if ($b->status !== 'vorgeschlagen') {
                return null;
            }
            $kontakt = Kontakt::create($daten);
            $b->update(['kontakt_id' => $kontakt->id, 'hinweis' => 'Neuer Kontakt, bitte zuordnen.']);

            return $kontakt;
        });

        return $kontakt
            ? back()->with('status', "Kontakt «{$kontakt->anzeigename()}» erstellt. Prüfe die Aufteilung und bestätige.")
            : back()->with('fehler', 'Diese Buchung ist schon erledigt. Lade die Seite neu.');
    }
}
