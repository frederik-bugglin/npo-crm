<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kalenderschritt extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kalenderschritte';

    protected $fillable = ['schluessel', 'titel', 'beschreibung', 'monat', 'aktiv'];

    protected function casts(): array
    {
        return ['aktiv' => 'boolean', 'monat' => 'integer'];
    }

    public const MONATE = [1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April', 5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember'];

    public function protokollBezeichnung(): string
    {
        return 'Jahreskalender: '.$this->titel;
    }

    public function erledigungen(): HasMany
    {
        return $this->hasMany(KalenderErledigt::class);
    }
}
