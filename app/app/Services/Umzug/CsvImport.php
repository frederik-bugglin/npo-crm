<?php

namespace App\Services\Umzug;

use App\Models\Anrede;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Spende;
use App\Rules\Postleitzahl;
use App\Support\Betrag;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Moving in from other software: reads a CSV export, guesses which column is which,
 * checks every row and only then creates contacts, memberships, households or donations.
 */
class CsvImport
{
    public const MAX_ZEILEN = 5000;

    public const ARTEN = ['kontakte' => 'Kontakte mit Mitgliedschaft', 'spenden' => 'Spenden früherer Jahre'];

    /**
     * Target fields per import type: label and the column names other programs and spreadsheets use.
     * Matching ignores case, spaces and punctuation.
     */
    public const ZIELE = [
        'kontakte' => [
            'anrede' => ['Anrede', ['anrede', 'salutation']],
            'titel' => ['Titel', ['titel', 'title']],
            'vorname' => ['Vorname', ['vorname', 'firstname', 'prenom']],
            'nachname' => ['Nachname', ['nachname', 'name', 'familienname', 'lastname', 'nom']],
            'firma' => ['Organisation', ['firma', 'organisation', 'unternehmen', 'company', 'institution']],
            'adresszusatz' => ['Adresszusatz', ['adresszusatz', 'zusatz', 'co', 'adresse2']],
            'strasse' => ['Strasse', ['strasse', 'straße', 'adresse', 'strassenr', 'strasseundnr', 'address', 'rue']],
            'postfach' => ['Postfach', ['postfach']],
            'plz' => ['PLZ', ['plz', 'postleitzahl', 'zip', 'npa']],
            'ort' => ['Ort', ['ort', 'wohnort', 'stadt', 'city', 'localite']],
            'land' => ['Land', ['land', 'country', 'pays']],
            'email' => ['E-Mail', ['email', 'e-mail', 'mail', 'email1', 'emailprivat', 'emailadresse']],
            'telefon' => ['Telefon', ['telefon', 'tel', 'telefonprivat', 'mobile', 'mobil', 'handy', 'natel', 'phone']],
            'geburtsdatum' => ['Geburtsdatum', ['geburtsdatum', 'geburtstag', 'jahrgang', 'birthday']],
            'notiz' => ['Notiz', ['notiz', 'bemerkung', 'bemerkungen', 'kommentar', 'notes']],
            'mitgliedschaft' => ['Art der Mitgliedschaft', ['mitgliedschaft', 'mitgliederkategorie', 'kategorie', 'mitgliedschaftsart', 'mitgliedertyp', 'status']],
            'eintritt' => ['Eintritt', ['eintritt', 'eintrittsdatum', 'mitgliedseit', 'beitritt']],
            'austritt' => ['Austritt', ['austritt', 'austrittsdatum']],
            'beitrag' => ['Eigener Beitrag in CHF', ['beitrag', 'jahresbeitrag', 'mitgliederbeitrag']],
            'haushalt' => ['Haushalt', ['haushalt', 'familie', 'haushaltsnr', 'familiennr']],
        ],
        'spenden' => [
            'email' => ['E-Mail', ['email', 'e-mail', 'mail']],
            'vorname' => ['Vorname', ['vorname', 'firstname']],
            'nachname' => ['Nachname', ['nachname', 'name', 'lastname']],
            'firma' => ['Organisation', ['firma', 'organisation', 'company']],
            'plz' => ['PLZ', ['plz', 'postleitzahl', 'zip']],
            'betrag' => ['Betrag in CHF', ['betrag', 'spende', 'amount', 'chf', 'summe']],
            'datum' => ['Datum', ['datum', 'spendendatum', 'valuta', 'date', 'buchungsdatum']],
            'zweck' => ['Zweck', ['zweck', 'verwendungszweck', 'projekt', 'fonds', 'mitteilung']],
        ],
    ];

    private const ANREDEN = ['frau' => 'frau', 'herr' => 'herr', 'madame' => 'frau', 'monsieur' => 'herr', 'mme' => 'frau', 'm' => 'herr', 'hr' => 'herr', 'fr' => 'frau'];

    private const LAENDER = ['schweiz' => 'CH', 'ch' => 'CH', 'che' => 'CH', 'suisse' => 'CH', 'svizzera' => 'CH', 'liechtenstein' => 'LI', 'li' => 'LI',
        'deutschland' => 'DE', 'de' => 'DE', 'deu' => 'DE', 'österreich' => 'AT', 'oesterreich' => 'AT', 'at' => 'AT', 'aut' => 'AT',
        'frankreich' => 'FR', 'france' => 'FR', 'fr' => 'FR', 'italien' => 'IT', 'italia' => 'IT', 'it' => 'IT'];

    /**
     * Reads a CSV export in UTF-8 or Windows-1252, with ; , or tab as separator.
     *
     * @return array{kopf: list<string>, zeilen: list<list<string>>}
     */
    public function lesen(string $pfad): array
    {
        $inhalt = (string) file_get_contents($pfad);
        $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);
        if (! mb_check_encoding($inhalt, 'UTF-8')) {
            $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
        }
        $ersteZeile = strtok($inhalt, "\n") ?: '';
        $trenner = collect([';', ',', "\t"])->sortByDesc(fn ($t) => substr_count($ersteZeile, $t))->first();

        $strom = fopen('php://temp', 'r+');
        fwrite($strom, $inhalt);
        rewind($strom);
        $zeilen = [];
        while (($zeile = fgetcsv($strom, null, $trenner, '"', '')) !== false) {
            if ($zeile === [null] || implode('', $zeile) === '') {
                continue;
            }
            $zeilen[] = array_map(fn ($w) => trim((string) $w), $zeile);
        }
        fclose($strom);
        $kopf = array_shift($zeilen) ?? [];

        return ['kopf' => $kopf, 'zeilen' => $zeilen];
    }

    /** @return array<int, string> column index => target field, guessed from the header */
    public function vorschlag(array $kopf, string $art): array
    {
        $vergeben = [];
        $zuordnung = [];
        foreach ($kopf as $i => $spalte) {
            $schluessel = $this->normalisiere($spalte);
            foreach (self::ZIELE[$art] as $feld => [$label, $namen]) {
                // The column title of our own template is recognised as well.
                if (! isset($vergeben[$feld]) && in_array($schluessel, array_map(fn ($n) => $this->normalisiere($n), [$label, ...$namen]), true)) {
                    $zuordnung[$i] = $feld;
                    $vergeben[$feld] = true;
                    break;
                }
            }
        }

        return $zuordnung;
    }

    /** The organisation's salutations, loaded once per import. */
    private ?array $anreden = null;

    private function normalisiere(string $text): string
    {
        return preg_replace('/[^a-z0-9äöüß]/u', '', mb_strtolower($text));
    }

    /**
     * Checks every row with the given column mapping.
     *
     * @return Collection<int, array{nr: int, werte: array, fehler: list<string>, dublette: ?string, kontakt_id: ?int}>
     */
    public function pruefen(array $zeilen, array $zuordnung, string $art): Collection
    {
        $bestand = $this->bestand();
        $inDatei = [];

        return collect($zeilen)->values()->map(function (array $zeile, int $i) use ($zuordnung, $art, $bestand, &$inDatei) {
            $roh = [];
            foreach ($zuordnung as $index => $feld) {
                if ($feld !== '' && isset(self::ZIELE[$art][$feld])) {
                    $roh[$feld] = $zeile[$index] ?? '';
                }
            }
            [$werte, $fehler] = $art === 'kontakte' ? $this->kontaktWerte($roh) : $this->spendenWerte($roh);
            $schluessel = $this->schluessel($werte);
            $treffer = $schluessel['email'] && isset($bestand['email'][$schluessel['email']]) ? $bestand['email'][$schluessel['email']]
                : ($schluessel['name'] && isset($bestand['name'][$schluessel['name']]) ? $bestand['name'][$schluessel['name']] : null);

            $dublette = null;
            if ($art === 'kontakte') {
                $dublette = $treffer !== null ? 'bestand' : (collect($schluessel)->filter()->contains(fn ($s) => isset($inDatei[$s])) ? 'datei' : null);
                foreach (array_filter($schluessel) as $s) {
                    $inDatei[$s] = true;
                }
                $treffer = $treffer ?: null;
            } elseif ($fehler === [] && $treffer === null) {
                $fehler[] = 'Kein passender Kontakt (gesucht über E-Mail, sonst Name und PLZ)';
            } elseif ($fehler === [] && $treffer === 0) {
                $fehler[] = 'Mehrere passende Kontakte. Ergänze Name und PLZ oder führe die Dubletten zuerst zusammen';
                $treffer = null;
            } elseif ($fehler === []) {
                // The same donation already in the CRM or twice in the file is most likely imported before.
                $sig = $treffer.'|'.$werte['datum'].'|'.$werte['betrag'];
                $dublette = isset($bestand['spenden'][$sig]) ? 'bestand' : (isset($inDatei[$sig]) ? 'datei' : null);
                $inDatei[$sig] = true;
            }

            return ['nr' => $i + 2, 'werte' => $werte, 'fehler' => $fehler, 'dublette' => $dublette, 'kontakt_id' => $treffer];
        });
    }

    /** Existing contacts by e-mail and by name plus postal code, for duplicate checks and donation matching. */
    private function bestand(): array
    {
        $email = [];
        $name = [];
        // A key shared by several contacts (e.g. a family e-mail) maps to 0: a match, but not a unique one.
        $merke = function (array &$liste, string $key, int $id) {
            $liste[$key] = isset($liste[$key]) && $liste[$key] !== $id ? 0 : $id;
        };
        foreach (Kontakt::query()->get(['id', 'typ', 'vorname', 'nachname', 'firma', 'email', 'plz']) as $k) {
            if (filled($k->email)) {
                $merke($email, mb_strtolower($k->email), $k->id);
            }
            $merke($name, $this->nameSchluessel($k->only(['vorname', 'nachname', 'firma', 'plz'])), $k->id);
        }

        $spenden = Spende::query()->get(['kontakt_id', 'datum', 'betrag_rappen'])
            ->mapWithKeys(fn (Spende $s) => [$s->kontakt_id.'|'.$s->datum->format('Y-m-d').'|'.$s->betrag_rappen => true])->all();

        return ['email' => $email, 'name' => $name, 'spenden' => $spenden];
    }

    private function schluessel(array $w): array
    {
        $hatName = filled($w['nachname'] ?? null) || filled($w['firma'] ?? null);

        return [
            'email' => filled($w['email'] ?? null) ? mb_strtolower($w['email']) : null,
            'name' => $hatName ? $this->nameSchluessel($w) : null,
        ];
    }

    private function nameSchluessel(array $w): string
    {
        $name = filled($w['nachname'] ?? null) ? trim(($w['nachname'] ?? '').' '.($w['vorname'] ?? '')) : ($w['firma'] ?? '');

        return mb_strtolower(trim($name)).'|'.($w['plz'] ?? '');
    }

    /** Matches a salutation by its usual spellings or by the name the organisation gave it. */
    private function anrede(string $roh): ?string
    {
        $optionen = $this->anreden ??= Anrede::optionen();
        $schluessel = self::ANREDEN[$this->normalisiere($roh)] ?? null;
        if ($schluessel && isset($optionen[$schluessel])) {
            return $schluessel;
        }
        $treffer = array_search(mb_strtolower(trim($roh)), array_map('mb_strtolower', $optionen), true);

        return $treffer !== false ? $treffer : (isset($optionen['divers']) ? 'divers' : null);
    }

    private function kontaktWerte(array $roh): array
    {
        $fehler = [];
        $w = array_map(fn ($v) => $v === '' ? null : $v, $roh);
        $w['typ'] = blank($w['nachname'] ?? null) && filled($w['firma'] ?? null) ? 'organisation' : 'person';
        if (isset($w['anrede'])) {
            $w['anrede'] = $this->anrede($w['anrede']);
        }
        $w['land'] = isset($w['land']) ? (self::LAENDER[mb_strtolower(trim($w['land']))] ?? null) : 'CH';
        if ($w['land'] === null) {
            $fehler[] = "Unbekanntes Land «{$roh['land']}»";
            $w['land'] = 'CH';
        }
        if (isset($w['email'])) {
            $w['email'] = mb_strtolower($w['email']);
        }
        foreach (['geburtsdatum', 'eintritt', 'austritt'] as $feld) {
            if (isset($w[$feld])) {
                $datum = $this->datum($w[$feld]);
                if ($datum === null) {
                    $fehler[] = "Datum «{$w[$feld]}» nicht lesbar";
                }
                $w[$feld] = $datum;
            }
        }
        if (isset($w['beitrag'])) {
            $rappen = Betrag::lies($w['beitrag']);
            if ($rappen === null) {
                $fehler[] = "Beitrag «{$w['beitrag']}» ist kein Betrag";
            }
            $w['beitrag'] = $rappen;
        }

        $v = Validator::make($w, [
            'nachname' => [$w['typ'] === 'person' ? 'required' : 'nullable', 'string', 'max:70'],
            'firma' => ['nullable', 'string', 'max:70'],
            'vorname' => ['nullable', 'string', 'max:70'],
            'strasse' => ['nullable', 'string', 'max:70'],
            'ort' => ['nullable', 'string', 'max:35'],
            'plz' => ['nullable', 'string', 'max:10', new Postleitzahl($w['land'])],
            'email' => ['nullable', 'email', 'max:255'],
        ], ['nachname.required' => 'Nachname oder Organisation fehlt']);
        $fehler = [...$fehler, ...$v->errors()->all()];

        return [$w, $fehler];
    }

    private function spendenWerte(array $roh): array
    {
        $fehler = [];
        $w = array_map(fn ($v) => $v === '' ? null : $v, $roh);
        if (isset($w['email'])) {
            $w['email'] = mb_strtolower($w['email']);
        }
        $w['betrag'] = Betrag::lies($w['betrag'] ?? null);
        if (! $w['betrag'] || $w['betrag'] <= 0) {
            $fehler[] = 'Betrag fehlt oder ist nicht lesbar';
        }
        $w['datum'] = isset($w['datum']) ? $this->datum($w['datum']) : null;
        if (! $w['datum']) {
            $fehler[] = 'Datum fehlt oder ist nicht lesbar';
        }

        return [$w, $fehler];
    }

    /** Accepts 31.12.2024, 31.12.24, 2024-12-31 and 31/12/2024; a bare year counts as 1 January. */
    private function datum(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/^\d{4}$/', $text)) {
            return "{$text}-01-01";
        }
        foreach (['d.m.Y', 'd.m.y', 'Y-m-d', 'd/m/Y', 'j.n.Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $text);
                // The round trip rejects overflowing dates such as 31.02.2024.
                if ($d && $d->format($format) === $text) {
                    return $d->year >= 1900 && $d->year <= 2100 ? $d->format('Y-m-d') : null;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /** Membership types named in the file that do not exist yet. */
    public function neueTypen(Collection $geprueft): Collection
    {
        $vorhanden = Mitgliedschaftstyp::pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();

        return $geprueft->pluck('werte.mitgliedschaft')->filter()->unique(fn ($n) => mb_strtolower($n))
            ->reject(fn ($n) => $vorhanden->has(mb_strtolower($n)))->values();
    }

    /**
     * Creates what the check allows. Rows with errors are never imported; duplicates only if asked to.
     *
     * @return array{angelegt: int, uebersprungen: int}
     */
    public function importieren(Collection $geprueft, string $art, bool $dublettenAnlegen): array
    {
        return DB::transaction(function () use ($geprueft, $art, $dublettenAnlegen) {
            $ok = $geprueft->filter(fn ($z) => $z['fehler'] === [] && ($dublettenAnlegen || $z['dublette'] === null));
            $art === 'kontakte' ? $this->kontakteAnlegen($ok) : $this->spendenAnlegen($ok);
            $zahl = ['angelegt' => $ok->count(), 'uebersprungen' => $geprueft->count() - $ok->count()];
            Protokoll::schreibe('CSV-Import', Organisation::aktuelle(), ['art' => self::ARTEN[$art], ...$zahl]);

            return $zahl;
        });
    }

    private function kontakteAnlegen(Collection $zeilen): void
    {
        $typen = Mitgliedschaftstyp::get()->keyBy(fn ($t) => mb_strtolower($t->name));
        $haushalte = [];
        foreach ($zeilen as $z) {
            $w = $z['werte'];
            $haushaltId = null;
            if (filled($w['haushalt'] ?? null)) {
                $haushaltId = $haushalte[$w['haushalt']] ??= Haushalt::create(['name' => 'Haushalt '.($w['nachname'] ?? $w['haushalt'])])->id;
            }
            $k = Kontakt::create([...array_intersect_key($w, array_flip(Kontakt::FELDER)), 'haushalt_id' => $haushaltId]);
            if (filled($w['mitgliedschaft'] ?? null)) {
                $typ = $typen[mb_strtolower($w['mitgliedschaft'])] ??= Mitgliedschaftstyp::create(['name' => $w['mitgliedschaft'], 'beitrag_rappen' => 0, 'aktiv' => true]);
                Mitgliedschaft::create([
                    'kontakt_id' => $k->id,
                    'mitgliedschaftstyp_id' => $typ->id,
                    'beitrag_rappen' => $w['beitrag'] ?? null,
                    'beginn' => $w['eintritt'] ?? today()->format('Y-m-d'),
                    'ende' => $w['austritt'] ?? null,
                ]);
            }
        }
    }

    private function spendenAnlegen(Collection $zeilen): void
    {
        foreach ($zeilen as $z) {
            Spende::create([
                'kontakt_id' => $z['kontakt_id'],
                'betrag_rappen' => $z['werte']['betrag'],
                'datum' => $z['werte']['datum'],
                'zweck' => $z['werte']['zweck'] ?? null,
                'zahlungsart' => 'andere',
                'herkunft' => 'csv',
                // Donations from earlier years were thanked in the old system.
                'dank_status' => 'nicht_noetig',
            ]);
        }
    }
}
