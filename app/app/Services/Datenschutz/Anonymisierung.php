<?php

namespace App\Services\Datenschutz;

use App\Models\Bankbuchung;
use App\Models\Bankverbindung;
use App\Models\Beitragsrechnung;
use App\Models\Bescheinigung;
use App\Models\Beziehung;
use App\Models\Guthaben;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\KontaktEmail;
use App\Models\Mitgliedschaft;
use App\Models\OnlineSpende;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\Verdankung;
use App\Models\Verlaufseintrag;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes a person's data while amounts, dates and purposes stay for the legal retention period
 * (bookkeeping records: 10 years in CH and DE). Receipts and letters are generated on demand,
 * so after this they show the anonymised name.
 */
class Anonymisierung
{
    public const NAME = 'Anonymisiert';

    /** Personal fields of the contact that are emptied. */
    private const FELDER = ['anrede', 'titel', 'vorname', 'firma', 'adresszusatz', 'strasse', 'postfach', 'plz', 'ort', 'email', 'telefon', 'geburtsdatum', 'notiz'];

    public function anonymisiere(Kontakt $k): void
    {
        if ($k->anonymisiert_am) {
            throw new RuntimeException('Dieser Kontakt ist bereits anonymisiert.');
        }

        DB::transaction(function () use ($k) {
            $haushaltId = $k->haushalt_id;
            $ids = $this->objektIds($k);

            // Query updates on purpose: the audit trail must not record the old values.
            Kontakt::whereKey($k->id)->update([
                ...array_fill_keys(self::FELDER, null),
                'nachname' => $k->istOrganisation() ? null : self::NAME,
                'firma' => $k->istOrganisation() ? self::NAME : null,
                'haushalt_id' => null,
                'keine_post' => true,
                'keine_mail' => true,
                'anonymisiert_am' => now(),
            ]);

            Bankverbindung::where('kontakt_id', $k->id)->delete();
            KontaktEmail::where('kontakt_id', $k->id)->delete();
            DB::table('kategorie_kontakt')->where('kontakt_id', $k->id)->delete();
            Beziehung::where('kontakt_id', $k->id)->orWhere('bezogener_kontakt_id', $k->id)->delete();
            SelbstpflegeAnfrage::where('kontakt_id', $k->id)->delete();
            // Notes of calls and meetings are no bookkeeping records: they go entirely, files included.
            Verlaufseintrag::spurlosEntfernen($k->id);
            Sendung::where('kontakt_id', $k->id)->where('status', 'wartend')->delete();
            Sendung::where('kontakt_id', $k->id)->update(['email' => null, 'fehler' => null]);
            // No more invoices or thank-you letters to someone who asked to be forgotten.
            Mitgliedschaft::where('kontakt_id', $k->id)->where(fn ($q) => $q->whereNull('ende')->orWhere('ende', '>', today()))->update(['ende' => today()]);
            Spende::where('kontakt_id', $k->id)->where('dank_status', 'vorgeschlagen')->update(['dank_status' => 'nicht_noetig']);
            Spende::where('kontakt_id', $k->id)->update(['vermerk' => null]);
            Verdankung::where('kontakt_id', $k->id)->update(['notiz' => null]);
            Bankbuchung::where('kontakt_id', $k->id)->update(['gegenpartei_name' => self::NAME, 'gegenpartei_adresse' => null, 'gegenpartei_land' => null, 'gegenpartei_iban' => null, 'mitteilung' => null, 'vorschlag' => null]);
            OnlineSpende::where('kontakt_id', $k->id)->update([
                'vorname' => null, 'nachname' => self::NAME, 'firma' => null, 'email' => null,
                'strasse' => null, 'plz' => null, 'ort' => null, 'zweck' => null, 'hinweis' => null,
            ]);

            // Audit entries keep what happened and when, not who or which values.
            foreach ($ids as $typ => $liste) {
                if ($liste) {
                    Protokoll::where('objekt_typ', $typ)->whereIn('objekt_id', $liste)->update(['bezeichnung' => self::NAME, 'aenderungen' => null]);
                }
            }

            if ($haushaltId && ! Kontakt::where('haushalt_id', $haushaltId)->exists()) {
                Haushalt::whereKey($haushaltId)->delete();
            }

            Protokoll::schreibe('anonymisiert', $k->fresh());
        });
    }

    /** @return array<string, list<int>> objects whose audit entries may name the person */
    private function objektIds(Kontakt $k): array
    {
        return [
            'Kontakt' => [$k->id],
            'Bankverbindung' => Bankverbindung::where('kontakt_id', $k->id)->pluck('id')->all(),
            'KontaktEmail' => KontaktEmail::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Beziehung' => Beziehung::where('kontakt_id', $k->id)->orWhere('bezogener_kontakt_id', $k->id)->pluck('id')->all(),
            'Mitgliedschaft' => Mitgliedschaft::where('kontakt_id', $k->id)->pluck('id')->all(),
            'SelbstpflegeAnfrage' => SelbstpflegeAnfrage::where('kontakt_id', $k->id)->pluck('id')->all(),
            'OnlineSpende' => OnlineSpende::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Bankbuchung' => Bankbuchung::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Spende' => Spende::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Beitragsrechnung' => Beitragsrechnung::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Bescheinigung' => Bescheinigung::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Verdankung' => Verdankung::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Guthaben' => Guthaben::where('kontakt_id', $k->id)->pluck('id')->all(),
            'Haushalt' => $k->haushalt_id && Kontakt::where('haushalt_id', $k->haushalt_id)->count() === 1 ? [$k->haushalt_id] : [],
        ];
    }
}
