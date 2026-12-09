<?php

namespace App\Services\Buchhaltung;

use App\Models\Geschaeftsjahr;
use App\Models\Kasse;
use App\Models\Konto;
use App\Models\Organisation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Setting up the books, financial years and opening balances. */
class Buchhaltung
{
    public static function istEingerichtet(?Organisation $o = null): bool
    {
        $o ??= Organisation::aktuelle();
        if (! $o) {
            return false;
        }

        return Geschaeftsjahr::withoutGlobalScopes()->where('organisation_id', $o->id)->exists();
    }

    /** Creates the default accounts and the first financial year, which starts in the given year. */
    public function einrichten(Organisation $o, int $erstesJahr, int $beginnMonat): Geschaeftsjahr
    {
        if (self::istEingerichtet($o)) {
            throw new InvalidArgumentException('Die Buchhaltung ist schon eingerichtet.');
        }

        return DB::transaction(function () use ($o, $erstesJahr, $beginnMonat) {
            $o->update(['geschaeftsjahr_beginn_monat' => $beginnMonat]);
            foreach (Kontenplan::standard() as [$nummer, $name, $art, $rolle]) {
                $konto = Konto::create(['organisation_id' => $o->id, 'nummer' => $nummer, 'name' => $name, 'art' => $art, 'rolle' => $rolle, 'funktionen' => Konto::standardFunktionen($nummer, $art)]);
                if ($rolle === 'kasse') {
                    Kasse::create(['organisation_id' => $o->id, 'konto_id' => $konto->id, 'name' => 'Handkasse']);
                }
            }
            $beginn = CarbonImmutable::create($erstesJahr, $beginnMonat, 1);

            return Geschaeftsjahr::create(['organisation_id' => $o->id, 'beginn' => $beginn, 'ende' => $beginn->addYear()->subDay()]);
        });
    }

    public function erstesJahr(): ?Geschaeftsjahr
    {
        return Geschaeftsjahr::orderBy('beginn')->first();
    }

    /** The year a date belongs to; later years are created on demand, earlier ones do not exist. */
    public function jahrFuer(\DateTimeInterface $datum): ?Geschaeftsjahr
    {
        $datum = CarbonImmutable::instance($datum)->startOfDay();
        $erstes = $this->erstesJahr();
        if (! $erstes || $datum->lt($erstes->beginn)) {
            return null;
        }
        $jahr = Geschaeftsjahr::where('beginn', '<=', $datum)->where('ende', '>=', $datum)->first();
        if ($jahr) {
            return $jahr;
        }
        // A typo like 2062 must not create decades of financial years: at most one year ahead.
        if ($datum->gt(CarbonImmutable::today()->addYear())) {
            return null;
        }
        $letztes = Geschaeftsjahr::orderByDesc('beginn')->first();
        $beginn = CarbonImmutable::instance($letztes->beginn);
        do {
            $beginn = $beginn->addYear();
            $jahr = Geschaeftsjahr::create(['beginn' => $beginn, 'ende' => $beginn->addYear()->subDay()]);
        } while ($jahr->ende->lt($datum));

        return $jahr;
    }

    /**
     * Saves the opening balances of the first year. Assets are entered as positive amounts, liabilities as
     * positive amounts too; the organisation's capital takes the difference, so the opening balance always balances.
     *
     * @param  array<int, int>  $betraege  konto_id => amount in Rappen (as the user sees it, without sign)
     */
    public function eroeffnungSpeichern(Geschaeftsjahr $jahr, array $betraege): int
    {
        if ($jahr->istAbgeschlossen()) {
            throw new InvalidArgumentException('Das Geschäftsjahr ist abgeschlossen.');
        }
        $kapital = Konto::mitRolle('kapital');
        $konten = Konto::whereIn('art', ['aktiv', 'passiv'])->whereKey(array_keys($betraege))->get()->keyBy('id');

        return DB::transaction(function () use ($jahr, $betraege, $kapital, $konten) {
            $jahr->eroeffnungssalden()->delete();
            $summe = 0;
            foreach ($betraege as $id => $rappen) {
                $k = $konten->get($id);
                if (! $k || $rappen === 0 || $k->id === $kapital?->id) {
                    continue;
                }
                $saldo = $k->art === 'aktiv' ? $rappen : -$rappen;
                $summe += $saldo;
                $jahr->eroeffnungssalden()->create(['konto_id' => $k->id, 'saldo_rappen' => $saldo]);
            }
            if ($summe !== 0) {
                $jahr->eroeffnungssalden()->create(['konto_id' => $kapital->id, 'saldo_rappen' => -$summe]);
            }

            return $summe;
        });
    }
}
