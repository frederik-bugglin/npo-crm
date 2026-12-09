<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bankbuchung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'bankbuchungen';

    public const STATUS = [
        'automatisch' => 'Automatisch zugeordnet',
        'vorgeschlagen' => 'Zu prüfen',
        'bestaetigt' => 'Bestätigt',
        'ignoriert' => 'Keine Zuordnung',
        'belastung' => 'Belastung',
    ];

    protected $fillable = [
        'kontoimport_id', 'bankreferenz', 'richtung', 'ist_rueckbuchung', 'betrag_rappen', 'waehrung', 'valuta', 'buchungsdatum',
        'gegenpartei_name', 'gegenpartei_adresse', 'gegenpartei_land', 'gegenpartei_iban', 'referenz', 'mitteilung', 'status', 'hinweis', 'kontakt_id',
        'vorschlag', 'aufgehoben_durch_id', 'end_to_end_id', 'instd_betrag_rappen', 'instd_waehrung', 'kostenstelle_id',
    ];

    protected function casts(): array
    {
        return ['valuta' => 'date', 'buchungsdatum' => 'date', 'vorschlag' => 'array', 'ist_rueckbuchung' => 'boolean'];
    }

    public function protokollBezeichnung(): string
    {
        return ($this->richtung === 'gutschrift' ? 'Gutschrift' : 'Belastung').' '.Betrag::mitWaehrung($this->betrag_rappen).' vom '.$this->valuta?->format('d.m.Y');
    }

    public function istGutschrift(): bool
    {
        return $this->richtung === 'gutschrift';
    }

    public function scopePruefliste(Builder $q): Builder
    {
        return $q->where('status', 'vorgeschlagen');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function spenden(): HasMany
    {
        return $this->hasMany(Spende::class);
    }

    public function beitragszahlungen(): HasMany
    {
        return $this->hasMany(Beitragszahlung::class);
    }

    public function guthaben(): HasMany
    {
        return $this->hasMany(Guthaben::class);
    }

    public function kostenstelle(): BelongsTo
    {
        return $this->belongsTo(Kostenstelle::class);
    }

    public function aufgehobenDurch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'aufgehoben_durch_id');
    }
}
