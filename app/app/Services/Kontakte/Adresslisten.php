<?php

namespace App\Services\Kontakte;

use App\Models\Anrede;
use App\Models\Kategorie;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Support\StandardVorlagen;
use Illuminate\Support\Collection;

/**
 * The ready-made address lists: active members, and one list per category. The same keys choose
 * the recipients of a circular letter ("mitglieder" or "kategorie:ID").
 */
class Adresslisten
{
    public const MITGLIEDER = 'mitglieder';

    /** @return array<string, string> key => name */
    public static function alle(): array
    {
        return [self::MITGLIEDER => 'Mitglieder',
            ...Kategorie::orderBy('name')->get()->mapWithKeys(fn (Kategorie $k) => ["kategorie:{$k->id}" => $k->name])->all()];
    }

    public static function kategorieId(string $liste): ?int
    {
        return str_starts_with($liste, 'kategorie:') ? (int) substr($liste, 10) : null;
    }

    /** @return Collection<int, Kontakt> everyone on the list, reachable or not; nobody for an unknown list */
    public function kontakte(string $liste): Collection
    {
        $kategorie = self::kategorieId($liste);
        if ($kategorie === null && $liste !== self::MITGLIEDER) {
            return new Collection;
        }

        return Kontakt::whereNull('anonymisiert_am')
            ->when($kategorie !== null, fn ($q) => $q->whereHas('kategorien', fn ($k) => $k->where('kategorien.id', $kategorie)),
                fn ($q) => $q->whereHas('mitgliedschaften', fn ($m) => $m->aktivAm(today())))
            ->orderByRaw('COALESCE(nachname, firma)')->orderBy('vorname')->orderBy('id')->get();
    }

    /**
     * Who gets a label: one per person, or one for several people of a household at the same address.
     *
     * @param  Collection<int, Kontakt>  $kontakte
     * @return Collection<int, Collection<int, Kontakt>>
     */
    public function etiketten(Collection $kontakte): Collection
    {
        return $kontakte->filter(fn (Kontakt $k) => self::perPost($k))
            ->groupBy(fn (Kontakt $k) => $k->couvertSchluessel() ?? "einzeln|{$k->id}")
            ->map->values()->values();
    }

    /** @return list<string> address lines of one label */
    public function adresse(Collection $personen, Organisation $o): array
    {
        return $personen->count() > 1 ? Kontakt::gemeinsameAdresszeilen($personen, $o->land) : $personen->first()->adresszeilen($o->land);
    }

    public const SPALTEN = ['Nummer', 'Art', 'Anrede', 'Titel', 'Vorname', 'Nachname', 'Organisation', 'Adresszusatz', 'Strasse', 'Postfach',
        'PLZ', 'Ort', 'Land', 'E-Mail', 'Telefon', 'Sprache', 'Briefanrede', 'Per E-Mail', 'Per Post'];

    /**
     * Rows for SPALTEN. Notes and dates of birth stay out: an address list does not need them.
     * The last two columns say whether the person may and can be written to that way.
     *
     * @param  Collection<int, Kontakt>  $kontakte
     * @return list<array>
     */
    public function zeilen(Collection $kontakte, Organisation $o): array
    {
        $anreden = Anrede::optionen();

        return $kontakte->map(function (Kontakt $k) use ($anreden, $o) {
            $werte = StandardVorlagen::kontaktWerte($k);

            return [
                $k->id, Kontakt::TYPEN[$k->typ] ?? $k->typ, $anreden[$k->anrede] ?? '', $k->titel, $k->vorname, $k->nachname, $k->firma,
                $k->adresszusatz, $k->strasse, $k->postfach, $k->plz, $k->ort, Kontakt::LAENDER[$k->land] ?? $k->land,
                $k->email, $k->telefon, Kontakt::SPRACHEN[$k->sprache] ?? $k->sprache,
                $werte[$k->anredeformFuer($o) === 'sie' ? 'anrede' : 'anrede_du'],
                $k->istPerMailErreichbar() ? 'Ja' : 'Nein', self::perPost($k) ? 'Ja' : 'Nein',
            ];
        })->all();
    }

    private static function perPost(Kontakt $k): bool
    {
        return ! $k->keine_post && $k->hatPostadresse();
    }
}
