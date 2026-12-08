<?php

namespace App\Console\Commands;

use App\Models\Organisation;
use App\Services\Versand\Versand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Runs every minute from the hosting cron and sends waiting mails within each hourly limit. */
class VersandAbarbeiten extends Command
{
    protected $signature = 'versand:abarbeiten';

    protected $description = 'Wartende E-Mails versenden (Limit pro Stunde je Organisation)';

    public function handle(Versand $versand): int
    {
        foreach (Organisation::all() as $o) {
            Organisation::setzeAktuelle($o);
            $n = $versand->abarbeiten();
            if ($n > 0) {
                $this->info("{$o->name}: {$n} gesendet");
            }
        }
        Organisation::setzeAktuelle(null);
        // Lets the interface tell whether the cron job is set up.
        Cache::forever('versand:letzter_lauf', now()->toIso8601String());

        return self::SUCCESS;
    }
}
