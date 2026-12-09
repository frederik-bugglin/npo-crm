<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Spende extends Model
{
    use GehoertZurOrganisation, HasFactory, WirdProtokolliert;

    protected $table = 'spenden';

    public const ZAHLUNGSARTEN = ['bank' => 'Überweisung', 'bar' => 'Bar', 'online' => 'Online', 'andere' => 'Andere'];

    public const HERKUNFT = ['manuell' => 'Von Hand', 'csv' => 'Import', 'bank' => 'Kontoauszug', 'anbieter' => 'Zahlungsanbieter'];

    public const DANK = ['vorgeschlagen' => 'Dank offen', 'verschickt' => 'Verdankt', 'persoenlich' => 'Persönlich verdankt', 'nicht_noetig' => 'Kein Dank nötig'];

    protected $fillable = ['kontakt_id', 'betrag_rappen', 'datum', 'zahlungsart', 'zweck', 'vermerk', 'herkunft', 'bankbuchung_id', 'online_spende_id', 'transaktions_id', 'dank_status', 'verdankung_id', 'storniert_am', 'kostenstelle_id', 'kasse_id'];

    protected function casts(): array
    {
        return ['datum' => 'date', 'storniert_am' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return 'Spende CHF '.Betrag::formatiere($this->betrag_rappen).' vom '.$this->datum?->format('d.m.Y');
    }

    /** Donations that count: not reversed. */
    public function scopeGueltig(Builder $q): Builder
    {
        return $q->whereNull('storniert_am');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function verdankung(): BelongsTo
    {
        return $this->belongsTo(Verdankung::class);
    }

    public function kostenstelle(): BelongsTo
    {
        return $this->belongsTo(Kostenstelle::class);
    }

    public function bankbuchung(): BelongsTo
    {
        return $this->belongsTo(Bankbuchung::class);
    }
}
