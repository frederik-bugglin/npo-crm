<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bankverbindung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'bankverbindungen';

    protected $fillable = ['kontakt_id', 'iban', 'inhaber'];

    protected static function booted(): void
    {
        static::saving(fn (self $b) => $b->iban = Iban::normalisiere($b->iban));
    }

    public function protokollBezeichnung(): string
    {
        return Iban::formatiere($this->iban);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }
}
