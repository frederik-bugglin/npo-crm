<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A vote by personal link for the members with a vote at a meeting, open until its deadline. */
class Abstimmung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'abstimmungen';

    protected $fillable = ['sitzung_id', 'titel', 'frist', 'gestartet_am', 'beendet_am'];

    protected function casts(): array
    {
        return ['frist' => 'datetime', 'gestartet_am' => 'datetime', 'beendet_am' => 'datetime'];
    }

    public function sitzung(): BelongsTo
    {
        return $this->belongsTo(Sitzung::class);
    }

    public function fragen(): HasMany
    {
        return $this->hasMany(AbstimmungFrage::class)->orderBy('position');
    }

    public function zugaenge(): HasMany
    {
        return $this->hasMany(AbstimmungZugang::class);
    }

    /** entwurf | offen | beendet */
    public function status(): string
    {
        return match (true) {
            ! $this->gestartet_am => 'entwurf',
            $this->beendet_am !== null || $this->frist->isPast() => 'beendet',
            default => 'offen',
        };
    }

    public function protokollBezeichnung(): string
    {
        return "Abstimmung {$this->titel}";
    }
}
