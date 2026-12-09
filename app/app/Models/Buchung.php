<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A journal entry. Entries are never changed; a mistake is reversed by a storno entry. */
class Buchung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'buchungen';

    protected $fillable = ['geschaeftsjahr_id', 'nummer', 'datum', 'text', 'quelle_type', 'quelle_id', 'storno_von_id', 'erfasst_von'];

    protected function casts(): array
    {
        return ['datum' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return "Buchung {$this->nummer}";
    }

    public function belege(): HasMany
    {
        return $this->hasMany(Beleg::class)->orderBy('id');
    }

    public function zeilen(): HasMany
    {
        return $this->hasMany(Buchungszeile::class);
    }

    public function geschaeftsjahr(): BelongsTo
    {
        return $this->belongsTo(Geschaeftsjahr::class);
    }

    public function quelle(): MorphTo
    {
        return $this->morphTo();
    }

    public function stornoVon(): BelongsTo
    {
        return $this->belongsTo(self::class, 'storno_von_id');
    }

    public function storniertDurch(): HasOne
    {
        return $this->hasOne(self::class, 'storno_von_id');
    }

    public function betragRappen(): int
    {
        return (int) $this->zeilen->sum('soll_rappen');
    }
}
