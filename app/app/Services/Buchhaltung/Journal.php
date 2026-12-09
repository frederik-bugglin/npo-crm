<?php

namespace App\Services\Buchhaltung;

use App\Models\Buchung;
use App\Models\Buchungszeile;
use App\Models\Eroeffnungssaldo;
use App\Models\Geschaeftsjahr;
use App\Models\Kassenabschluss;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Support\Betrag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Writes journal entries: balanced, numbered per year, only into open years, and reversed instead of changed. */
class Journal
{
    public function __construct(private Buchhaltung $buchhaltung) {}

    /**
     * @param  list<array{konto: Konto, soll?: int, haben?: int, kostenstelle?: ?Kostenstelle}>  $zeilen
     *
     * @throws BuchungAbgelehnt
     */
    public function buche(\DateTimeInterface $datum, string $text, array $zeilen, ?Model $quelle = null, ?Buchung $stornoVon = null): Buchung
    {
        $datum = CarbonImmutable::instance($datum)->startOfDay();
        $soll = array_sum(array_map(fn ($z) => $z['soll'] ?? 0, $zeilen));
        $haben = array_sum(array_map(fn ($z) => $z['haben'] ?? 0, $zeilen));
        if ($soll <= 0 || $soll !== $haben) {
            throw new BuchungAbgelehnt('Soll und Haben müssen gleich gross und grösser als null sein.');
        }
        foreach ($zeilen as $z) {
            if (($z['soll'] ?? 0) < 0 || ($z['haben'] ?? 0) < 0) {
                throw new BuchungAbgelehnt('Beträge dürfen nicht negativ sein.');
            }
            // Reversals mirror the original and automatic entries follow their source, so neither is held to the form's rules.
            $this->pruefeKostenstelle($z['konto'], $z['kostenstelle'] ?? null, $datum, $stornoVon !== null || $quelle !== null);
        }

        return DB::transaction(function () use ($datum, $text, $zeilen, $quelle, $stornoVon) {
            $jahr = $this->buchhaltung->jahrFuer($datum);
            if (! $jahr) {
                throw new BuchungAbgelehnt('Das Datum liegt vor dem ersten Geschäftsjahr der Buchhaltung.');
            }
            // Lock the year so two entries at the same time cannot take the same number or slip past a closing.
            $jahr = Geschaeftsjahr::whereKey($jahr->id)->lockForUpdate()->first();
            if ($jahr->istAbgeschlossen()) {
                throw new BuchungAbgelehnt("Das Geschäftsjahr {$jahr->bezeichnung()} ist abgeschlossen.");
            }
            if ($grund = Kassenabschluss::sperre(array_map(fn ($z) => $z['konto']->id, $zeilen), $datum)) {
                throw new BuchungAbgelehnt($grund);
            }
            $buchung = Buchung::create([
                'geschaeftsjahr_id' => $jahr->id,
                'nummer' => (int) Buchung::where('geschaeftsjahr_id', $jahr->id)->max('nummer') + 1,
                'datum' => $datum,
                'text' => mb_substr($text, 0, 200),
                'quelle_type' => $quelle?->getMorphClass(),
                'quelle_id' => $quelle?->getKey(),
                'storno_von_id' => $stornoVon?->id,
                'erfasst_von' => auth()->id(),
            ]);
            foreach ($zeilen as $z) {
                $buchung->zeilen()->create([
                    'konto_id' => $z['konto']->id,
                    'kostenstelle_id' => ($z['kostenstelle'] ?? null)?->id,
                    'soll_rappen' => $z['soll'] ?? 0,
                    'haben_rappen' => $z['haben'] ?? 0,
                ]);
            }

            return $buchung->load('zeilen');
        });
    }

    /** Reverses an entry with a mirrored one on the same date; an entry can be reversed once. */
    public function storniere(Buchung $buchung, ?string $grund = null): Buchung
    {
        return DB::transaction(function () use ($buchung, $grund) {
            // Lock the entry, so two requests at the same time cannot both reverse it.
            $buchung = Buchung::whereKey($buchung->id)->lockForUpdate()->firstOrFail();
            if ($buchung->storno_von_id || $buchung->storniertDurch()->exists()) {
                throw new BuchungAbgelehnt('Diese Buchung ist schon storniert oder selbst ein Storno.');
            }
            $zeilen = $buchung->zeilen()->with(['konto', 'kostenstelle'])->get()
                ->map(fn (Buchungszeile $z) => ['konto' => $z->konto, 'kostenstelle' => $z->kostenstelle, 'soll' => $z->haben_rappen, 'haben' => $z->soll_rappen])->all();
            $text = "Storno {$buchung->nummer}: {$buchung->text}".($grund ? " ({$grund})" : '');

            return $this->buche($buchung->datum, $text, $zeilen, $buchung->quelle_type ? $buchung->quelle : null, $buchung);
        });
    }

    private function pruefeKostenstelle(Konto $konto, ?Kostenstelle $k, \DateTimeInterface $datum, bool $storno): void
    {
        if ($k && ! $konto->istErfolgskonto()) {
            throw new BuchungAbgelehnt('Kostenstellen gibt es nur bei Einnahmen und Ausgaben.', 'kostenstelle');
        }
        if ($storno) {
            return;
        }
        if (! $k && $konto->kostenstelle_pflicht) {
            throw new BuchungAbgelehnt("Das Konto {$konto->nummer} {$konto->name} verlangt eine Kostenstelle.", 'kostenstelle');
        }
        if ($k && ! $k->gilt($datum)) {
            throw new BuchungAbgelehnt("Das Datum liegt ausserhalb der Laufzeit von {$k->bezeichnung()}.", 'kostenstelle');
        }
    }

    /** Balance of an account at the end of a year, or up to a date: positive = debit. */
    public function saldo(Konto $konto, Geschaeftsjahr $jahr, ?\DateTimeInterface $bis = null): int
    {
        $eroeffnung = $this->anfangssaldo($konto, $jahr);
        $bewegung = Buchungszeile::where('konto_id', $konto->id)
            ->whereHas('buchung', fn ($q) => $q->where('geschaeftsjahr_id', $jahr->id)->when($bis, fn ($q) => $q->where('datum', '<=', $bis)))
            ->selectRaw('COALESCE(SUM(soll_rappen), 0) - COALESCE(SUM(haben_rappen), 0) AS s')->value('s');

        return $eroeffnung + (int) $bewegung;
    }

    /**
     * A cash box cannot hand out more than it holds, on that day or on any later day already booked.
     *
     * @throws BuchungAbgelehnt
     */
    public function pruefeAuszahlung(Konto $kasse, CarbonImmutable $datum, int $rappen, string $feld = 'betrag'): void
    {
        $jahr = $this->buchhaltung->jahrFuer($datum);
        $bestand = $jahr ? $this->saldo($kasse, $jahr, $datum) : 0;
        if ($rappen > $bestand) {
            throw new BuchungAbgelehnt('In der Kasse sind am '.$datum->format('d.m.Y').' nur '.Betrag::mitWaehrung(max(0, $bestand)).'.', $feld);
        }
        $zeilen = Buchungszeile::where('konto_id', $kasse->id)
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->where('buchungen.datum', '>', $datum->toDateString())
            ->orderBy('buchungen.datum')
            ->get(['buchungszeilen.soll_rappen', 'buchungszeilen.haben_rappen', 'buchungen.datum']);
        foreach ($zeilen as $z) {
            $bestand += $z->soll_rappen - $z->haben_rappen;
            if ($rappen > $bestand) {
                throw new BuchungAbgelehnt('Damit wäre die Kasse am '.CarbonImmutable::parse($z->datum)->format('d.m.Y').' im Minus: Dort sind nur '.Betrag::mitWaehrung(max(0, $bestand)).'.', $feld);
            }
        }
    }

    /**
     * Opening balance of an account in a year. Closing a year writes it; while the previous year is still open
     * (usual until the general assembly) an asset or liability carries the previous year's closing balance.
     */
    public function anfangssaldo(Konto $konto, Geschaeftsjahr $jahr): int
    {
        if ($konto->istErfolgskonto()) {
            return 0;
        }
        $vorjahr = Geschaeftsjahr::where('ende', '<', $jahr->beginn)->orderByDesc('ende')->first();
        if ($vorjahr && ! $vorjahr->istAbgeschlossen()) {
            return $this->saldo($konto, $vorjahr);
        }

        return (int) Eroeffnungssaldo::where('geschaeftsjahr_id', $jahr->id)->where('konto_id', $konto->id)->value('saldo_rappen');
    }

    /** @return array<int, int> konto_id => balance at the end of the year */
    public function salden(Geschaeftsjahr $jahr): array
    {
        $salden = Eroeffnungssaldo::where('geschaeftsjahr_id', $jahr->id)->pluck('saldo_rappen', 'konto_id')->map(fn ($s) => (int) $s)->all();
        $bewegungen = Buchungszeile::query()
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)
            ->groupBy('buchungszeilen.konto_id')
            ->selectRaw('buchungszeilen.konto_id AS konto_id, SUM(soll_rappen) - SUM(haben_rappen) AS s')
            ->pluck('s', 'konto_id');
        foreach ($bewegungen as $id => $s) {
            $salden[$id] = ($salden[$id] ?? 0) + (int) $s;
        }

        return $salden;
    }
}
