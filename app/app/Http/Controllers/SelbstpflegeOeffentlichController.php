<?php

namespace App\Http\Controllers;

use App\Models\Anrede;
use App\Models\Kontakt;
use App\Models\SelbstpflegeAnfrage;
use App\Rules\Postleitzahl;
use App\Services\Selbstpflege\Selbstpflege;
use App\Support\StandardVorlagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public page where members check their details; reached only with a personal link or letter code. */
class SelbstpflegeOeffentlichController extends Controller
{
    public function __construct(private Selbstpflege $selbstpflege) {}

    public function code(Request $request): Response
    {
        return Inertia::render('selbstpflege/code', ['texte' => $this->texte(...$this->unbekannt($request))]);
    }

    public function codePruefen(Request $request): RedirectResponse
    {
        [$sprache, $form] = $this->unbekannt($request);
        App::setLocale($sprache);
        $code = $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => __('selbstpflege.allgemein.code_label')])['code'];
        $a = $this->selbstpflege->finde($code, 'code');

        return $a
            ? redirect('/p/'.$a->token)
            : back()->withErrors(['code' => __("selbstpflege.{$form}.code_unbekannt")]);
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
        [$sprache, $form] = $this->sprache($a);
        App::setLocale($sprache);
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
            'texte' => $this->texte($sprache, $form, $a),
        ]);
    }

    public function speichern(Request $request, string $token): RedirectResponse
    {
        $a = $this->selbstpflege->finde($token);
        abort_if(! $a || ! $a->offenFuerAntwort(), 404);
        $k = $a->kontakt;
        App::setLocale($this->sprache($a)[0]);

        if ($request->boolean('alles_stimmt')) {
            $this->selbstpflege->einreichen($a, $k->only(Selbstpflege::felder($k)), null);

            return redirect('/p/'.$token)->with('status', 'danke');
        }

        $istPerson = $k->typ !== 'organisation';
        $daten = $request->validate([
            'anrede' => [Rule::excludeIf(! $istPerson), 'nullable', Rule::in(array_keys(Anrede::optionen()))],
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
        ], [], __('selbstpflege.allgemein.felder'));

        $this->selbstpflege->einreichen($a, $daten, $daten['nachricht'] ?? null);

        return redirect('/p/'.$token)->with('status', 'danke');
    }

    private function ungueltig(?SelbstpflegeAnfrage $a): Response
    {
        [$sprache, $form] = $a ? $this->sprache($a) : $this->unbekannt(request());
        App::setLocale($sprache);

        return Inertia::render('selbstpflege/ungueltig', [
            'texte' => $this->texte($sprache, $form, $a),
            'grund' => match (true) {
                $a === null => 'unbekannt',
                in_array($a->status, ['uebernommen', 'abgelehnt'], true) => 'erledigt',
                default => 'abgelaufen',
            },
            'organisation' => $a?->organisation->only(['name', 'email', 'telefon']),
        ]);
    }

    /** @return array{0: string, 1: string} language and form of address of the member */
    private function sprache(SelbstpflegeAnfrage $a): array
    {
        return [StandardVorlagen::sprache($a->kontakt->sprache), $a->kontakt->anredeformFuer($a->organisation)];
    }

    /**
     * Without a known member: the browser's language, and the polite form where strangers expect it.
     *
     * @return array{0: string, 1: string}
     */
    private function unbekannt(Request $request): array
    {
        $sprache = StandardVorlagen::sprache($request->getPreferredLanguage(array_keys(StandardVorlagen::SPRACHEN)));

        return [$sprache, $sprache === 'de' ? 'du' : 'sie'];
    }

    /** All wording of the public pages in one language and form, with organisation and deadline filled in. */
    private function texte(string $sprache, string $form, ?SelbstpflegeAnfrage $a = null): array
    {
        $ersatz = [':organisation' => $a?->organisation->name ?? '', ':frist' => $a?->runde->frist->format('d.m.Y') ?? ''];
        $fuelle = function ($wert) use (&$fuelle, $ersatz) {
            return is_array($wert) ? array_map($fuelle, $wert) : strtr($wert, $ersatz);
        };

        $texte = $fuelle([...__('selbstpflege.allgemein', [], $sprache), ...__("selbstpflege.{$form}", [], $sprache)]);
        if ($a) {
            // The organisation's salutations, labelled with their address line in the member's language.
            $texte['anreden'] = Anrede::withoutGlobalScopes()->where('organisation_id', $a->organisation_id)->orderBy('id')->get()
                ->mapWithKeys(fn (Anrede $an) => [$an->schluessel => $an->text('anschrift', $sprache)
                    ?: ($texte['anreden'][$an->schluessel] ?? $an->name)])->all();
        }

        return $texte;
    }
}
