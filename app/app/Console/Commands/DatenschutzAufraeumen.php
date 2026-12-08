<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Models\SelbstpflegeAnfrage;
use App\Services\Datenschutz\Aufbewahrung;
use Illuminate\Console\Command;

/**
 * Daily: changes submitted via self-service that nobody took over are deleted after a fixed period,
 * and anonymised contacts are deleted for good once their retention period is over.
 */
class DatenschutzAufraeumen extends Command
{
    /** Days after a round's links expired. */
    public const FRIST_TAGE = 90;

    protected $signature = 'datenschutz:aufraeumen';

    protected $description = 'Nicht übernommene Selbstpflege-Änderungen und anonymisierte Kontakte nach Ablauf der Aufbewahrungsfrist löschen';

    public function handle(): int
    {
        $n = SelbstpflegeAnfrage::withoutGlobalScopes()
            ->whereIn('status', ['eingereicht', 'abgelehnt'])
            ->where(fn ($q) => $q->whereNotNull('aenderungen')->orWhereNotNull('nachricht'))
            ->whereHas('runde', fn ($r) => $r->withoutGlobalScopes()->where('gueltig_bis', '<', today()->subDays(self::FRIST_TAGE)))
            ->get()
            ->each(fn (SelbstpflegeAnfrage $a) => $a->forceFill([
                'aenderungen' => null,
                'nachricht' => null,
                'status' => $a->status === 'eingereicht' ? 'verfallen' : $a->status,
            ])->saveQuietly())
            ->count();

        if ($n > 0) {
            $this->info("{$n} Selbstpflege-Änderungen gelöscht");
        }

        $vorher = Organisation::aktuelle();
        foreach (Organisation::all() as $o) {
            Organisation::setzeAktuelle($o);
            $geloescht = app(Aufbewahrung::class)->loescheFaellige();
            if ($geloescht > 0) {
                $this->info("{$o->name}: {$geloescht} Kontakte nach Ablauf der Aufbewahrungsfrist gelöscht");
            }
        }
        Organisation::setzeAktuelle($vorher);

        return self::SUCCESS;
    }
}
