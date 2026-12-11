<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person on the list of a meeting: invited, present or not, with or without a vote. */
class SitzungTeilnahme extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'sitzung_teilnahmen';

    protected $fillable = ['sitzung_id', 'kontakt_id', 'stimmberechtigt', 'anwesend'];

    protected function casts(): array
    {
        return ['stimmberechtigt' => 'boolean', 'anwesend' => 'boolean'];
    }

    public function sitzung(): BelongsTo
    {
        return $this->belongsTo(Sitzung::class);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }
}
