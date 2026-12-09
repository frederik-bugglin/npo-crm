<?php

namespace App\Services\Buchhaltung;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Guthaben;
use App\Models\Kasse;
use App\Models\Kassenabschluss;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\OnlineSpende;
use App\Models\Organisation;
use App\Models\Spende;
use App\Support\Betrag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Derives journal entries from the money records of the CRM and keeps them in step.
 *
 * Each record owns at most one live entry. When the record changes, the entry is reversed and booked
 * again; unchanged records are left alone, so running this again changes nothing. Closed years and
 * dates before the first year are not touched.
 *
 * Money flows: a bank credit books Bank against what it paid (donations, fees, prepayments,
 * a provider payout) and the unexplained rest on "Ungeklärte Zahlungen". Donations entered by hand
 * book that clearing account against donations, so a matching bank credit evens it out.
 *
 * With receivables («Offene Beiträge als Debitoren führen») a membership invoice books receivables against
 * membership fees on its date, and every payment of a fee clears the receivables instead.
 */
class Verbuchung
{
    /** @var array<string, Model> records waiting for the end of the current transaction */
    private static array $vorgemerkt = [];

    private ?Collection $konten = null;

    private ?Collection $kostenstellen = null;

    public function __construct(private Journal $journal, private Buchhaltung $buchhaltung) {}

    /** Queues a changed record; everything queued in one transaction is booked once after it commits. */
    public static function vormerke(Model $m): void
    {
        if (! Buchhaltung::istEingerichtet()) {
            return;
        }
        foreach (self::betroffene($m) as $q) {
            self::$vorgemerkt[$q::class.':'.$q->getKey()] = $q;
        }
        // The first callback after the commit books everything queued; later ones find the queue empty.
        DB::afterCommit(function () {
            $liste = self::$vorgemerkt;
            self::$vorgemerkt = [];
            $v = app(self::class);
            foreach ($liste as $q) {
                // Re-read: the queue may hold an older copy, or a record a rollback removed.
                $aktuell = $q->exists ? $q->fresh() : $q;
                if ($aktuell) {
                    $v->fuehreNach($aktuell);
                }
            }
        });
    }

    /** @return list<Model> the records whose entries depend on $m */
    private static function betroffene(Model $m): array
    {
        $liste = [];
        if ($m instanceof Spende) {
            $liste[] = $m->bankbuchung_id ? Bankbuchung::find($m->bankbuchung_id) : $m;
            if ($m->bankbuchung_id && $m->wasChanged('bankbuchung_id')) {
                $liste[] = $m; // no longer booked on its own
            }
            // A donation from a provider is booked with the provider's record.
            $liste[] = $m->online_spende_id ? OnlineSpende::find($m->online_spende_id) : null;
        } elseif ($m instanceof Beitragszahlung) {
            $liste[] = $m->bankbuchung_id ? Bankbuchung::find($m->bankbuchung_id) : $m;
        } elseif ($m instanceof Guthaben) {
            $liste[] = $m->bankbuchung_id ? Bankbuchung::find($m->bankbuchung_id) : null;
        } elseif ($m instanceof OnlineSpende) {
            $liste[] = $m;
            $liste[] = $m->bankbuchung_id ? Bankbuchung::find($m->bankbuchung_id) : null;
            if ($m->wasChanged('bankbuchung_id') && $m->getOriginal('bankbuchung_id')) {
                $liste[] = Bankbuchung::find($m->getOriginal('bankbuchung_id'));
            }
        } elseif ($m instanceof Bankbuchung) {
            $liste[] = $m;
        } elseif ($m instanceof Beitragsrechnung) {
            $liste[] = $m;
        } elseif ($m instanceof Eingangsrechnung) {
            $liste[] = $m;
            $liste[] = $m->bankbuchung_id ? Bankbuchung::find($m->bankbuchung_id) : null;
        }
        foreach (['bankbuchung_id'] as $feld) {
            if ($m->wasChanged($feld) && $m->getOriginal($feld) && ! $m instanceof OnlineSpende) {
                $liste[] = Bankbuchung::find($m->getOriginal($feld));
            }
        }

        return array_values(array_filter($liste));
    }

    /**
     * Books every record of the current organisation; used for existing data and as a nightly check.
     *
     * @return array{gebucht: int, unveraendert: int, uebersprungen: int}
     */
    public function alles(): array
    {
        $z = ['gebucht' => 0, 'unveraendert' => 0, 'uebersprungen' => 0];
        $quellen = [
            Bankbuchung::query(),
            Spende::whereNull('bankbuchung_id')->whereNull('online_spende_id'),
            Beitragszahlung::whereNull('bankbuchung_id'),
            OnlineSpende::query(),
            Beitragsrechnung::query(),
            Eingangsrechnung::query(),
        ];
        foreach ($quellen as $q) {
            $q->orderBy('id')->chunkById(200, function ($liste) use (&$z) {
                foreach ($liste as $m) {
                    $z[$this->fuehreNach($m)]++;
                }
            });
        }

        return $z;
    }

    /**
     * Why a change to this record could not reach the books (closed year or closed cash period), or null.
     * Call before saving or deleting, so the record and the books never drift apart silently.
     */
    public function sperrgrund(Model $quelle, bool $loeschen = false): ?string
    {
        [$datum, , $zeilen] = ($loeschen ? null : $this->soll($quelle)) ?? [null, '', []];
        $aktuell = $quelle->exists ? $this->aktuelleBuchung($quelle) : null;
        if ($aktuell && ! $loeschen && $datum && $aktuell->datum->toDateString() === $datum->toDateString() && $this->gleich($aktuell, $zeilen)) {
            return null;
        }
        foreach (array_filter([$aktuell?->datum, $zeilen !== [] ? $datum : null]) as $d) {
            $jahr = $this->buchhaltung->jahrFuer($d);
            if ($jahr?->istAbgeschlossen()) {
                return 'Das Geschäftsjahr '.$jahr->bezeichnung().' ist abgeschlossen.';
            }
        }

        return ($aktuell ? Kassenabschluss::sperre($aktuell->zeilen->pluck('konto_id')->all(), $aktuell->datum) : null)
            ?? ($zeilen !== [] ? Kassenabschluss::sperre(array_map(fn ($z) => $z['konto']->id, $zeilen), $datum) : null);
    }

    /** @throws ValidationException when the change could not be booked */
    public function pruefeOffen(Model $quelle, bool $loeschen = false, string $feld = 'datum'): void
    {
        if ($grund = $this->sperrgrund($quelle, $loeschen)) {
            throw ValidationException::withMessages([$feld => $grund.' Ändere das Datum oder hebe den Abschluss zuerst auf.']);
        }
    }

    private function aktuelleBuchung(Model $quelle): ?Buchung
    {
        return Buchung::where('quelle_type', $quelle->getMorphClass())->where('quelle_id', $quelle->getKey())
            ->whereNull('storno_von_id')->whereDoesntHave('storniertDurch')->with('zeilen')->latest('id')->first();
    }

    /** @return 'gebucht'|'unveraendert'|'uebersprungen' */
    public function fuehreNach(Model $quelle): string
    {
        // A deleted record keeps no entry.
        [$datum, $text, $zeilen] = ($quelle->exists ? $this->soll($quelle) : null) ?? [null, '', []];
        $aktuell = $this->aktuelleBuchung($quelle);

        if ($aktuell && $datum && $aktuell->datum->toDateString() === $datum->toDateString() && $this->gleich($aktuell, $zeilen)) {
            return 'unveraendert';
        }
        if (! $aktuell && $zeilen === []) {
            return 'unveraendert';
        }
        // Never rewrite a closed year or one before the books start.
        foreach (array_filter([$aktuell?->datum, $zeilen !== [] ? $datum : null]) as $d) {
            $jahr = $this->buchhaltung->jahrFuer($d);
            if (! $jahr || $jahr->istAbgeschlossen()) {
                return 'uebersprungen';
            }
        }
        // Nor a closed cash period.
        if ($aktuell && Kassenabschluss::sperre($aktuell->zeilen->pluck('konto_id')->all(), $aktuell->datum)) {
            return 'uebersprungen';
        }
        if ($zeilen !== [] && Kassenabschluss::sperre(array_map(fn ($z) => $z['konto']->id, $zeilen), $datum)) {
            return 'uebersprungen';
        }

        DB::transaction(function () use ($aktuell, $quelle, $datum, $text, $zeilen) {
            if ($aktuell) {
                $this->journal->storniere($aktuell, 'Ursprung geändert');
            }
            if ($zeilen !== []) {
                $this->journal->buche($datum, $text, $zeilen, $quelle);
            }
        });

        return 'gebucht';
    }

    /** @return array{0: CarbonImmutable, 1: string, 2: list<array>}|null the entry a record should have */
    private function soll(Model $m): ?array
    {
        return match (true) {
            $m instanceof Bankbuchung => $this->bank($m),
            $m instanceof Spende => $this->spende($m),
            $m instanceof Beitragszahlung => $this->beitrag($m),
            $m instanceof OnlineSpende => $this->online($m),
            $m instanceof Beitragsrechnung => $this->rechnung($m),
            $m instanceof Eingangsrechnung => $this->eingang($m),
            default => null,
        };
    }

    private function bank(Bankbuchung $b): ?array
    {
        if (($b->waehrung ?? Betrag::waehrung()) !== Betrag::waehrung() || $b->betrag_rappen <= 0) {
            return null;
        }
        $datum = CarbonImmutable::parse($b->valuta ?? $b->buchungsdatum);
        $bank = $this->konto('bank');
        if (! $b->istGutschrift()) {
            $rechnungen = Eingangsrechnung::where('bankbuchung_id', $b->id)->where('status', 'bezahlt')->get();
            $bezahlt = (int) $rechnungen->sum('betrag_rappen');
            if ($bezahlt > 0 && ! $b->ist_rueckbuchung && $rechnungen->contains(fn (Eingangsrechnung $r) => $r->istFremdwaehrung())) {
                // Paid in a foreign currency: the payable goes out at its book value, the bank's rate makes the difference.
                $differenz = $b->betrag_rappen - $bezahlt;
                $kurs = $differenz === 0 ? [] : [['konto' => $this->konto('kursdifferenzen'), $differenz > 0 ? 'soll' : 'haben' => abs($differenz)]];

                return [$datum, 'Zahlung Rechnung in Fremdwährung (Kontoauszug)', [
                    ['konto' => $this->konto('verbindlichkeiten'), 'soll' => $bezahlt],
                    ...$kurs,
                    ['konto' => $bank, 'haben' => $b->betrag_rappen],
                ]];
            }
            if ($bezahlt > 0 && ! $b->ist_rueckbuchung) {
                $zeilen = [['konto' => $this->konto('verbindlichkeiten'), 'soll' => min($bezahlt, $b->betrag_rappen)]];
                if ($b->betrag_rappen > $bezahlt) {
                    $zeilen[] = ['konto' => $this->konto('ungeklaert'), 'soll' => $b->betrag_rappen - $bezahlt];
                }

                return [$datum, 'Zahlung Rechnung (Kontoauszug)', [...$zeilen, ['konto' => $bank, 'haben' => $b->betrag_rappen]]];
            }

            return [$datum, $b->ist_rueckbuchung ? 'Rückbuchung (Kontoauszug)' : 'Belastung (Kontoauszug), Zuordnung offen', [
                ['konto' => $this->konto('ungeklaert'), 'soll' => $b->betrag_rappen],
                ['konto' => $bank, 'haben' => $b->betrag_rappen],
            ]];
        }

        $haben = [];
        foreach (Spende::where('bankbuchung_id', $b->id)->whereNull('storniert_am')->get() as $s) {
            $haben[] = ['konto' => $this->konto('spenden'), 'haben' => $s->betrag_rappen, 'kostenstelle' => $this->kostenstelleSpende($s, $datum)];
        }
        $beitraege = (int) Beitragszahlung::where('bankbuchung_id', $b->id)->whereNull('storniert_am')->sum('betrag_rappen');
        if ($beitraege > 0) {
            $konto = $this->beitragsKonto();
            // Against receivables the fee was booked with the invoice; a cost centre belongs on income only.
            $ks = $konto->istErfolgskonto() && $b->kostenstelle_id ? $this->kostenstellen()->firstWhere('id', $b->kostenstelle_id) : null;
            $haben[] = ['konto' => $konto, 'haben' => $beitraege, 'kostenstelle' => $ks?->gilt($datum) ? $ks : null];
        }
        $guthaben = (int) Guthaben::where('bankbuchung_id', $b->id)->whereNull('storniert_am')->sum('betrag_rappen');
        if ($guthaben > 0) {
            $haben[] = ['konto' => $this->konto('guthaben'), 'haben' => $guthaben];
        }
        $rest = $b->betrag_rappen - array_sum(array_column($haben, 'haben'));
        $sammel = OnlineSpende::where('bankbuchung_id', $b->id)->exists();
        $restKonto = $this->konto($sammel ? 'anbieter' : 'ungeklaert');
        $zeilen = [['konto' => $bank, 'soll' => $b->betrag_rappen], ...$haben];
        if ($rest > 0) {
            $zeilen[] = ['konto' => $restKonto, 'haben' => $rest];
        } elseif ($rest < 0) {
            $zeilen[] = ['konto' => $this->konto('ungeklaert'), 'soll' => -$rest];
        }
        $text = match (true) {
            $sammel => 'Auszahlung Zahlungsanbieter (Kontoauszug)',
            $rest === $b->betrag_rappen => 'Gutschrift (Kontoauszug), Zuordnung offen',
            default => 'Gutschrift (Kontoauszug)',
        };

        return [$datum, $text, $zeilen];
    }

    /** Donations not paid via a bank credit or a provider: cash to the cash box, the rest to the clearing account. */
    private function spende(Spende $s): ?array
    {
        if ($s->storniert_am || $s->bankbuchung_id || $s->online_spende_id || $s->betrag_rappen <= 0) {
            return null;
        }
        $datum = CarbonImmutable::parse($s->datum);
        $geld = $s->zahlungsart === 'bar' ? $this->kasse($s->kasse_id) : $this->konto('ungeklaert');

        return [$datum, $s->zahlungsart === 'bar' ? 'Barspende' : 'Spende', [
            ['konto' => $geld, 'soll' => $s->betrag_rappen],
            ['konto' => $this->konto('spenden'), 'haben' => $s->betrag_rappen, 'kostenstelle' => $this->kostenstelleSpende($s, $datum)],
        ]];
    }

    /** Membership fees paid in cash or settled from a prepayment; bank payments come with their credit. */
    private function beitrag(Beitragszahlung $z): ?array
    {
        if ($z->storniert_am || $z->bankbuchung_id || $z->betrag_rappen <= 0) {
            return null;
        }
        $aus = $z->guthaben_id ? $this->konto('guthaben') : $this->kasse($z->kasse_id);

        return [CarbonImmutable::parse($z->datum), $z->guthaben_id ? 'Mitgliederbeitrag aus Guthaben' : 'Mitgliederbeitrag bar', [
            ['konto' => $aus, 'soll' => $z->betrag_rappen],
            ['konto' => $this->beitragsKonto(), 'haben' => $z->betrag_rappen],
        ]];
    }

    /** With receivables: the invoice books the fee; a waived invoice keeps only what was paid. */
    private function rechnung(Beitragsrechnung $r): ?array
    {
        if (! $this->mitDebitoren()) {
            return null;
        }
        $betrag = $r->status === 'erlassen' ? max(0, $r->bezahltRappen()) : (int) $r->betrag_rappen;
        if ($betrag <= 0) {
            return null;
        }

        return [CarbonImmutable::parse($r->rechnungsdatum), "Beitragsrechnung {$r->jahr}", [
            ['konto' => $this->konto('debitoren'), 'soll' => $betrag],
            ['konto' => $this->konto('beitraege'), 'haben' => $betrag],
        ]];
    }

    /** An open invoice is an expense owed to the supplier; a cancelled one keeps no entry. */
    private function eingang(Eingangsrechnung $r): ?array
    {
        // Submitted expenses are booked once the cashier has checked them.
        if (in_array($r->status, ['storniert', 'eingereicht'], true) || ! $r->konto_id || $r->betrag_rappen <= 0) {
            return null;
        }

        // Expense items may carry their own category; what is left goes to the category of the whole invoice.
        $proKonto = [];
        $rest = $r->betrag_rappen;
        foreach ($r->positionen ?? [] as $p) {
            if (! empty($p['konto_id']) && (int) $p['konto_id'] !== $r->konto_id) {
                $proKonto[(int) $p['konto_id']] = ($proKonto[(int) $p['konto_id']] ?? 0) + (int) $p['betrag_rappen'];
                $rest -= (int) $p['betrag_rappen'];
            }
        }
        if ($rest < 0) {
            // The amount was lowered below the items: book it all on the main category.
            [$proKonto, $rest] = [[], $r->betrag_rappen];
        }
        $proKonto = ($rest > 0 ? [$r->konto_id => $rest] : []) + $proKonto;
        $ks = $r->kostenstelle_id ? Kostenstelle::find($r->kostenstelle_id) : null;
        $zeilen = [];
        foreach ($proKonto as $kontoId => $rappen) {
            $zeilen[] = ['konto' => Konto::findOrFail($kontoId), 'soll' => $rappen, 'kostenstelle' => $ks];
        }

        return [CarbonImmutable::parse($r->rechnungsdatum), mb_substr("Rechnung {$r->lieferant}: {$r->text}", 0, 200), [
            ...$zeilen,
            ['konto' => $this->konto('verbindlichkeiten'), 'haben' => $r->betrag_rappen],
        ]];
    }

    private ?bool $debitoren = null;

    private function mitDebitoren(): bool
    {
        return $this->debitoren ??= (bool) Organisation::aktuelle()?->debitoren_fuehren;
    }

    /** Where a paid membership fee goes: straight to income, or against the open receivable. */
    private function beitragsKonto(): Konto
    {
        return $this->konto($this->mitDebitoren() ? 'debitoren' : 'beitraege');
    }

    /** A donation through a provider: the provider owes the net amount, its fee is an expense. */
    private function online(OnlineSpende $o): ?array
    {
        if (! in_array($o->status, ['automatisch', 'bestaetigt', 'vorgeschlagen', 'ignoriert'], true) || ($o->waehrung ?? Betrag::waehrung()) !== Betrag::waehrung() || $o->betrag_rappen <= 0) {
            return null;
        }
        $datum = CarbonImmutable::parse($o->datum);
        $gebuehr = max(0, (int) $o->gebuehr_rappen);
        $istSpende = in_array($o->status, ['automatisch', 'bestaetigt'], true);
        $zeilen = [['konto' => $this->konto('anbieter'), 'soll' => $o->betrag_rappen - $gebuehr]];
        if ($gebuehr > 0) {
            $zeilen[] = ['konto' => $this->konto('gebuehren'), 'soll' => $gebuehr];
        }
        $zeilen[] = $istSpende
            ? ['konto' => $this->konto('spenden'), 'haben' => $o->betrag_rappen, 'kostenstelle' => $this->kostenstelleSpende(Spende::where('online_spende_id', $o->id)->first(), $datum, $o->zweck)]
            : ['konto' => $this->konto('ungeklaert'), 'haben' => $o->betrag_rappen];

        return [$datum, 'Online-Spende '.(OnlineSpende::ANBIETER[$o->anbieter] ?? $o->anbieter).($istSpende ? '' : ', Zuordnung offen'), $zeilen];
    }

    private function gleich(Buchung $b, array $zeilen): bool
    {
        $ist = $b->zeilen->map(fn ($z) => [$z->konto_id, $z->kostenstelle_id, $z->soll_rappen, $z->haben_rappen]);
        $soll = collect($zeilen)->map(fn ($z) => [$z['konto']->id, ($z['kostenstelle'] ?? null)?->id, $z['soll'] ?? 0, $z['haben'] ?? 0]);
        $sortiert = fn (Collection $c) => $c->map(fn ($z) => implode('|', $z))->sort()->values()->all();

        return $sortiert($ist) === $sortiert($soll);
    }

    private function konto(string $rolle): Konto
    {
        $this->konten ??= Konto::whereNotNull('rolle')->get()->keyBy('rolle');
        if ($rolle === 'kursdifferenzen' && ! isset($this->konten[$rolle])) {
            $this->konten[$rolle] = Konto::kursdifferenzen();
        }

        return $this->konten[$rolle] ?? throw new BuchungAbgelehnt("Im Kontenplan fehlt das Konto für «{$rolle}».");
    }

    /** The account of the chosen cash box, otherwise the main cash account. */
    private function kasse(?int $kasseId): Konto
    {
        return ($kasseId ? Kasse::kontoFuer($kasseId) : null) ?? $this->konto('kasse');
    }

    /** The cost centre assigned to the donation, otherwise the one its purpose names. */
    private function kostenstelleSpende(?Spende $s, \DateTimeInterface $datum, ?string $zweck = null): ?Kostenstelle
    {
        if ($s?->kostenstelle_id) {
            return Kostenstelle::find($s->kostenstelle_id);
        }

        return $this->kostenstelleFuer($zweck ?? $s?->zweck, $datum);
    }

    /** A purpose that names a cost centre (by name or number) books on it, if it is valid on that date. */
    private function kostenstelleFuer(?string $zweck, \DateTimeInterface $datum): ?Kostenstelle
    {
        return Kostenstelle::ausZweck($zweck, $datum, $this->kostenstellen());
    }

    private function kostenstellen(): Collection
    {
        return $this->kostenstellen ??= Kostenstelle::all();
    }

    /** For the nightly run: every organisation with books. */
    public static function fuerAlleOrganisationen(): void
    {
        $vorher = Organisation::aktuelle();
        foreach (Organisation::all() as $o) {
            Organisation::setzeAktuelle($o);
            if (Buchhaltung::istEingerichtet($o)) {
                app(self::class)->alles();
            }
        }
        Organisation::setzeAktuelle($vorher);
    }
}
