<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An invoice the organisation has to pay. While open it stands in the books as a payable. */
class Eingangsrechnung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'eingangsrechnungen';

    protected $fillable = ['lieferant', 'iban', 'referenz', 'mitteilung', 'betrag_rappen', 'rechnungsdatum', 'faellig_am', 'text', 'konto_id', 'kostenstelle_id', 'status', 'erfasst_von'];

    public const STATUS = ['offen' => 'offen', 'storniert' => 'storniert'];

    protected function casts(): array
    {
        return ['rechnungsdatum' => 'date', 'faellig_am' => 'date', 'betrag_rappen' => 'integer'];
    }

    public function protokollBezeichnung(): string
    {
        return "Rechnung {$this->lieferant}";
    }

    public function konto(): BelongsTo
    {
        return $this->belongsTo(Konto::class);
    }

    public function kostenstelle(): BelongsTo
    {
        return $this->belongsTo(Kostenstelle::class);
    }

    public function belege(): HasMany
    {
        return $this->hasMany(Beleg::class)->orderBy('id');
    }

    public function istOffen(): bool
    {
        return $this->status === 'offen';
    }

    public function istUeberfaellig(): bool
    {
        return $this->istOffen() && today()->gt($this->faellig_am);
    }
}
