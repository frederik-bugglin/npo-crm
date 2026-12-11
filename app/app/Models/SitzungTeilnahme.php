<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person invited to a meeting. Later stages add attendance and voting rights here. */
class SitzungTeilnahme extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'sitzung_teilnahmen';

    protected $fillable = ['sitzung_id', 'kontakt_id'];

    public function sitzung(): BelongsTo
    {
        return $this->belongsTo(Sitzung::class);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }
}
