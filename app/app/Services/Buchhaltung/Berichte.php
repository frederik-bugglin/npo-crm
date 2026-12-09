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

    /**
     * Annual accounts after Swiss GAAP FER 21, with the previous year beside each line.
     *
     * Assumption to be confirmed by an accountant: fund capital comes from the cost centres of the kind «fund»,
     * liquid funds are the asset accounts 1000–1099 except unassigned payments, investments are assets from 1400,
     * financing are long-term liabilities 2400–2499.
     *
     * @return array{bilanz: array, betrieb: list<array>, geldfluss: list<array>, kapital: array, ohne_funktion: int}
     */
    public function fer21(Geschaeftsjahr $jahr): array
    {
        $jetzt = $this->fer21Jahr($jahr);
        $vorjahr = $this->vorjahr($jahr);
        $alt = $vorjahr ? $this->fer21Jahr($vorjahr) : null;
        $mit = function (array $zeilen, ?array $alte) {
            $altNachKey = $alte ? array_column($alte, 'betrag', 'key') : null;

            return array_values(array_filter(array_map(fn ($z) => [...$z, 'vorjahr' => $altNachKey === null ? null : ($altNachKey[$z['key']] ?? 0)], $zeilen),
                // Account and fund lines with nothing in either year add no information; the fixed FER lines always show.
                fn ($z) => ! preg_match('/^[kf]\d/', $z['key']) || $z['betrag'] !== 0 || ($z['vorjahr'] ?? 0) !== 0));
        };

        return [
            'bilanz' => ['aktiven' => $mit($jetzt['aktiven'], $alt['aktiven'] ?? null), 'passiven' => $mit($jetzt['passiven'], $alt['passiven'] ?? null)],
            'betrieb' => $mit($jetzt['betrieb'], $alt['betrieb'] ?? null),
            'geldfluss' => $mit($jetzt['geldfluss'], $alt['geldfluss'] ?? null),
            'kapital' => $jetzt['kapital'],
            'ohne_funktion' => $jetzt['ohne_funktion'],
        ];
    }

    private function fer21Jahr(Geschaeftsjahr $jahr): array
    {
        $salden = $this->journal->salden($jahr);
        $konten = Konto::orderBy('nummer')->get();
        $fonds = $this->fonds($jahr);
        $fondsAnfang = array_sum(array_column($fonds, 'anfang'));
        $fondsEnde = array_sum(array_column($fonds, 'ende'));
        $zeile = fn (string $key, string $titel, int $betrag, int $ebene = 0) => ['key' => $key, 'titel' => $titel, 'betrag' => $betrag, 'ebene' => $ebene];
        $kontoZeilen = fn ($liste, int $vorzeichen) => $liste->map(fn (Konto $k) => $zeile("k{$k->id}", "{$k->nummer} {$k->name}", $vorzeichen * ($salden[$k->id] ?? 0)))->values()->all();

        // Balance sheet.
        $umlauf = $kontoZeilen($konten->where('art', 'aktiv')->filter(fn ($k) => (int) $k->nummer < 1400), 1);
        $anlage = $kontoZeilen($konten->where('art', 'aktiv')->filter(fn ($k) => (int) $k->nummer >= 1400), 1);
        // Fund accounts (26xx) hold fund capital booked directly, e.g. an opening balance: fund capital, not liabilities.
        $istFondskonto = fn (Konto $k) => (int) $k->nummer >= 2600 && (int) $k->nummer < 2700;
        $fremd = $kontoZeilen($konten->where('art', 'passiv')->where('rolle', '!=', 'kapital')->reject($istFondskonto), -1);
        $fondsKonten = $konten->where('art', 'passiv')->where('rolle', '!=', 'kapital')->filter($istFondskonto)->map(function (Konto $k) use ($salden, $jahr) {
            $anfang = -$this->journal->anfangssaldo($k, $jahr);
            $ende = -($salden[$k->id] ?? 0);

            return ['id' => -$k->id, 'name' => "{$k->nummer} {$k->name}", 'anfang' => $anfang, 'zugang' => max(0, $ende - $anfang), 'verwendung' => max(0, $anfang - $ende), 'ende' => $ende];
        })->filter(fn ($f) => $f['anfang'] !== 0 || $f['ende'] !== 0)->values()->all();
        $fondsKontenEnde = array_sum(array_column($fondsKonten, 'ende'));
        $summe = fn (array $z) => array_sum(array_column($z, 'betrag'));
        $aktiven = [...$umlauf, $zeile('umlauf', 'Umlaufvermögen', $summe($umlauf), 1), ...$anlage, $zeile('anlage', 'Anlagevermögen', $summe($anlage), 1)];
        $aktiven[] = $zeile('aktiven', 'Total Aktiven', $summe($umlauf) + $summe($anlage), 2);

        $kapitalKonto = $konten->firstWhere('rolle', 'kapital');
        $kapital = $kapitalKonto ? -($salden[$kapitalKonto->id] ?? 0) : 0;
        $bericht = $this->bericht($jahr);
        $ergebnis = $bericht['ergebnis'];
        $fondsVeraenderung = $fondsEnde - $fondsAnfang;
        $orgAnfang = $kapital - $fondsAnfang;
        $orgErgebnis = $ergebnis - $fondsVeraenderung;
        $fondsZeilen = [
            ...array_map(fn ($f) => $zeile("f{$f['id']}", $f['name'], $f['ende']), $fonds),
            ...array_map(fn ($f) => $zeile('k'.(-$f['id']), $f['name'], $f['ende']), $fondsKonten),
        ];
        $passiven = [
            ...$fremd, $zeile('fremd', 'Fremdkapital', $summe($fremd), 1),
            ...$fondsZeilen, $zeile('fonds', 'Fondskapital (zweckgebunden)', $fondsEnde + $fondsKontenEnde, 1),
            $zeile('org-anfang', 'Erarbeitetes freies Kapital', $orgAnfang), $zeile('org-ergebnis', 'Jahresergebnis', $orgErgebnis),
            $zeile('org', 'Organisationskapital', $orgAnfang + $orgErgebnis, 1),
            $zeile('passiven', 'Total Passiven', $summe($fremd) + $fondsEnde + $fondsKontenEnde + $orgAnfang + $orgErgebnis, 2),
        ];

        // Operating statement: income by kind, expenses by function.
        $netto = Buchungszeile::query()
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->join('konten', 'konten.id', '=', 'buchungszeilen.konto_id')
            ->leftJoin('kostenstellen', 'kostenstellen.id', '=', 'buchungszeilen.kostenstelle_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)->whereIn('konten.art', ['ertrag', 'aufwand'])
            ->groupBy('buchungszeilen.konto_id', 'konten.art', 'konten.rolle', 'konten.funktionen', 'kostenstellen.art', 'kostenstellen.funktion')
            ->selectRaw('konten.art AS art, konten.rolle AS rolle, konten.funktionen AS funktionen, kostenstellen.art AS ks_art, kostenstellen.funktion AS ks_funktion, SUM(soll_rappen) - SUM(haben_rappen) AS s')
            ->get();
        $ertrag = ['zweck' => 0, 'frei' => 0, 'mitglieder' => 0, 'uebrig' => 0];
        $aufwand = array_fill_keys(array_keys(Konto::FUNKTIONEN), 0);
        $ohneFunktion = 0;
        foreach ($netto as $n) {
            $s = (int) $n->s;
            if ($n->art === 'ertrag') {
                $art = match (true) {
                    $n->ks_art === 'fonds' => 'zweck',
                    $n->rolle === 'spenden' => 'frei',
                    $n->rolle === 'beitraege' => 'mitglieder',
                    default => 'uebrig',
                };
                $ertrag[$art] -= $s;

                continue;
            }
            $anteile = $n->ks_funktion ? [$n->ks_funktion => 100] : (json_decode((string) $n->funktionen, true) ?: null);
            if (! $anteile) {
                $ohneFunktion += $s;
                $anteile = ['administration' => 100];
            }
            // Split in centimes; the last share takes the rounding rest so nothing is lost.
            $rest = $s;
            $schluessel = array_keys($anteile);
            foreach ($schluessel as $i => $f) {
                $teil = $i === count($schluessel) - 1 ? $rest : intdiv($s * $anteile[$f], 100);
                $aufwand[$f] += $teil;
                $rest -= $teil;
            }
        }
        $ertragSumme = array_sum($ertrag);
        $aufwandSumme = array_sum($aufwand);
        $betrieb = [
            $zeile('e-zweck', 'Zuwendungen, zweckgebunden', $ertrag['zweck']),
            $zeile('e-frei', 'Zuwendungen, frei', $ertrag['frei']),
            $zeile('e-mitglieder', 'Mitgliederbeiträge', $ertrag['mitglieder']),
            $zeile('e-uebrig', 'Übriger Ertrag', $ertrag['uebrig']),
            $zeile('ertrag', 'Betriebsertrag', $ertragSumme, 1),
            ...array_map(fn ($f) => $zeile("a-$f", 'Aufwand '.Konto::FUNKTIONEN[$f], $aufwand[$f]), array_keys($aufwand)),
            $zeile('aufwand', 'Betriebsaufwand', $aufwandSumme, 1),
            $zeile('betriebsergebnis', 'Betriebsergebnis', $ertragSumme - $aufwandSumme, 1),
            $zeile('fondsveraenderung', $fondsVeraenderung >= 0 ? 'Zuweisung an Fondskapital' : 'Entnahme aus Fondskapital', -$fondsVeraenderung),
            $zeile('ergebnis', 'Jahresergebnis (vor Zuweisung an das Organisationskapital)', $ertragSumme - $aufwandSumme - $fondsVeraenderung, 2),
        ];

        // Cash flow, direct: what moved the liquid accounts, sorted by the account on the other side.
        $fluessig = $konten->filter(fn (Konto $k) => $k->art === 'aktiv' && (int) $k->nummer >= 1000 && (int) $k->nummer <= 1099 && $k->rolle !== 'ungeklaert')->pluck('id');
        $anfangMittel = (int) $jahr->eroeffnungssalden()->whereIn('konto_id', $fluessig)->sum('saldo_rappen');
        $endeMittel = array_sum(array_map(fn ($id) => $salden[$id] ?? 0, $fluessig->all()));
        $gegen = Buchungszeile::query()
            ->join('buchungen', 'buchungen.id', '=', 'buchungszeilen.buchung_id')
            ->join('konten', 'konten.id', '=', 'buchungszeilen.konto_id')
            ->where('buchungen.geschaeftsjahr_id', $jahr->id)
            ->whereNotIn('buchungszeilen.konto_id', $fluessig)
            ->whereExists(fn ($q) => $q->from('buchungszeilen AS f')->whereColumn('f.buchung_id', 'buchungen.id')->whereIn('f.konto_id', $fluessig))
            ->groupBy('konten.art', 'konten.nummer')
            ->selectRaw('konten.art AS art, konten.nummer AS nummer, SUM(haben_rappen) - SUM(soll_rappen) AS s')
            ->get();
        $fluss = ['betrieb' => 0, 'investition' => 0, 'finanzierung' => 0];
        foreach ($gegen as $g) {
            $nr = (int) $g->nummer;
            $fluss[match (true) {
                $g->art === 'aktiv' && $nr >= 1400 => 'investition',
                $g->art === 'passiv' && $nr >= 2400 && $nr <= 2499 => 'finanzierung',
                default => 'betrieb',
            }] += (int) $g->s;
        }
        $geldfluss = [
            $zeile('g-betrieb', 'Geldfluss aus Betriebstätigkeit', $fluss['betrieb']),
            $zeile('g-investition', 'Geldfluss aus Investitionstätigkeit', $fluss['investition']),
            $zeile('g-finanzierung', 'Geldfluss aus Finanzierungstätigkeit', $fluss['finanzierung']),
            $zeile('g-veraenderung', 'Veränderung flüssige Mittel', array_sum($fluss), 1),
            $zeile('g-anfang', 'Flüssige Mittel am Anfang', $anfangMittel),
            $zeile('g-ende', 'Flüssige Mittel am Ende', $endeMittel, 2),
        ];

        return [
            'aktiven' => $aktiven,
            'passiven' => $passiven,
            'betrieb' => $betrieb,
            'geldfluss' => $geldfluss,
            'kapital' => ['fonds' => [...$fonds, ...$fondsKonten], 'organisation' => ['anfang' => $orgAnfang, 'ergebnis' => $orgErgebnis, 'ende' => $orgAnfang + $orgErgebnis]],
            'ohne_funktion' => $ohneFunktion,
        ];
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
