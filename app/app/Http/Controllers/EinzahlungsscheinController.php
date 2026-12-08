<?php

namespace App\Http\Controllers;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Vorlage;
use App\Services\Dokument;
use App\Services\QrRechnung;
use App\Support\Betrag;
use App\Support\Referenz;
use App\Support\StandardVorlagen;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Single payment slip for a contact, e.g. for a donor who asks for one. Amount optional. */
class EinzahlungsscheinController extends Controller
{
    public function __invoke(Request $request, Kontakt $kontakt, Dokument $dokument, QrRechnung $qr): Response
    {
        $o = Organisation::aktuelle();
        if (! $o->kannZahlteilErstellen()) {
            return back()->with('fehler', 'Für Einzahlungsscheine fehlen Konto oder Adresse eures Vereins. Ergänze sie unter «Organisation».');
        }
        $request->validate(['betrag' => ['nullable', 'string', 'max:20']]);
        $rappen = filled($request->input('betrag')) ? Betrag::lies($request->input('betrag')) : null;
        if ($request->filled('betrag') && ($rappen === null || $rappen <= 0)) {
            return back()->with('fehler', 'Der Betrag ist ungültig.');
        }
        $zweck = $request->input('zweck') === 'spende' ? Referenz::ZWECK_SPENDE : Referenz::ZWECK_ALLGEMEIN;

        $sprache = StandardVorlagen::sprache($kontakt->sprache);
        $vorlage = Vorlage::fuer('brief', $sprache, $kontakt->anredeformFuer($o));
        $werte = [...StandardVorlagen::organisationWerte($o), ...StandardVorlagen::kontaktWerte($kontakt)];
        $betreff = Vorlage::fuelle($vorlage->betreff, $werte);

        $pdf = $dokument->brief($o, [
            'empfaenger' => $kontakt->hatPostadresse() ? $kontakt->adresszeilen($o->land) : [$kontakt->anzeigename()],
            'betreff' => $betreff,
            'art' => 'brief',
            'absaetze' => Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte)),
            'zahlteil' => $qr->erstelle($o, $kontakt, $rappen, $zweck, 0, $zweck === Referenz::ZWECK_SPENDE ? 'Spende' : null),
            'sprache' => $sprache,
        ]);
        $name = 'einzahlungsschein-'.str($kontakt->anzeigename())->slug().'.pdf';

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"']);
    }
}
