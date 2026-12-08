<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Beziehung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'beziehungen';

    protected $fillable = ['kontakt_id', 'bezogener_kontakt_id', 'art'];

    public const ARTEN = ['ansprechperson' => 'Ansprechperson', 'partner' => 'Partnerin/Partner', 'elternteil' => 'Elternteil', 'kind' => 'Kind', 'arbeitgeber' => 'Arbeitgeber', 'andere' => 'Andere'];

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function bezogenerKontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class, 'bezogener_kontakt_id');
    }
}
