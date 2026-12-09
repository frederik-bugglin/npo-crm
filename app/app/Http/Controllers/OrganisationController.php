<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Unterzeichnende;
use App\Rules\GueltigeIban;
use App\Rules\Postleitzahl;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\PdfSignatur;
use App\Support\Betrag;
use App\Support\Erscheinungsbild;
use App\Support\Iban;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings of the own organisation: address, accounts and the look of all documents. */
class OrganisationController extends Controller
{
    public function edit(): Response
    {
        $o = Organisation::aktuelle();
        $d = $o->design();

        return Inertia::render('organisation/edit', [
            'organisation' => [
                ...$o->only(['name', 'adresszusatz', 'strasse', 'plz', 'ort', 'land', 'email', 'telefon', 'website', 'uid']),
                'waehrung' => $o->waehrung ?: 'CHF',
                'zahlenformat' => $o->zahlenformat ?: 'ch',
                'iban' => $o->iban ? Iban::formatiere($o->iban) : '',
                'qr_iban' => $o->qr_iban ? Iban::formatiere($o->qr_iban) : '',
                'auto_spende' => $o->auto_spende,
                'anredeform' => $o->anredeform ?? 'du',
                'mail_limit_stunde' => (string) $o->mail_limit_stunde,
                'bescheinigung_minimum' => $o->bescheinigung_minimum_rappen ? Betrag::formatiere($o->bescheinigung_minimum_rappen) : '',
                'bescheinigung_hinweis' => $o->bescheinigung_hinweis ?? '',
                'dank_ab' => $o->dank_ab_rappen ? Betrag::formatiere($o->dank_ab_rappen) : '',
                'dank_persoenlich_ab' => $o->dank_persoenlich_ab_rappen !== null ? Betrag::formatiere($o->dank_persoenlich_ab_rappen) : '',
            ],
            'standardHinweis' => Bescheinigungslauf::STANDARD_HINWEIS,
            'design' => [
                ...collect($d->alle())->except(['logo', 'schrift_titel', 'schrift_text', 'schrift_text_fett'])->all(),
                'hat_logo' => (bool) $d->datei('logo'),
                'schrift_titel' => $d->datei('schrift_titel') ? basename($d->schrift_titel) : null,
                'schrift_text' => $d->datei('schrift_text') ? basename($d->schrift_text) : null,
                'schrift_text_fett' => $d->datei('schrift_text_fett') ? basename($d->schrift_text_fett) : null,
            ],
            'unterzeichnende' => Unterzeichnende::orderBy('reihenfolge')->orderBy('id')->get()
                ->map(fn (Unterzeichnende $u) => ['id' => $u->id, 'name' => $u->name, 'funktion' => $u->funktion ?? '', 'bild' => $u->bildDataUri(), 'foto' => $u->fotoDataUri(true)]),
            'signatur' => app(PdfSignatur::class)->info($o),
            'bereit' => $o->kannZahlteilErstellen(),
            'laender' => Kontakt::LAENDER,
            'waehrungen' => Organisation::WAEHRUNGEN,
            'zahlenformate' => Organisation::ZAHLENFORMATE,
            'waehrungFest' => $o->hatBetraege(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $o = Organisation::aktuelle();
        $daten = $request->validate([
            'name' => ['required', 'string', 'max:70'],
            'adresszusatz' => ['nullable', 'string', 'max:70'],
            'strasse' => ['nullable', 'string', 'max:70'],
            'plz' => ['nullable', 'string', 'max:10', new Postleitzahl($request->input('land', 'CH'))],
            'ort' => ['nullable', 'string', 'max:35'],
            'land' => ['required', Rule::in(array_keys(Kontakt::LAENDER))],
            'waehrung' => ['sometimes', 'required', Rule::in(array_keys(Organisation::WAEHRUNGEN))],
            'zahlenformat' => ['sometimes', 'required', Rule::in(array_keys(Organisation::ZAHLENFORMATE))],
            'anredeform' => ['sometimes', Rule::in(array_keys(Kontakt::ANREDEFORMEN))],
            'email' => ['nullable', 'email', 'max:255'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:255'],
            'uid' => ['nullable', 'string', 'max:20'],
            'iban' => ['nullable', new GueltigeIban],
            'qr_iban' => ['nullable', new GueltigeIban],
            'mail_limit_stunde' => ['sometimes', 'required', 'integer', 'between:1,5000'],
            'bescheinigung_minimum' => ['nullable', 'string', 'max:20'],
            'bescheinigung_hinweis' => ['nullable', 'string', 'max:1000'],
            'dank_ab' => ['nullable', 'string', 'max:20'],
            'dank_persoenlich_ab' => ['nullable', 'string', 'max:20'],
        ], [], ['qr_iban' => 'QR-IBAN', 'mail_limit_stunde' => 'Mails pro Stunde', 'bescheinigung_minimum' => 'Mindestbetrag']);
        // Amounts become cents; an empty field means no threshold.
        foreach (['bescheinigung_minimum' => [0, '50'], 'dank_ab' => [0, '20'], 'dank_persoenlich_ab' => [null, '1000']] as $feld => [$leer, $beispiel]) {
            if (array_key_exists($feld, $daten)) {
                $rappen = filled($daten[$feld]) ? Betrag::lies($daten[$feld]) : $leer;
                if (filled($daten[$feld]) && ($rappen === null || $rappen < 0)) {
                    return back()->withErrors([$feld => "Gib den Betrag als Zahl an, z.B. {$beispiel}."])->withInput();
                }
                $daten[$feld.'_rappen'] = $rappen;
                unset($daten[$feld]);
            }
        }

        // Amounts carry no currency of their own: switching would turn francs into euros one to one.
        if (isset($daten['waehrung']) && $daten['waehrung'] !== ($o->waehrung ?: 'CHF') && $o->hatBetraege()) {
            return back()->withErrors(['waehrung' => 'Es sind schon Beträge erfasst. Die Währung lässt sich deshalb nicht mehr ändern.']);
        }

        // A QR-IBAN in the normal field would make every slip invalid, so it belongs in its own field.
        if (filled($daten['iban'] ?? null) && Iban::istQrIban(Iban::normalisiere($daten['iban']))) {
            return back()->withErrors(['iban' => 'Das ist eine QR-IBAN. Trag sie im Feld «QR-IBAN» ein.']);
        }
        if (filled($daten['qr_iban'] ?? null) && ! Iban::istQrIban(Iban::normalisiere($daten['qr_iban']))) {
            return back()->withErrors(['qr_iban' => 'Das ist keine QR-IBAN. Eine normale IBAN gehört ins Feld «IBAN».']);
        }

        $o->update([...$daten, 'auto_spende' => $request->boolean('auto_spende')]);

        return back()->with('status', 'Angaben gespeichert.');
    }

    public function design(Request $request): RedirectResponse
    {
        $o = Organisation::aktuelle();
        $daten = $request->validate([
            'logo_position' => ['required', Rule::in(['links', 'rechts'])],
            'logo_breite' => ['required', 'integer', 'between:15,80'],
            'farbe' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'adressfeld' => ['required', Rule::in(['links', 'rechts'])],
            'rand' => ['required', 'integer', 'between:10,30'],
            'fusszeile' => ['nullable', 'string', 'max:200'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048'],
            'schrift_titel' => ['nullable', 'file', 'max:4096'],
            'schrift_text' => ['nullable', 'file', 'max:4096'],
            'schrift_text_fett' => ['nullable', 'file', 'max:4096'],
            'entferne' => ['array'],
            'entferne.*' => [Rule::in(['logo', 'schrift_titel', 'schrift_text', 'schrift_text_fett'])],
        ], [
            'farbe.regex' => 'Gib die Farbe als Hex-Wert an, z.B. #1f2937.',
            'logo.mimes' => 'Das Logo muss eine PNG- oder JPG-Datei sein.',
        ]);

        $werte = array_merge(Erscheinungsbild::STANDARD, $o->erscheinungsbild ?? []);
        foreach (['logo_position', 'logo_breite', 'farbe', 'adressfeld', 'rand'] as $k) {
            $werte[$k] = $daten[$k];
        }
        $werte['fusszeile'] = $daten['fusszeile'] ?? '';
        $ordner = Erscheinungsbild::ordner($o->id);

        foreach ($daten['entferne'] ?? [] as $k) {
            if ($werte[$k]) {
                Storage::disk('local')->delete($werte[$k]);
            }
            $werte[$k] = null;
        }
        foreach (['logo', 'schrift_titel', 'schrift_text', 'schrift_text_fett'] as $k) {
            $datei = $request->file($k);
            if (! $datei) {
                continue;
            }
            $endung = strtolower($datei->getClientOriginalExtension());
            if ($k !== 'logo' && ! $this->istTrueType($datei->getRealPath(), $endung)) {
                return back()->withErrors([$k => 'Bitte lade eine TrueType-Schrift (.ttf) hoch. Andere Formate kann das PDF nicht einbetten.']);
            }
            if ($werte[$k]) {
                Storage::disk('local')->delete($werte[$k]);
            }
            $werte[$k] = $datei->storeAs($ordner, $k.'-'.now()->format('YmdHis').'.'.$endung, 'local');
        }

        $o->update(['erscheinungsbild' => $werte]);

        return back()->with('status', 'Erscheinungsbild gespeichert.');
    }

    private function istTrueType(string $pfad, string $endung): bool
    {
        $kopf = (string) file_get_contents($pfad, false, null, 0, 4);

        return $endung === 'ttf' && in_array($kopf, ["\x00\x01\x00\x00", 'true'], true);
    }
}
