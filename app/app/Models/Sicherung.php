<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sicherung extends Model
{
    protected $table = 'sicherungen';

    public const STATUS = ['laufend' => 'Läuft', 'fertig' => 'Fertig', 'fehler' => 'Fehlgeschlagen'];

    public const ANLASS = ['manuell' => 'Von Hand', 'cron' => 'Regelmässig', 'update' => 'Vor dem Update'];

    protected $fillable = ['anlass', 'status', 'pfad', 'mit_dateien', 'stand', 'groesse', 'meldung', 'user_id'];

    protected function casts(): array
    {
        return ['stand' => 'array', 'mit_dateien' => 'boolean'];
    }

    public function laeuft(): bool
    {
        return $this->status === 'laufend';
    }

    /** Share of the work done, 0 to 100, for the progress bar. */
    public function fortschritt(): int
    {
        $s = $this->stand;
        $teile = max(1, count($s['tabellen']) + ($this->mit_dateien ? 1 : 0));
        $fertig = $s['tabelle'] + ($s['dateien_fertig'] ?? false ? 1 : 0);

        return $this->status === 'fertig' ? 100 : min(99, (int) floor($fertig / $teile * 100));
    }
}
