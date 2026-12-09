<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Beitragszahlung extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'beitragszahlungen';

    protected $fillable = ['beitragsrechnung_id', 'bankbuchung_id', 'guthaben_id', 'betrag_rappen', 'datum', 'herkunft', 'storniert_am', 'kasse_id'];

    protected function casts(): array
    {
        return ['datum' => 'date', 'storniert_am' => 'date'];
    }

    public function beitragsrechnung(): BelongsTo
    {
        return $this->belongsTo(Beitragsrechnung::class);
    }
}
