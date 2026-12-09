<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One payment file (pain.001) with the released invoices it pays. */
class Zahlungslauf extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'zahlungslaeufe';

    protected $fillable = ['msg_id', 'ausfuehrung_am', 'anzahl', 'summe_rappen', 'xml', 'erstellt_von'];

    protected $protokollOhne = ['xml'];

    protected function casts(): array
    {
        return ['ausfuehrung_am' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return "Zahlungsdatei {$this->msg_id}";
    }

    public function rechnungen(): HasMany
    {
        return $this->hasMany(Eingangsrechnung::class);
    }
}
