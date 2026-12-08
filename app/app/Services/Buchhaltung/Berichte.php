<?php

namespace App\Services\Buchhaltung;

use App\Models\Buchungszeile;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Kostenstelle;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Balance sheet, income statement, restricted funds and the year-end closing.
 *
 * Amounts are shown the way a reader expects them: assets, liabilities, income and expenses all positive.
 * Internally a balance is positive on the debit side.
 */
class Berichte
{
    public function __construct(private Journal $journal, private Buchhaltung $buchhaltung) {}

    public function vorjahr(Geschaeftsjahr $jahr): ?Geschaeftsjahr
    {
        return Geschaeftsjahr::where('ende', '<', $jahr->beginn)->orderByDesc('ende')->first();
    }

    /**
     * @return array{gruppen: list<array{art: string, titel: string, konten: list<array>, summe: int, vorjahr: ?int}>, ergebnis: int, ergebnis_vorjahr: ?int}
     */
    public function bericht(Geschaeftsjahr $jahr): array
    {
        $vorjahr = $this->vorjahr($jahr);
        $salden = $this->journal->salden($jahr);
        $alt = $vorjahr ? $this->journal->salden($vorjahr) : null;
        $konten = Konto::orderBy('nummer')->get();

        $gruppen = [];
        foreach (Konto::ARTEN as $art => $titel) {
            $vorzeichen = in_array($art, ['aktiv', 'aufwand'], true) ? 1 : -1;
            $zeilen = $konten->where('art', $art)->map(fn (Konto $k) => [
                'id' => $k->id,
                'nummer' => $k->nummer,
                'name' => $k->name,
                'betrag' => $vorzeichen * ($salden[$k->id] ?? 0),
                'vorjahr' => $alt === null ? null : $vorzeichen * ($alt[$k->id] ?? 0),
            ])->filter(fn ($z) => $z['betrag'] !== 0 || ($z['vorjahr'] ?? 0) !== 0)->values()->all();
            $gruppen[$art] = [
                'art' => $art,
                'titel' => $titel,
                'konten' => $zeilen,
                'summe' => array_sum(array_column($zeilen, 'betrag')),
                'vorjahr' => $alt === null ? null : array_sum(array_map(fn ($z) => $z['vorjahr'] ?? 0, $zeilen)),
            ];
        }
        $ergebnis = $gruppen['ertrag']['summe'] - $gruppen['aufwand']['summe'];
        $ergebnisVorjahr = $alt === null ? null : $gruppen['ertrag']['vorjahr'] - $gruppen['aufwand']['vorjahr'];

        // The year's result belongs to the capital side; without it assets and liabilities would not match.
        if ($ergebnis !== 0 || ($ergebnisVorjahr ?? 0) !== 0) {
            $gruppen['passiv']['konten'][] = ['id' => null, 'nummer' => '', 'name' => 'Jahresergebnis', 'betrag' => $ergebnis, 'vorjahr' => $ergebnisVorjahr];
            $gruppen['passiv']['summe'] += $ergebnis;
            if ($ergebnisVorjahr !== null) {
                $gruppen['passiv']['vorjahr'] += $ergebnisVorjahr;
            }
        }

        return ['gruppen' => array_values($gruppen), 'ergebnis' => $ergebnis, 'ergebnis_vorjahr' => $ergebnisVorjahr];
    }

    /**
     * Restricted funds: what came in and went out per fund in the year, and the balance carried since it began.
     *
     * @return list<array{id: int, name: string, anfang: int, zugang: int, verwendung: int, ende: int}>
     */
    public function fonds(Geschaeftsjahr $jahr): array
    {
        $fonds = Kostenstelle::where('art', 'fonds')->orderBy('name')->get();
        if ($fonds->isEmpty()) {
            return [];
        }
        // Net amount per fund and kind of account, for this year and for everything before it.
        $netto = fn (bool $dieses) => Buchungszeile::query()
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->join('konten', 'konten.id', '=', 'buchungszeilen.konto_id')
            ->join('geschaeftsjahre', 'geschaeftsjahre.id', '=', 'buchungen.geschaeftsjahr_id')
            ->whereIn('buchungszeilen.kostenstelle_id', $fonds->pluck('id'))
            ->when($dieses, fn ($q) => $q->where('geschaeftsjahre.id', $jahr->id), fn ($q) => $q->where('geschaeftsjahre.ende', '<', $jahr->beginn))
            ->groupBy('buchungszeilen.kostenstelle_id', 'konten.art')
            ->selectRaw('buchungszeilen.kostenstelle_id AS k, konten.art AS art, SUM(haben_rappen) - SUM(soll_rappen) AS netto')
            ->get();
        $jetzt = $netto(true);
        $frueher = $netto(false);

        return $fonds->map(function (Kostenstelle $f) use ($jetzt, $frueher) {
            $summe = fn ($zeilen, string $art) => (int) $zeilen->where('k', $f->id)->where('art', $art)->sum('netto');
            $anfang = $summe($frueher, 'ertrag') + $summe($frueher, 'aufwand');
            $zugang = $summe($jetzt, 'ertrag');
            $verwendung = -$summe($jetzt, 'aufwand');

            return ['id' => $f->id, 'name' => $f->bezeichnung(), 'anfang' => $anfang, 'zugang' => $zugang, 'verwendung' => $verwendung, 'ende' => $anfang + $zugang - $verwendung];
        })->values()->all();
    }

    /** Why a year cannot be closed yet, or null. */
    public function hindernis(Geschaeftsjahr $jahr): ?string
    {
        if ($jahr->istAbgeschlossen()) {
            return 'Das Geschäftsjahr ist bereits abgeschlossen.';
        }
        if (Geschaeftsjahr::where('beginn', '<', $jahr->beginn)->whereNull('abgeschlossen_am')->exists()) {
            return 'Schliesse zuerst die früheren Geschäftsjahre ab.';
        }
        if ($jahr->ende->isFuture()) {
            return 'Das Geschäftsjahr läuft noch bis '.$jahr->ende->format('d.m.Y').'.';
        }

        return null;
    }

    /**
     * Closes a year: the next year opens with the closing balances of assets and liabilities, and the
     * year's result moves to the organisation's capital.
     */
    public function abschliessen(Geschaeftsjahr $jahr): Geschaeftsjahr
    {
        if ($grund = $this->hindernis($jahr)) {
            throw new InvalidArgumentException($grund);
        }

        return DB::transaction(function () use ($jahr) {
            $salden = $this->journal->salden($jahr);
            $konten = Konto::whereKey(array_keys($salden))->get()->keyBy('id');
            $kapital = Konto::mitRolle('kapital');
            $folgejahr = $this->buchhaltung->jahrFuer($jahr->ende->copy()->addDay());

            $eroeffnung = [];
            $ergebnis = 0;
            foreach ($salden as $id => $saldo) {
                $art = $konten[$id]->art ?? null;
                if (in_array($art, ['ertrag', 'aufwand'], true)) {
                    $ergebnis += $saldo;
                } elseif ($saldo !== 0 && $art) {
                    $eroeffnung[$id] = $saldo;
                }
            }
            if ($ergebnis !== 0) {
                $eroeffnung[$kapital->id] = ($eroeffnung[$kapital->id] ?? 0) + $ergebnis;
            }

            $folgejahr->eroeffnungssalden()->delete();
            foreach ($eroeffnung as $id => $saldo) {
                if ($saldo !== 0) {
                    $folgejahr->eroeffnungssalden()->create(['konto_id' => $id, 'saldo_rappen' => $saldo]);
                }
            }
            $jahr->update(['abgeschlossen_am' => now()]);

            return $folgejahr;
        });
    }

    /** Opens a closed year again, as long as the following year is still open. */
    public function aufheben(Geschaeftsjahr $jahr): void
    {
        if (! $jahr->istAbgeschlossen()) {
            throw new InvalidArgumentException('Das Geschäftsjahr ist nicht abgeschlossen.');
        }
        if (Geschaeftsjahr::where('beginn', '>', $jahr->beginn)->whereNotNull('abgeschlossen_am')->exists()) {
            throw new InvalidArgumentException('Ein späteres Geschäftsjahr ist schon abgeschlossen. Hebe zuerst dessen Abschluss auf.');
        }
        $jahr->update(['abgeschlossen_am' => null]);
    }
}
