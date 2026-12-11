<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AbstimmungFrage extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'abstimmung_fragen';

    public const ANTWORTEN = ['ja' => 'Ja', 'nein' => 'Nein', 'enthaltung' => 'Enthaltung'];

    protected $fillable = ['abstimmung_id', 'position', 'text', 'erlaeuterung'];

    public function abstimmung(): BelongsTo
    {
        return $this->belongsTo(Abstimmung::class);
    }

    public function stimmen(): HasMany
    {
        return $this->hasMany(AbstimmungStimme::class, 'frage_id');
    }
}
