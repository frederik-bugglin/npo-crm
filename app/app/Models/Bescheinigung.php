<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A yearly donation receipt. Issued receipts are never changed; a correction is a new version. */
class Bescheinigung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'bescheinigungen';

    protected $fillable = ['kontakt_id', 'jahr', 'nummer', 'version', 'betrag_rappen', 'positionen', 'ersetzt_durch_id', 'ausgestellt_am', 'widerrufen_am'];

    protected function casts(): array
    {
        return ['widerrufen_am' => 'datetime', 'positionen' => 'array', 'ausgestellt_am' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return "Spendenbescheinigung {$this->nummer} (Version {$this->version}), CHF ".Betrag::formatiere($this->betrag_rappen);
    }

    /** The receipt currently valid for its contact and year. */
    public function scopeGueltig(Builder $q): Builder
    {
        return $q->whereNull('ersetzt_durch_id')->whereNull('widerrufen_am');
    }

    /** Latest version per contact and year, valid or revoked. */
    public function scopeAktuell(Builder $q): Builder
    {
        return $q->whereNull('ersetzt_durch_id');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function vorgaenger(): ?self
    {
        return $this->version > 1
            ? self::where('kontakt_id', $this->kontakt_id)->where('jahr', $this->jahr)->where('version', $this->version - 1)->first()
            : null;
    }
}
