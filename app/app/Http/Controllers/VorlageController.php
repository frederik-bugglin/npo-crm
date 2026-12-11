<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Unterzeichnende;
use App\Models\Vorlage;
use App\Services\Dokument;
use App\Services\QrRechnung;
use App\Services\Sitzungen\Einladung;
use App\Support\Betrag;
use App\Support\Referenz;
use App\Support\StandardVorlagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Texts of letters and e-mails, editable per document type, with a PDF preview on sample data. */
class VorlageController extends Controller
{
    public function index(): Response
    {
        $eigene = Vorlage::pluck('updated_at', 'art');

        return Inertia::render('vorlagen/index', [
            'arten' => collect(StandardVorlagen::ARTEN)->map(fn ($a, $art) => [
                'art' => $art,
                'titel' => $a['titel'],
                'beschreibung' => $a['beschreibung'],
                'angepasst' => $eigene->has($art),
            ])->values(),
        ]);
    }

    public function edit(Request $request, string $art): Response
    {
        abort_unless(isset(StandardVorlagen::ARTEN[$art]), 404);
        $form = $this->form($request);
        $sprache = $this->sprache($request);
        $v = Vorlage::fuer($art, $sprache, $form);

        return Inertia::render('vorlagen/edit', [
            'art' => $art,
            'titel' => StandardVorlagen::ARTEN[$art]['titel'],
            'beschreibung' => StandardVorlagen::ARTEN[$art]['beschreibung'],
            'vorlage' => ['betreff' => $v->betreff, 'text' => $v->text, 'mail_zusatz' => $v->mailZusatz()],
            'perMail' => StandardVorlagen::ARTEN[$art]['mail'] ?? false,
            'form' => $form,
            'formStandard' => Organisation::aktuelle()->anredeform ?? 'du',
            'sprache' => $sprache,
            'sprachen' => StandardVorlagen::SPRACHEN,
            // Which other versions of this text the organisation adapted, e.g. ["de-sie", "fr-du"].
            'angepassteFassungen' => Vorlage::where('art', $art)->get(['sprache', 'form'])->map(fn ($v) => "{$v->sprache}-{$v->form}")->values(),
            'angepasst' => $v->exists,
            'platzhalter' => array_merge(StandardVorlagen::PLATZHALTER_ALLGEMEIN, StandardVorlagen::ARTEN[$art]['platzhalter']),
            'unterzeichnende' => Unterzeichnende::orderBy('reihenfolge')->orderBy('id')->get(['id', 'name', 'funktion', 'foto'])
                ->map(fn (Unterzeichnende $u) => ['id' => $u->id, 'name' => $u->name, 'funktion' => $u->funktion, 'hat_foto' => (bool) $u->foto]),
            'fotoPlatz' => Unterzeichnende::fotoPlatz($art),
            'fotoPlaetze' => Unterzeichnende::FOTO_PLAETZE,
            'gewaehlt' => Unterzeichnende::fuer($art)->pluck('id'),
            'maxUnterzeichnende' => Unterzeichnende::MAX_JE_BRIEF,
        ]);
    }

    public function update(Request $request, string $art): RedirectResponse
    {
        abort_unless(isset(StandardVorlagen::ARTEN[$art]), 404);
        $daten = $request->validate([
            'betreff' => ['required', 'string', 'max:200'],
            'text' => ['required', 'string', 'max:5000'],
            'mail_zusatz' => ['nullable', 'string', 'max:1000'],
            'unterzeichnende' => ['array', 'max:'.Unterzeichnende::MAX_JE_BRIEF],
            'unterzeichnende.*' => ['integer', Rule::exists('unterzeichnende', 'id')->where('organisation_id', Organisation::aktuelleId())],
            'foto_platz' => ['sometimes', Rule::in(array_keys(Unterzeichnende::FOTO_PLAETZE))],
        ], ['unterzeichnende.max' => 'Wähle höchstens '.Unterzeichnende::MAX_JE_BRIEF.' Personen, mehr Unterschriften haben unter einem Brief keinen Platz.'], ['unterzeichnende' => 'Unterschrift']);
        $o = Organisation::aktuelle();
        $o->update([
            'unterschriften' => [...($o->unterschriften ?? []), $art => array_map('intval', $daten['unterzeichnende'] ?? [])],
            'foto_platz' => [...($o->foto_platz ?? []), $art => $daten['foto_platz'] ?? Unterzeichnende::fotoPlatz($art, $o)],
        ]);
        unset($daten['unterzeichnende'], $daten['foto_platz']);
        // An emptied field means no extra sentence, not the built-in one.
        $daten['mail_zusatz'] = (string) ($daten['mail_zusatz'] ?? '');
        // Changing only the signers keeps the built-in text, so later improvements to it still apply.
        $form = $this->form($request);
        $sprache = $this->sprache($request);
        $aktuell = Vorlage::fuer($art, $sprache, $form);
        if ($aktuell->exists || $aktuell->betreff !== $daten['betreff'] || $aktuell->text !== $daten['text'] || $aktuell->mailZusatz() !== $daten['mail_zusatz']) {
            Vorlage::updateOrCreate(['organisation_id' => $o->id, 'art' => $art, 'sprache' => $sprache, 'form' => $form], $daten);
        }

        return back()->with('status', 'Vorlage gespeichert.');
    }

    /** Back to the built-in text. */
    public function destroy(Request $request, string $art): RedirectResponse
    {
        Vorlage::where('art', $art)->where('sprache', $this->sprache($request))->where('form', $this->form($request))->first()?->delete();

        return back()->with('status', 'Standardtext wiederhergestellt.');
    }

    /** PDF of the unsaved text with sample values, so changes can be checked before saving. */
    public function vorschau(Request $request, string $art, Dokument $dokument, QrRechnung $qr): HttpResponse
    {
        abort_unless(isset(StandardVorlagen::ARTEN[$art]), 404);
        $o = Organisation::aktuelle();
        $beispiel = new Kontakt(['typ' => 'person', 'anrede' => 'frau', 'vorname' => 'Anna', 'nachname' => 'Muster', 'strasse' => 'Musterweg 1', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH']);
        $sprache = $this->sprache($request);
        $werte = [
            ...StandardVorlagen::kontaktWerte($beispiel, $sprache),
            ...StandardVorlagen::organisationWerte($o),
            'betrag' => Betrag::formatiere(8000), 'jahr' => now()->year, 'faellig' => now()->addDays(30)->format('d.m.Y'),
            'mitgliedschaft' => 'Aktivmitglied', 'stufe' => $art === 'mahnung_2' ? 2 : 1, 'spendendatum' => now()->format('d.m.Y'),
            'spenden_text' => __('brief.spenden_text.'.$this->form($request).'.eine', ['betrag' => Betrag::mitWaehrung(5000), 'datum' => now()->format('d.m.Y')], $sprache),
            'link' => config('app.url').'/angaben/ABCD-EFGH', 'code' => 'ABCD-EFGH', 'frist' => now()->addDays(21)->format('d.m.Y'),
            'sitzung' => 'Mitgliederversammlung '.now()->year, 'sitzungsdatum' => Einladung::datum(now()->addDays(30), $sprache), 'zeit' => '19:30',
            'ort' => 'Gemeindesaal, Dorfstrasse 1, 3000 Bern', 'traktanden' => "1. Begrüssung\n\n2. Jahresbericht\n\n3. Jahresrechnung", 'hinweis' => '',
            'abstimmung' => 'Statutenrevision', 'fragen' => "1. Genehmigt ihr die revidierten Statuten?\n2. Genehmigt ihr den Jahresbeitrag von CHF 50?",
        ];
        $empfaenger = $beispiel->adresszeilen($o->land);
        if ($art === 'dankesbrief_haushalt') {
            $haushalt = collect([$beispiel, new Kontakt(['typ' => 'person', 'anrede' => 'herr', 'vorname' => 'Beat', 'nachname' => 'Muster', ...$beispiel->only(['strasse', 'plz', 'ort', 'land'])])]);
            $werte = [...$werte, ...StandardVorlagen::haushaltWerte($haushalt, $sprache),
                'spenden_text' => __('brief.spenden_text_haushalt.'.$this->form($request).'.eine', ['betrag' => Betrag::mitWaehrung(5000), 'datum' => now()->format('d.m.Y')], $sprache)];
            $empfaenger = Kontakt::gemeinsameAdresszeilen($haushalt, $o->land);
        }
        $betreff = Vorlage::fuelle((string) $request->input('betreff', ''), $werte);
        $text = Vorlage::fuelle((string) $request->input('text', ''), $werte);

        $zahlteil = null;
        if (in_array($art, ['beitragsrechnung', 'mahnung', 'mahnung_2', 'brief'], true) && $o->kannZahlteilErstellen()) {
            try {
                $zahlteil = $qr->erstelle($o, $beispiel, $art === 'brief' ? null : 8000, Referenz::ZWECK_BEITRAG, 0, $betreff);
            } catch (\Throwable $e) {
                Log::warning('Vorschau ohne Zahlteil: '.$e->getMessage());
            }
        }

        // The preview shows the signers currently ticked in the form, saved or not.
        $ids = array_map('intval', (array) $request->input('unterzeichnende', []));
        $personen = $request->has('unterzeichnende')
            ? Unterzeichnende::whereIn('id', $ids)->orderBy('reihenfolge')->orderBy('id')->take(Unterzeichnende::MAX_JE_BRIEF)->get()
            : Unterzeichnende::fuer($art, $o);

        $pdf = $dokument->brief($o, [
            'art' => $art,
            'foto_platz' => $fotoPlatz = in_array($request->input('foto_platz'), array_keys(Unterzeichnende::FOTO_PLAETZE), true) ? $request->input('foto_platz') : Unterzeichnende::fotoPlatz($art, $o),
            'unterschriften' => Unterzeichnende::fuerBrief($personen, $fotoPlatz),
            'empfaenger' => $empfaenger,
            'betreff' => $betreff,
            'absaetze' => Vorlage::absaetze($text),
            'zahlteil' => $zahlteil,
            'sprache' => $sprache,
        ]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="vorschau.pdf"']);
    }

    /** "du" or "sie"; the form travels as query or form field. */
    private function form(Request $request): string
    {
        return $request->input('form', $request->query('form')) === 'sie' ? 'sie' : 'du';
    }

    /** Language of the text being edited; travels like the form. */
    private function sprache(Request $request): string
    {
        return StandardVorlagen::sprache($request->input('sprache', $request->query('sprache')));
    }
}
