<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Prepayment of a contact, settled against the next membership invoice. */
class Guthaben extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'guthaben';

    protected $fillable = ['kontakt_id', 'bankbuchung_id', 'betrag_rappen', 'datum', 'verrechnet_mit_id', 'verrechnet_am', 'storniert_am'];

    protected function casts(): array
    {
        return ['datum' => 'date', 'verrechnet_am' => 'date', 'storniert_am' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return 'Guthaben CHF '.Betrag::formatiere($this->betrag_rappen);
    }

    public function scopeVerfuegbar(Builder $q): Builder
    {
        return $q->whereNull('verrechnet_am')->whereNull('storniert_am');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }
}
