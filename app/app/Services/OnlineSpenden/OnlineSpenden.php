<?php

namespace App\Services\OnlineSpenden;

use App\Models\Bankbuchung;
use App\Models\Kontakt;
use App\Models\OnlineSpende;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Spende;
use App\Services\Umzug\CsvImport;
use App\Support\Betrag;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Online donations from a payment provider's export. Each donation is matched like a bank entry:
 * a unique e-mail books it, everything else waits in the review list. The provider's collective credit
 * on the bank account is matched to the donations it pays out, the difference is the provider's fee.
 */
class OnlineSpenden
{
    /**
     * Column names as the providers' exports use them, lower case without spaces or punctuation.
     * Taken from typical exports; extend them when a real export shows other names.
     */
    public const SPALTEN = [
        'transaktions_id' => ['transaktionsid', 'transaktion', 'transactionid', 'transaction', 'id', 'uuid', 'eppTransactionId', 'chargeid', 'paymentid', 'referenz', 'referencenumber', 'transaktionscode', 'txnid'],
        'betrag' => ['betrag', 'amount', 'gross', 'brutto', 'bruttobetrag', 'total', 'amountgross', 'summe'],
        'gebuehr' => ['gebuehr', 'gebühr', 'gebuehren', 'gebühren', 'fee', 'fees', 'transaktionsgebuehr', 'transaktionsgebühr', 'providerfee'],
        'waehrung' => ['waehrung', 'währung', 'currency'],
        'datum' => ['datum', 'date', 'created', 'createdutc', 'createdat', 'zeit', 'timestamp', 'transaktionsdatum', 'zahlungsdatum'],
        'auszahlung' => ['auszahlung', 'auszahlungsid', 'payout', 'payoutid', 'transfer', 'settlement', 'settlementid', 'abrechnung'],
        'status' => ['status', 'zahlungsstatus', 'paymentstatus'],
        'zahlart' => ['zahlart', 'zahlungsmittel', 'zahlungsart', 'paymentmethod', 'paymentmethodtype', 'brand', 'methode'],
        'email' => ['email', 'emailadresse', 'customeremail', 'storedcustomeremail', 'supporteremail', 'spenderemail'],
        'vorname' => ['vorname', 'firstname', 'customerfirstname', 'storedcustomerfirstname', 'supporterfirstname'],
        'nachname' => ['nachname', 'name', 'lastname', 'customerlastname', 'storedcustomerlastname', 'supporterlastname'],
        'firma' => ['firma', 'company', 'organisation', 'storedcustomercompany'],
        'strasse' => ['strasse', 'straße', 'adresse', 'street', 'address', 'addressline1', 'storedcustomerstreet'],
        'plz' => ['plz', 'postleitzahl', 'zip', 'zipcode', 'postalcode', 'postcode', 'storedcustomerzipcode'],
        'ort' => ['ort', 'stadt', 'city', 'storedcustomercity'],
        'land' => ['land', 'country', 'storedcustomercountry'],
        'zweck' => ['zweck', 'verwendungszweck', 'kampagne', 'campaign', 'projekt', 'purpose', 'beschreibung', 'description', 'mitteilung'],
    ];

    private const PFLICHT = ['transaktions_id' => 'Transaktions-ID', 'betrag' => 'Betrag', 'datum' => 'Datum'];

    private const ERFOLG = ['', 'succeeded', 'success', 'successful', 'paid', 'confirmed', 'completed', 'captured', 'settled', 'abgeschlossen', 'erfolgreich', 'bezahlt', 'bestaetigt', 'bestätigt', 'final'];

    private const ERSTATTET = ['refunded', 'refund', 'erstattet', 'rueckerstattet', 'rückerstattet', 'reversed', 'chargeback', 'partiallyrefunded'];

    public function __construct(private CsvImport $csv) {}

    /**
     * Imports an export file. Known transactions are skipped; a known one now marked refunded cancels its donation.
     *
     * @return array{neu: int, automatisch: int, bekannt: int, erstattet: int, uebersprungen: int, fehler: list<string>}
     */
    public function importiere(string $pfad, string $anbieter): array
    {
        $gelesen = $this->csv->lesen($pfad);
        $spalten = $this->spalten($gelesen['kopf']);
        $fehlend = array_diff_key(self::PFLICHT, $spalten);
        if ($fehlend) {
            throw new RuntimeException('Diese Spalten fehlen oder wurden nicht erkannt: '.implode(', ', $fehlend).'. Gefunden: '.implode(', ', array_filter($gelesen['kopf'])).'.');
        }
        $org = Organisation::aktuelle();

        return DB::transaction(function () use ($gelesen, $spalten, $anbieter, $org) {
            $zahl = ['neu' => 0, 'automatisch' => 0, 'bekannt' => 0, 'erstattet' => 0, 'uebersprungen' => 0, 'fehler' => []];
            $importNr = (int) OnlineSpende::max('import_nr') + 1;
            $bekannt = OnlineSpende::where('anbieter', $anbieter)->get()->keyBy('transaktions_id');

            foreach ($gelesen['zeilen'] as $i => $zeile) {
                $w = [];
                foreach ($spalten as $feld => $index) {
                    $w[$feld] = trim((string) ($zeile[$index] ?? ''));
                }
                $status = $this->normalisiere($w['status'] ?? '');
                $id = $w['transaktions_id'];
                if ($id === '') {
                    $zahl['uebersprungen']++;

                    continue;
                }
                if (in_array($status, self::ERSTATTET, true)) {
                    if (($vorhanden = $bekannt->get($id)) && $vorhanden->status !== 'erstattet') {
                        $this->erstatte($vorhanden);
                        $zahl['erstattet']++;
                    } else {
                        $zahl['uebersprungen']++;
                    }

                    continue;
                }
                if ($bekannt->has($id)) {
                    $zahl['bekannt']++;

                    continue;
                }
                // Failed, pending or cancelled payments are no donations.
                if (! in_array($status, self::ERFOLG, true)) {
                    $zahl['uebersprungen']++;

                    continue;
                }
                $betrag = $this->betrag($w['betrag']);
                $datum = $this->datum($w['datum']);
                if ($betrag === null || $betrag <= 0 || $datum === null) {
                    $zahl['fehler'][] = 'Zeile '.($i + 2).': '.($datum === null ? 'Datum nicht lesbar' : 'Betrag nicht lesbar oder nicht positiv').'.';

                    continue;
                }
                $gebuehr = filled($w['gebuehr'] ?? '') ? abs((int) $this->betrag($w['gebuehr'])) : null;
                $spende = new OnlineSpende([
                    'anbieter' => $anbieter,
                    'transaktions_id' => mb_substr($id, 0, 120),
                    'betrag_rappen' => $betrag,
                    'gebuehr_rappen' => $gebuehr,
                    'waehrung' => strtoupper(mb_substr($w['waehrung'] ?? '', 0, 3)) ?: 'CHF',
                    'datum' => $datum,
                    'auszahlung' => filled($w['auszahlung'] ?? '') ? mb_substr($w['auszahlung'], 0, 120) : null,
                    'zahlart' => filled($w['zahlart'] ?? '') ? mb_substr($w['zahlart'], 0, 40) : null,
                    'vorname' => $this->text($w['vorname'] ?? ''),
                    'nachname' => $this->text($w['nachname'] ?? ''),
                    'firma' => $this->text($w['firma'] ?? ''),
                    'email' => filter_var($w['email'] ?? '', FILTER_VALIDATE_EMAIL) ? mb_strtolower($w['email']) : null,
                    'strasse' => $this->text($w['strasse'] ?? ''),
                    'plz' => filled($w['plz'] ?? '') ? mb_substr($w['plz'], 0, 10) : null,
                    'ort' => $this->text($w['ort'] ?? ''),
                    'land' => $this->land($w['land'] ?? ''),
                    'zweck' => $this->text($w['zweck'] ?? ''),
                    'import_nr' => $importNr,
                    'status' => 'vorgeschlagen',
                ]);
                $this->ordneZu($spende, $org);
                $bekannt[$id] = $spende;
                $zahl['neu']++;
                $zahl['automatisch'] += $spende->status === 'automatisch' ? 1 : 0;
            }
            $this->gleicheSammelgutschriftenAb();
            Protokoll::schreibe('Online-Spenden importiert', $org, ['anbieter' => OnlineSpende::ANBIETER[$anbieter], 'neu' => $zahl['neu'], 'erstattet' => $zahl['erstattet']]);

            return $zahl;
        });
    }

    /** @return array<string, int> field => column index */
    public function spalten(array $kopf): array
    {
        $gefunden = [];
        foreach ($kopf as $i => $titel) {
            $schluessel = $this->normalisiere($titel);
            foreach (self::SPALTEN as $feld => $namen) {
                if (! isset($gefunden[$feld]) && in_array($schluessel, array_map(fn ($n) => $this->normalisiere($n), $namen), true)) {
                    $gefunden[$feld] = $i;
                    break;
                }
            }
        }

        return $gefunden;
    }

    /** A unique e-mail books the donation; a unique name with postal code is only proposed. */
    private function ordneZu(OnlineSpende $s, Organisation $org): void
    {
        if ($s->waehrung !== ($org->waehrung ?: 'CHF')) {
            $this->pruefen($s, null, "Andere Währung ({$s->waehrung}).");

            return;
        }
        $perMail = $s->email ? Kontakt::whereRaw('lower(email) = ?', [$s->email])->limit(2)->get() : collect();
        if ($perMail->count() === 1) {
            $s->fill(['status' => 'automatisch', 'kontakt_id' => $perMail->first()->id, 'hinweis' => null])->save();
            $this->verbuche($s);

            return;
        }
        if ($perMail->count() > 1) {
            $this->pruefen($s, null, 'Mehrere Kontakte mit dieser E-Mail.');

            return;
        }
        $vorschlag = $this->nachName($s);
        $this->pruefen($s, $vorschlag, $vorschlag ? 'Vorschlag über Name und PLZ.' : 'Neue Spenderin oder neuer Spender.');
    }

    private function nachName(OnlineSpende $s): ?Kontakt
    {
        if (blank($s->nachname) && blank($s->firma)) {
            return null;
        }
        $treffer = Kontakt::query()
            ->when(filled($s->nachname),
                fn ($q) => $q->whereRaw('lower(nachname) = ?', [mb_strtolower($s->nachname)])->when(filled($s->vorname), fn ($q) => $q->whereRaw('lower(vorname) = ?', [mb_strtolower($s->vorname)])),
                fn ($q) => $q->whereRaw('lower(firma) = ?', [mb_strtolower($s->firma)]))
            ->when(filled($s->plz), fn ($q) => $q->where('plz', $s->plz))
            ->limit(2)->get();

        return $treffer->count() === 1 ? $treffer->first() : null;
    }

    private function pruefen(OnlineSpende $s, ?Kontakt $vorschlag, string $hinweis): void
    {
        $s->fill(['status' => 'vorgeschlagen', 'kontakt_id' => $vorschlag?->id, 'hinweis' => $hinweis])->save();
    }

    private function verbuche(OnlineSpende $s): void
    {
        Spende::create([
            'kontakt_id' => $s->kontakt_id,
            'betrag_rappen' => $s->betrag_rappen,
            'datum' => $s->datum,
            'zahlungsart' => 'online',
            'zweck' => $s->zweck ? mb_substr($s->zweck, 0, 255) : null,
            'vermerk' => trim(OnlineSpende::ANBIETER[$s->anbieter].' '.($s->zahlart ?? '')),
            'herkunft' => 'anbieter',
            'online_spende_id' => $s->id,
            'transaktions_id' => $s->transaktions_id,
        ]);
    }

    /** Confirms a donation from the review list for the chosen contact. */
    public function bestaetige(OnlineSpende $s, Kontakt $kontakt): void
    {
        DB::transaction(function () use ($s, $kontakt) {
            $s = $this->offenGesperrt($s);
            if ($s->waehrung !== (Organisation::aktuelle()->waehrung ?: 'CHF')) {
                throw new RuntimeException("Die Spende ist in {$s->waehrung}. Erfasse den gutgeschriebenen Betrag in Franken von Hand beim Kontakt.");
            }
            $s->fill(['status' => 'bestaetigt', 'kontakt_id' => $kontakt->id, 'hinweis' => null])->save();
            $this->verbuche($s);
            Protokoll::schreibe('zugeordnet', $s, ['kontakt' => ['alt' => null, 'neu' => $kontakt->anzeigename()]]);
        });
    }

    /** A new contact from the donor's details, then the donation is confirmed for it. */
    public function kontaktAnlegen(OnlineSpende $s): Kontakt
    {
        return DB::transaction(function () use ($s) {
            $s = $this->offenGesperrt($s);
            $kontakt = Kontakt::create([
                'typ' => blank($s->nachname) && filled($s->firma) ? 'organisation' : 'person',
                'vorname' => $s->vorname,
                'nachname' => $s->nachname ?: (blank($s->firma) ? ($s->email ?: 'Unbekannt') : null),
                'firma' => $s->firma,
                'email' => $s->email,
                'strasse' => $s->strasse,
                'plz' => $s->plz,
                'ort' => $s->ort,
                'land' => $s->land ?: 'CH',
            ]);
            $this->bestaetige($s, $kontakt);

            return $kontakt;
        });
    }

    /** New contacts for every donation in the review list that has no proposal and no e-mail conflict. */
    public function alleNeuenAnlegen(): int
    {
        $neu = OnlineSpende::pruefliste()->whereNull('kontakt_id')->where('hinweis', 'Neue Spenderin oder neuer Spender.')
            ->where(fn ($q) => $q->whereNotNull('nachname')->orWhereNotNull('firma'))->get();
        // One contact per e-mail, even if a donor gave twice in the same export.
        $angelegt = [];
        foreach ($neu as $s) {
            $vorhanden = $s->email ? ($angelegt[$s->email] ?? null) : null;
            if ($vorhanden) {
                $this->bestaetige($s, $vorhanden);
            } else {
                $kontakt = $this->kontaktAnlegen($s);
                if ($s->email) {
                    $angelegt[$s->email] = $kontakt;
                }
            }
        }

        return $neu->count();
    }

    public function ignoriere(OnlineSpende $s): void
    {
        DB::transaction(fn () => $this->offenGesperrt($s)->fill(['status' => 'ignoriert', 'hinweis' => null])->save());
    }

    /** The provider refunded the donation: it drops off the receipt and counts no longer for the payout. */
    private function erstatte(OnlineSpende $s): void
    {
        $s->spende?->update(['storniert_am' => today()]);
        $s->fill(['status' => 'erstattet', 'hinweis' => 'Vom Anbieter erstattet.'])->save();
        Protokoll::schreibe('erstattet', $s, []);
    }

    private function offenGesperrt(OnlineSpende $s): OnlineSpende
    {
        $frisch = OnlineSpende::lockForUpdate()->findOrFail($s->id);
        if ($frisch->status !== 'vorgeschlagen') {
            throw new RuntimeException('Diese Spende ist schon erledigt. Lade die Seite neu.');
        }

        return $frisch;
    }

    /**
     * Open payouts: donations paid out together and not yet matched to a bank credit.
     *
     * @return Collection<string, array{gruppe: string, anbieter: string, auszahlung: ?string, anzahl: int, brutto: int, gebuehr: int, netto: int, bis: string, gebuehr_bekannt: bool}>
     */
    public function offeneAuszahlungen(): Collection
    {
        return OnlineSpende::verbucht()->whereNull('bankbuchung_id')->orderBy('datum')->get()
            ->groupBy(fn (OnlineSpende $s) => $s->gruppe())
            ->map(fn (Collection $liste, string $gruppe) => [
                'gruppe' => $gruppe,
                'anbieter' => $liste->first()->anbieter,
                'auszahlung' => $liste->first()->auszahlung,
                'anzahl' => $liste->count(),
                'brutto' => (int) $liste->sum('betrag_rappen'),
                'gebuehr' => (int) $liste->sum('gebuehr_rappen'),
                'netto' => (int) $liste->sum(fn (OnlineSpende $s) => $s->nettoRappen()),
                'bis' => $liste->max('datum')->format('Y-m-d'),
                'gebuehr_bekannt' => $liste->every(fn (OnlineSpende $s) => $s->gebuehr_rappen !== null),
            ]);
    }

    /**
     * Matches each open payout to the one bank credit in the review list with exactly its net amount
     * within 30 days after the last donation. Several candidates stay for a person to decide.
     */
    public function gleicheSammelgutschriftenAb(): int
    {
        $zugeordnet = 0;
        foreach ($this->offeneAuszahlungen() as $a) {
            if (! $a['gebuehr_bekannt']) {
                continue;
            }
            $kandidaten = Bankbuchung::pruefliste()->where('richtung', 'gutschrift')->where('betrag_rappen', $a['netto'])
                ->whereBetween('valuta', [$a['bis'], now()->parse($a['bis'])->addDays(30)->format('Y-m-d')])->limit(2)->get();
            if ($kandidaten->count() === 1) {
                $this->ordneSammelgutschriftZu($kandidaten->first(), $a['gruppe'], 'automatisch');
                $zugeordnet++;
            }
        }

        return $zugeordnet;
    }

    /**
     * The bank credit is the payout of these donations: it books nothing itself, the donations are already booked.
     * The difference to the donations' total is the provider's fee.
     */
    public function ordneSammelgutschriftZu(Bankbuchung $b, string $gruppe, string $status = 'bestaetigt'): void
    {
        DB::transaction(function () use ($b, $gruppe, $status) {
            $b = Bankbuchung::lockForUpdate()->findOrFail($b->id);
            $a = $this->offeneAuszahlungen()->get($gruppe);
            if ($b->status !== 'vorgeschlagen' || ! $b->istGutschrift() || ! $a) {
                throw new RuntimeException('Diese Gutschrift oder Auszahlung ist schon zugeordnet. Lade die Seite neu.');
            }
            $gebuehr = $a['brutto'] - $b->betrag_rappen;
            OnlineSpende::verbucht()->whereNull('bankbuchung_id')->get()
                ->filter(fn (OnlineSpende $s) => $s->gruppe() === $gruppe)
                ->each(fn (OnlineSpende $s) => $s->update(['bankbuchung_id' => $b->id]));
            $b->fill([
                'status' => $status,
                'hinweis' => 'Sammelgutschrift '.OnlineSpende::ANBIETER[$a['anbieter']].": {$a['anzahl']} Online-Spenden über CHF ".Betrag::formatiere($a['brutto'])
                    .', Gebühren CHF '.Betrag::formatiere($gebuehr).'.',
                'vorschlag' => null,
            ])->save();
            Protokoll::schreibe('Sammelgutschrift zugeordnet', $b, ['auszahlung' => ['alt' => null, 'neu' => $a['auszahlung'] ?? 'Import']]);
        });
    }

    private function normalisiere(string $text): string
    {
        return preg_replace('/[^a-z0-9äöüß]/u', '', mb_strtolower($text));
    }

    private function betrag(string $text): ?int
    {
        $text = trim($text);
        // "1,250.50" from English exports: the comma groups thousands.
        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = str_replace(',', '', $text);
        }

        return Betrag::lies($text);
    }

    private function datum(string $text): ?string
    {
        $text = trim($text);
        foreach (['/^(\d{4})-(\d{2})-(\d{2})/' => [1, 2, 3], '/^(\d{1,2})\.(\d{1,2})\.(\d{4})/' => [3, 2, 1], '/^(\d{1,2})\/(\d{1,2})\/(\d{4})/' => [3, 2, 1]] as $muster => [$j, $m, $t]) {
            if (preg_match($muster, $text, $teil) && checkdate((int) $teil[$m], (int) $teil[$t], (int) $teil[$j])) {
                return sprintf('%04d-%02d-%02d', $teil[$j], $teil[$m], $teil[$t]);
            }
        }

        return null;
    }

    private function text(string $text): ?string
    {
        return filled($text) ? mb_substr($text, 0, 255) : null;
    }

    private function land(string $text): ?string
    {
        $t = strtoupper(trim($text));

        return match (true) {
            preg_match('/^[A-Z]{2}$/', $t) === 1 => $t,
            in_array($t, ['SCHWEIZ', 'SWITZERLAND', 'SUISSE', 'SVIZZERA'], true) => 'CH',
            in_array($t, ['DEUTSCHLAND', 'GERMANY'], true) => 'DE',
            in_array($t, ['ÖSTERREICH', 'OESTERREICH', 'AUSTRIA'], true) => 'AT',
            in_array($t, ['LIECHTENSTEIN'], true) => 'LI',
            default => null,
        };
    }
}
