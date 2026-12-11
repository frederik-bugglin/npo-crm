<?php

namespace App\Services\Kontakte;

use App\Models\Bankverbindung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Bescheinigung;
use App\Models\Beziehung;
use App\Models\Guthaben;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\User;
use App\Models\Verlaufseintrag;
use App\Support\Betrag;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Everything that went to a contact or happened with it, newest first. Built on demand from the
 * records that exist anyway; only the entries written by hand have their own table.
 */
class Verlauf
{
    public const GRUPPEN = ['notizen' => 'Notizen', 'post' => 'Briefe und E-Mails', 'geld' => 'Zahlungen', 'selbstpflege' => 'Selbstpflege', 'aenderungen' => 'Änderungen'];

    // Enough for years of an ordinary member; the page shows them in steps.
    private const GRENZE = 1000;

    /** Objects whose audit entries belong to the contact, besides the contact itself. */
    private const UNTEROBJEKTE = ['Mitgliedschaft', 'Bankverbindung', 'Beziehung'];

    /** Audit actions that read as "<object> <action>"; others (e.g. "Auskunft erstellt (PDF)") stand alone. */
    private const STANDARDAKTIONEN = ['erstellt', 'geändert', 'gelöscht', 'zusammengeführt', 'anonymisiert'];

    private const FELDNAMEN = [
        'typ' => 'Art', 'anrede' => 'Anrede', 'titel' => 'Titel', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'firma' => 'Name der Organisation',
        'adresszusatz' => 'Adresszusatz', 'strasse' => 'Strasse', 'postfach' => 'Postfach', 'plz' => 'PLZ', 'ort' => 'Ort', 'land' => 'Land',
        'email' => 'E-Mail', 'telefon' => 'Telefon', 'sprache' => 'Sprache', 'anredeform' => 'Anrede in Briefen', 'geburtsdatum' => 'Geburtsdatum',
        'haushalt_id' => 'Haushalt', 'keine_post' => 'Keine Post', 'keine_mail' => 'Keine E-Mails', 'email_ungueltig' => 'E-Mail kommt zurück',
        'adresse_ungueltig' => 'Post kommt zurück', 'notiz' => 'Notiz', 'mitgliedschaftstyp_id' => 'Art', 'beitrag_rappen' => 'Beitrag',
        'beginn' => 'Beginn', 'ende' => 'Ende', 'iban' => 'IBAN', 'inhaber' => 'Inhaber', 'art' => 'Art', 'bezogener_kontakt_id' => 'Kontakt',
    ];

    /**
     * @return list<array{schluessel: string, gruppe: string, datum: string, zeit: ?string, titel: string, detail: ?string, link: ?string, eintrag: ?array}>
     */
    public function fuer(Kontakt $k, ?User $user): array
    {
        $darfBearbeiten = (bool) $user?->darfBearbeiten();

        return collect()
            ->concat($this->notizen($k, $user))
            ->concat($this->sendungen($k, $darfBearbeiten))
            ->concat($this->spenden($k, $darfBearbeiten))
            ->concat($this->beitraege($k, $darfBearbeiten))
            ->concat($this->guthaben($k))
            ->concat($this->bescheinigungen($k))
            ->concat($this->selbstpflege($k))
            ->concat($this->aenderungen($k))
            // Same day: the later moment first; entries by hand carry only a date and come first that day.
            ->sortByDesc(fn ($e) => $e['datum'].' '.($e['zeit'] ?? '99:99:99'))
            ->take(self::GRENZE)
            ->values()
            ->all();
    }

    private function eintrag(string $schluessel, string $gruppe, CarbonInterface $wann, string $titel, ?string $detail = null, ?string $link = null, bool $mitZeit = true): array
    {
        return [
            'schluessel' => $schluessel,
            'gruppe' => $gruppe,
            'datum' => $wann->format('Y-m-d'),
            'zeit' => $mitZeit ? $wann->format('H:i:s') : null,
            'titel' => $titel,
            'detail' => $detail,
            'link' => $link,
            'eintrag' => null,
        ];
    }

    private function notizen(Kontakt $k, ?User $user): Collection
    {
        return Verlaufseintrag::with('erfasser:id,name')->where('kontakt_id', $k->id)->get()->map(fn (Verlaufseintrag $e) => [
            ...$this->eintrag("notiz-{$e->id}", 'notizen', $e->datum, Verlaufseintrag::ARTEN[$e->art] ?? $e->art, $e->erfasser ? "Erfasst von {$e->erfasser->name}" : null, mitZeit: false),
            'eintrag' => [
                'id' => $e->id,
                'art' => $e->art,
                'text' => $e->text,
                'anhang' => $e->anhang_pfad ? ['name' => $e->anhang_name, 'url' => route('verlauf.anhang', $e)] : null,
                'darf_aendern' => $e->darfAendern($user),
            ],
        ]);
    }

    private function sendungen(Kontakt $k, bool $darfBearbeiten): Collection
    {
        return Sendung::where('kontakt_id', $k->id)->with('bezug')->latest('id')->limit(self::GRENZE)->get()->map(function (Sendung $s) use ($darfBearbeiten) {
            $kanal = $s->kanal === 'post' ? 'per Post' : 'per E-Mail';

            return $this->eintrag(
                "sendung-{$s->id}", 'post', $s->gesendet_am ?? $s->created_at,
                (Sendung::ARTEN[$s->art] ?? $s->art).($s->art === 'rundschreiben' && $s->bezug ? " «{$s->bezug->betreff}»" : '').' '.$kanal,
                $s->statusText(),
                $darfBearbeiten ? route('versand.show', $s) : null,
            );
        });
    }

    private function spenden(Kontakt $k, bool $darfBearbeiten): Collection
    {
        return Spende::where('kontakt_id', $k->id)->latest('datum')->limit(self::GRENZE)->get()->map(fn (Spende $s) => $this->eintrag(
            "spende-{$s->id}", 'geld', $s->datum,
            'Spende '.Betrag::mitWaehrung($s->betrag_rappen).($s->storniert_am ? ', rückgebucht' : ''),
            collect([Spende::ZAHLUNGSARTEN[$s->zahlungsart] ?? $s->zahlungsart, $s->zweck])->filter()->implode(' · ') ?: null,
            $darfBearbeiten && $s->bankbuchung_id ? route('zahlungen.show', $s->bankbuchung_id) : null,
            false,
        ));
    }

    private function beitraege(Kontakt $k, bool $darfBearbeiten): Collection
    {
        $rechnungen = Beitragsrechnung::where('kontakt_id', $k->id)->latest('jahr')->limit(self::GRENZE)->get();
        $link = fn (Beitragsrechnung $r) => $darfBearbeiten ? route('beitraege.show', $r) : null;

        $gestellt = $rechnungen->map(fn (Beitragsrechnung $r) => $this->eintrag(
            "beitrag-{$r->id}", 'geld', $r->rechnungsdatum ?? $r->created_at,
            "Beitragsrechnung {$r->jahr}, ".Betrag::mitWaehrung($r->betrag_rappen),
            Beitragsrechnung::STATUS[$r->status] ?? $r->status,
            $link($r),
            false,
        ));
        $bezahlt = Beitragszahlung::whereIn('beitragsrechnung_id', $rechnungen->pluck('id'))->get()->map(function (Beitragszahlung $z) use ($rechnungen, $link) {
            $r = $rechnungen->firstWhere('id', $z->beitragsrechnung_id);

            return $this->eintrag(
                "beitragszahlung-{$z->id}", 'geld', $z->datum,
                "Zahlung Beitrag {$r->jahr}, ".Betrag::mitWaehrung($z->betrag_rappen).($z->storniert_am ? ', rückgebucht' : ''),
                $z->guthaben_id ? 'Mit Guthaben verrechnet' : null,
                $link($r),
                false,
            );
        });

        return $gestellt->concat($bezahlt);
    }

    private function guthaben(Kontakt $k): Collection
    {
        return Guthaben::where('kontakt_id', $k->id)->get()->map(fn (Guthaben $g) => $this->eintrag(
            "guthaben-{$g->id}", 'geld', $g->datum,
            'Guthaben '.Betrag::mitWaehrung($g->betrag_rappen).($g->storniert_am ? ', storniert' : ''),
            $g->verrechnet_am ? 'Verrechnet am '.$g->verrechnet_am->format('d.m.Y') : 'Noch nicht verrechnet',
            null,
            false,
        ));
    }

    private function bescheinigungen(Kontakt $k): Collection
    {
        return Bescheinigung::where('kontakt_id', $k->id)->get()->flatMap(function (Bescheinigung $b) {
            $titel = "Spendenbescheinigung {$b->jahr}".($b->version > 1 ? " (Fassung {$b->version})" : '');
            $liste = [$this->eintrag("bescheinigung-{$b->id}", 'post', $b->ausgestellt_am ?? $b->created_at, $titel.' ausgestellt', Betrag::mitWaehrung($b->betrag_rappen), null, false)];
            if ($b->widerrufen_am) {
                $liste[] = $this->eintrag("bescheinigung-{$b->id}-widerrufen", 'post', $b->widerrufen_am, $titel.' widerrufen');
            }

            return $liste;
        });
    }

    private function selbstpflege(Kontakt $k): Collection
    {
        return SelbstpflegeAnfrage::where('kontakt_id', $k->id)->get()->flatMap(function (SelbstpflegeAnfrage $a) {
            $liste = [];
            if ($a->geoeffnet_am) {
                $liste[] = $this->eintrag("selbstpflege-{$a->id}-geoeffnet", 'selbstpflege', $a->geoeffnet_am, 'Link zum Prüfen der Angaben geöffnet');
            }
            if ($a->eingereicht_am) {
                $bestaetigt = $a->status === 'bestaetigt' || ($a->aenderungen === null || $a->aenderungen === []);
                $liste[] = $this->eintrag(
                    "selbstpflege-{$a->id}-eingereicht", 'selbstpflege', $a->eingereicht_am,
                    $bestaetigt ? 'Angaben bestätigt' : 'Änderungen eingereicht',
                    $bestaetigt ? null : $this->felder(array_keys((array) $a->aenderungen)),
                );
            }
            if ($a->erledigt_am && in_array($a->status, ['uebernommen', 'abgelehnt'], true)) {
                $liste[] = $this->eintrag("selbstpflege-{$a->id}-erledigt", 'selbstpflege', $a->erledigt_am, $a->status === 'uebernommen' ? 'Änderungen übernommen' : 'Änderungen abgelehnt');
            }

            return $liste;
        });
    }

    /** Audit entries of the contact and of its memberships, bank accounts and relationships. */
    private function aenderungen(Kontakt $k): Collection
    {
        $ids = ['Kontakt' => [$k->id]];
        $ids['Mitgliedschaft'] = Mitgliedschaft::where('kontakt_id', $k->id)->pluck('id')->all();
        $ids['Bankverbindung'] = Bankverbindung::where('kontakt_id', $k->id)->pluck('id')->all();
        $ids['Beziehung'] = Beziehung::where('kontakt_id', $k->id)->orWhere('bezogener_kontakt_id', $k->id)->pluck('id')->all();
        // Removed ones are only known from their creation entry, which names the contact.
        foreach (self::UNTEROBJEKTE as $typ) {
            $ids[$typ] = array_values(array_unique([
                ...$ids[$typ],
                ...Protokoll::where('objekt_typ', $typ)->where('aktion', 'erstellt')
                    // The id was logged as given: a number from code, a string from a form.
                    ->where(fn ($q) => $q->whereIn('aenderungen->kontakt_id', [$k->id, (string) $k->id])
                        ->orWhereIn('aenderungen->bezogener_kontakt_id', [$k->id, (string) $k->id]))
                    ->pluck('objekt_id')->all(),
            ]));
        }

        return Protokoll::with('user:id,name')
            ->where(function ($q) use ($ids) {
                foreach ($ids as $typ => $liste) {
                    if ($liste) {
                        $q->orWhere(fn ($q) => $q->where('objekt_typ', $typ)->whereIn('objekt_id', $liste));
                    }
                }
            })
            ->latest('id')->limit(self::GRENZE)->get()
            ->map(function (Protokoll $p) {
                $titel = in_array($p->aktion, self::STANDARDAKTIONEN, true) ? "{$p->objekt_typ} {$p->aktion}" : ucfirst($p->aktion);
                $felder = $p->aktion === 'geändert' && is_array($p->aenderungen) ? $this->felder(array_keys($p->aenderungen)) : null;
                $detail = collect([$felder, $p->user ? "von {$p->user->name}" : null])->filter()->implode(' · ');

                return $this->eintrag("protokoll-{$p->id}", 'aenderungen', $p->created_at, $titel, $detail ?: null);
            });
    }

    private function felder(array $schluessel): ?string
    {
        $namen = array_unique(array_map(fn ($f) => self::FELDNAMEN[$f] ?? $f, array_diff($schluessel, ['kontakt_id'])));

        return $namen ? implode(', ', $namen) : null;
    }
}
