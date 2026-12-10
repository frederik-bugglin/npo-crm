<?php

namespace App\Services\Datenschutz;

use App\Models\Anrede;
use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\KontaktEmail;
use App\Models\OnlineSpende;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\Verdankung;
use App\Models\Verlaufseintrag;
use App\Support\Betrag;
use App\Support\Iban;

/**
 * Everything the CRM holds about one person (right of access under revDSG and GDPR),
 * as tables that feed both the CSV and the PDF export.
 */
class Auskunft
{
    /** @return list<array{titel: string, spalten: list<string>, zeilen: list<list<string|null>>}> */
    public function bereiche(Kontakt $k): array
    {
        $k->loadMissing(['haushalt', 'mitgliedschaften.typ', 'bankverbindungen', 'emails', 'beziehungen.bezogenerKontakt', 'beziehungenZuMir.kontakt']);
        $d = fn ($datum) => $datum?->format('d.m.Y');
        $ja = fn (bool $wert) => $wert ? 'ja' : 'nein';

        $stammdaten = [
            ['Typ', Kontakt::TYPEN[$k->typ] ?? $k->typ], ['Anrede', Anrede::optionen()[$k->anrede] ?? $k->anrede], ['Titel', $k->titel],
            ['Vorname', $k->vorname], ['Nachname', $k->nachname], ['Firma', $k->firma], ['Adresszusatz', $k->adresszusatz],
            ['Strasse', $k->strasse], ['Postfach', $k->postfach], ['PLZ', $k->plz], ['Ort', $k->ort], ['Land', $k->land],
            ['E-Mail', $k->email], ['Telefon', $k->telefon], ['Sprache', $k->sprache], ['Geburtsdatum', $d($k->geburtsdatum)],
            ['Haushalt', $k->haushalt?->name], ['Keine Post', $ja($k->keine_post)], ['Keine E-Mail', $ja($k->keine_mail)],
            ['Anrede in Briefen', Kontakt::ANREDEFORMEN[$k->anredeform] ?? 'Standard der Organisation'],
            ['E-Mail ungültig', $ja($k->email_ungueltig)], ['Adresse ungültig', $ja($k->adresse_ungueltig)], ['Notiz', $k->notiz],
            ['Erfasst am', $d($k->created_at)], ['Zuletzt geändert', $d($k->updated_at)],
        ];

        $w = Betrag::waehrung();
        $bereiche = [
            ['Stammdaten', ['Feld', 'Wert'], array_values(array_filter($stammdaten, fn ($z) => filled($z[1])))],
            ['Mitgliedschaften', ['Art', 'Beginn', 'Ende', "Beitrag {$w}"], $k->mitgliedschaften->map(fn ($m) => [
                $m->typ?->name, $d($m->beginn), $d($m->ende), Betrag::formatiere($m->beitragRappen())])->all()],
            ['Weitere E-Mail-Adressen', ['E-Mail', 'Art'], $k->emails->map(fn ($e) => [$e->email, KontaktEmail::ARTEN[$e->art] ?? $e->art])->all()],
            ['Bankverbindungen', ['IBAN', 'Inhaber'], $k->bankverbindungen->map(fn ($b) => [Iban::formatiere($b->iban), $b->inhaber])->all()],
            ['Beziehungen', ['Art', 'Person'], [
                ...$k->beziehungen->map(fn ($b) => [$b->art, $b->bezogenerKontakt?->anzeigename()])->all(),
                ...$k->beziehungenZuMir->map(fn ($b) => [$b->art, $b->kontakt?->anzeigename()])->all(),
            ]],
            ['Spenden', ['Datum', "Betrag {$w}", 'Zahlungsart', 'Zweck', 'Status'], Spende::where('kontakt_id', $k->id)->orderBy('datum')->get()->map(fn ($s) => [
                $d($s->datum), Betrag::formatiere($s->betrag_rappen), Spende::ZAHLUNGSARTEN[$s->zahlungsart] ?? $s->zahlungsart, $s->zweck,
                $s->storniert_am ? 'storniert' : (Spende::DANK[$s->dank_status] ?? null)])->all()],
            ['Beiträge', ['Jahr', "Betrag {$w}", 'Status', "Offen {$w}"], Beitragsrechnung::where('kontakt_id', $k->id)->orderBy('jahr')->get()->map(fn ($r) => [
                (string) $r->jahr, Betrag::formatiere($r->betrag_rappen), Beitragsrechnung::STATUS[$r->status], Betrag::formatiere($r->offenRappen())])->all()],
            ['Spendenbescheinigungen', ['Jahr', 'Nummer', "Betrag {$w}", 'Ausgestellt', 'Stand'], Bescheinigung::where('kontakt_id', $k->id)->orderBy('jahr')->orderBy('version')->get()->map(fn ($b) => [
                (string) $b->jahr, $b->nummer.($b->version > 1 ? " (Fassung {$b->version})" : ''), Betrag::formatiere($b->betrag_rappen), $d($b->ausgestellt_am),
                $b->widerrufen_am ? 'widerrufen' : ($b->ersetzt_durch_id ? 'ersetzt' : 'gültig')])->all()],
            ['Verdankungen', ['Datum', 'Art', "Betrag {$w}"], Verdankung::where('kontakt_id', $k->id)->orderBy('created_at')->get()->map(fn ($v) => [
                $d($v->created_at), Verdankung::ARTEN[$v->art] ?? $v->art, Betrag::formatiere($v->betrag_rappen)])->all()],
            ['Bankbuchungen', ['Valuta', "Betrag {$w}", 'Auftraggeber', 'IBAN', 'Mitteilung'], Bankbuchung::where('kontakt_id', $k->id)->orderBy('valuta')->get()->map(fn ($b) => [
                $d($b->valuta), Betrag::formatiere($b->betrag_rappen), $b->gegenpartei_name, $b->gegenpartei_iban ? Iban::formatiere($b->gegenpartei_iban) : null, $b->mitteilung])->all()],
            ['Online-Spenden', ['Datum', "Betrag {$w}", 'Anbieter', 'Angaben beim Anbieter'], OnlineSpende::where('kontakt_id', $k->id)->orderBy('datum')->get()->map(fn ($o) => [
                $d($o->datum), Betrag::formatiere($o->betrag_rappen), OnlineSpende::ANBIETER[$o->anbieter],
                collect([$o->spenderName(), $o->email, $o->strasse, trim(($o->plz ?? '').' '.($o->ort ?? ''))])->filter()->implode(', ')])->all()],
            ['Briefe und E-Mails', ['Datum', 'Art', 'Kanal', 'Status'], Sendung::where('kontakt_id', $k->id)->orderBy('created_at')->get()->map(fn ($s) => [
                $d($s->gesendet_am ?? $s->created_at), Sendung::ARTEN[$s->art] ?? $s->art, $s->kanal === 'email' ? 'E-Mail' : 'Post', $s->statusText()])->all()],
            ['Selbstpflege', ['Datum', 'Status', 'Eingereichte Änderungen'], SelbstpflegeAnfrage::where('kontakt_id', $k->id)->orderBy('created_at')->get()->map(fn ($a) => [
                $d($a->created_at), SelbstpflegeAnfrage::STATUS[$a->status] ?? $a->status,
                collect($a->aenderungen ?? [])->map(fn ($w, $feld) => $feld.': '.(is_array($w) ? ($w[1] ?? '') : $w))->implode(', ') ?: null])->all()],
            ['Verlauf: Notizen', ['Datum', 'Art', 'Text', 'Anhang'], Verlaufseintrag::where('kontakt_id', $k->id)->orderBy('datum')->orderBy('id')->get()->map(fn ($e) => [
                $d($e->datum), Verlaufseintrag::ARTEN[$e->art] ?? $e->art, $e->text, $e->anhang_name])->all()],
            ['Protokoll', ['Datum', 'Aktion'], Protokoll::where('objekt_typ', 'Kontakt')->where('objekt_id', $k->id)->orderBy('created_at')->get()->map(fn ($p) => [
                $p->created_at?->format('d.m.Y H:i'), $p->aktion])->all()],
        ];

        return array_map(fn ($b) => ['titel' => $b[0], 'spalten' => $b[1], 'zeilen' => array_values($b[2])], $bereiche);
    }

    /** Spreadsheets would run a value starting with =, +, -, @ as a formula. */
    private static function zelle(?string $wert): ?string
    {
        return $wert !== null && $wert !== '' && in_array($wert[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$wert : $wert;
    }

    public function csv(Kontakt $k): string
    {
        $puffer = fopen('php://temp', 'r+');
        fwrite($puffer, "\xEF\xBB\xBF"); // BOM so that Excel reads umlauts
        foreach ($this->bereiche($k) as $b) {
            fputcsv($puffer, [$b['titel']], ';');
            fputcsv($puffer, $b['spalten'], ';');
            foreach ($b['zeilen'] as $z) {
                fputcsv($puffer, array_map(self::zelle(...), $z), ';');
            }
            fputcsv($puffer, [], ';');
        }
        rewind($puffer);

        return (string) stream_get_contents($puffer);
    }
}
