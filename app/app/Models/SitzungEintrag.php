<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of the minutes: a note, a decision, an election or an open task. */
class SitzungEintrag extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'sitzung_eintraege';

    public const ARTEN = ['notiz' => 'Notiz', 'beschluss' => 'Beschluss', 'wahl' => 'Wahl', 'pendenz' => 'Pendenz'];

    public const ERGEBNISSE = ['angenommen' => 'Angenommen', 'abgelehnt' => 'Abgelehnt'];

    protected $fillable = ['sitzung_id', 'traktandum_id', 'art', 'text', 'ergebnis', 'ja', 'nein', 'enthaltung', 'person', 'faellig_am', 'erledigt_am'];

    protected function casts(): array
    {
        return ['faellig_am' => 'date', 'erledigt_am' => 'datetime'];
    }

    public function sitzung(): BelongsTo
    {
        return $this->belongsTo(Sitzung::class);
    }

    public function traktandum(): BelongsTo
    {
        return $this->belongsTo(Traktandum::class);
    }

    public function scopeOffenePendenzen(Builder $q): Builder
    {
        return $q->where('art', 'pendenz')->whereNull('erledigt_am');
    }

    public function protokollBezeichnung(): string
    {
        return (self::ARTEN[$this->art] ?? 'Eintrag').' '.mb_strimwidth($this->text, 0, 60, '…');
    }
}
