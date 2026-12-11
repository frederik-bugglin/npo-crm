<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item on the agenda of a meeting. */
class Traktandum extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'traktanden';

    protected $fillable = ['sitzung_id', 'position', 'titel', 'beschreibung'];

    public function sitzung(): BelongsTo
    {
        return $this->belongsTo(Sitzung::class);
    }
}
