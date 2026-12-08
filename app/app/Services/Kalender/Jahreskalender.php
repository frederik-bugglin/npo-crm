<?php

namespace App\Services\Kalender;

use App\Models\Beitragsrechnung;
use App\Models\Bescheinigung;
use App\Models\KalenderErledigt;
use App\Models\Kalenderschritt;
use App\Models\Organisation;
use App\Models\SelbstpflegeRunde;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The association's year as a sequence of steps. A pass ("Durchgang") starts in the organisation's
 * start month; built-in steps are recognised as done from the data, every step can also be ticked by hand.
 */
class Jahreskalender
{
    /** Built-in steps of v1: key => [title, month, description, link]. */
    public const STANDARD = [
        'selbstpflege' => ['Selbstpflege-Runde', 12, 'Mitglieder und Spender prüfen ihre Angaben über einen persönlichen Link.', '/selbstpflege'],
        'bescheinigungen' => ['Spendenbescheinigungen', 1, 'Bescheinigungen für das vergangene Jahr erstellen und verschicken.', '/bescheinigungen'],
        'beitragslauf' => ['Beitragslauf', 2, 'Beitragsrechnungen mit QR-Einzahlungsschein an alle Mitglieder.', '/beitraege'],
        'erinnerungen' => ['Zahlungserinnerungen', 4, 'Offene Beiträge erinnern.', '/beitraege'],
    ];

    /** @return Collection<int, Kalenderschritt> */
    public function schritte(): Collection
    {
        $vorhanden = Kalenderschritt::whereNotNull('schluessel')->pluck('schluessel')->all();
        foreach (array_diff(array_keys(self::STANDARD), $vorhanden) as $schluessel) {
            [$titel, $monat, $beschreibung] = self::STANDARD[$schluessel];
            Kalenderschritt::create(['schluessel' => $schluessel, 'titel' => $titel, 'monat' => $monat, 'beschreibung' => $beschreibung]);
        }

        $start = $this->start();

        return Kalenderschritt::orderBy('id')->get()
            ->sortBy(fn (Kalenderschritt $s) => [($s->monat - $start + 12) % 12, $s->id])->values();
    }

    public function start(): int
    {
        return Organisation::aktuelle()->kalender_start ?: 12;
    }

    /** Start year of the pass that contains the given day. */
    public function durchgang(?Carbon $heute = null): int
    {
        $heute ??= today();

        return $heute->month >= $this->start() ? $heute->year : $heute->year - 1;
    }

    public function datum(Kalenderschritt $schritt, int $durchgang): Carbon
    {
        return Carbon::create($schritt->monat >= $this->start() ? $durchgang : $durchgang + 1, $schritt->monat, 1)->startOfDay();
    }

    public static function durchgangText(int $durchgang, int $start): string
    {
        return $start === 1 ? "Vereinsjahr {$durchgang}" : 'Vereinsjahr '.$durchgang.'/'.substr((string) ($durchgang + 1), -2);
    }

    /**
     * Active steps of the pass with status: erledigt | faellig (its month has started) | spaeter.
     *
     * @return list<array<string, mixed>>
     */
    public function uebersicht(?Carbon $heute = null): array
    {
        $heute ??= today();
        $durchgang = $this->durchgang($heute);
        $schritte = $this->schritte()->where('aktiv', true);
        $vonHand = KalenderErledigt::where('durchgang', $durchgang)->pluck('kalenderschritt_id')->all();

        return $schritte->map(function (Kalenderschritt $s) use ($durchgang, $heute, $vonHand) {
            $datum = $this->datum($s, $durchgang);
            $automatisch = $this->automatischErledigt($s, $durchgang, $datum);
            $erledigt = $automatisch || in_array($s->id, $vonHand, true);

            return [
                'id' => $s->id,
                'titel' => $s->titel,
                'beschreibung' => $s->beschreibung,
                'monat' => Kalenderschritt::MONATE[$s->monat].' '.$datum->year,
                'ziel' => $this->ziel($s, $datum),
                'link' => $s->schluessel ? self::STANDARD[$s->schluessel][3] ?? null : null,
                'status' => $erledigt ? 'erledigt' : ($datum->lte($heute) ? 'faellig' : 'spaeter'),
                'automatisch' => $automatisch,
            ];
        })->values()->all();
    }

    public function markiere(Kalenderschritt $schritt, bool $erledigt, ?Carbon $heute = null): void
    {
        $durchgang = $this->durchgang($heute);
        if ($erledigt) {
            KalenderErledigt::firstOrCreate(['kalenderschritt_id' => $schritt->id, 'durchgang' => $durchgang], ['user_id' => auth()->id()]);
        } else {
            KalenderErledigt::where('kalenderschritt_id', $schritt->id)->where('durchgang', $durchgang)->delete();
        }
    }

    /** Year a built-in step works on, e.g. receipts in January are for the year before. */
    private function jahr(Kalenderschritt $s, Carbon $datum): ?int
    {
        return match ($s->schluessel) {
            'bescheinigungen' => $s->monat <= 6 ? $datum->year - 1 : $datum->year,
            'beitragslauf', 'erinnerungen' => $s->monat >= 10 ? $datum->year + 1 : $datum->year,
            default => null,
        };
    }

    private function ziel(Kalenderschritt $s, Carbon $datum): ?string
    {
        $jahr = $this->jahr($s, $datum);

        return $jahr ? "für {$jahr}" : null;
    }

    private function automatischErledigt(Kalenderschritt $s, int $durchgang, Carbon $datum): bool
    {
        $jahr = $this->jahr($s, $datum);
        $von = Carbon::create($durchgang, $this->start(), 1)->startOfDay();

        return match ($s->schluessel) {
            'selbstpflege' => SelbstpflegeRunde::where('created_at', '>=', $von)->where('created_at', '<', $von->copy()->addYear())->exists(),
            'bescheinigungen' => Bescheinigung::where('jahr', $jahr)->exists(),
            'beitragslauf' => Beitragsrechnung::where('jahr', $jahr)->exists(),
            'erinnerungen' => Beitragsrechnung::where('jahr', $jahr)->where('mahnstufe', '>', 0)->exists(),
            default => false,
        };
    }
}
