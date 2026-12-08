<?php

namespace App\Console\Commands;

use App\Models\SelbstpflegeAnfrage;
use Illuminate\Console\Command;

/** Daily: changes submitted via self-service that nobody took over are deleted after a fixed period. */
class DatenschutzAufraeumen extends Command
{
    /** Days after a round's links expired. */
    public const FRIST_TAGE = 90;

    protected $signature = 'datenschutz:aufraeumen';

    protected $description = 'Nicht übernommene Änderungen aus abgelaufenen Selbstpflege-Runden löschen';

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

        return self::SUCCESS;
    }
}
