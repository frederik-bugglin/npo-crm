<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Beitragsrechnung extends Model
{
    use GehoertZurOrganisation, HasFactory, WirdProtokolliert;

    protected $table = 'beitragsrechnungen';

    public const STATUS = ['offen' => 'Offen', 'teilweise' => 'Teilweise bezahlt', 'bezahlt' => 'Bezahlt', 'erlassen' => 'Erlassen'];

    protected $fillable = ['kontakt_id', 'mitgliedschaft_id', 'jahr', 'betrag_rappen', 'rechnungsdatum', 'faellig_am', 'status', 'mahnstufe', 'gemahnt_am', 'zaehlt_als_spende'];

    protected function casts(): array
    {
        return ['rechnungsdatum' => 'date', 'faellig_am' => 'date', 'gemahnt_am' => 'date', 'zaehlt_als_spende' => 'boolean'];
    }

    public function protokollBezeichnung(): string
    {
        return "Beitrag {$this->jahr} CHF ".Betrag::formatiere($this->betrag_rappen);
    }

    public function bezahltRappen(): int
    {
        return (int) $this->zahlungen()->whereNull('storniert_am')->sum('betrag_rappen');
    }

    public function offenRappen(): int
    {
        return $this->status === 'erlassen' ? 0 : max(0, $this->betrag_rappen - $this->bezahltRappen());
    }

    /** Recomputes the payment status from the payments; a waived invoice stays waived. */
    public function aktualisiereStatus(): void
    {
        if ($this->status === 'erlassen') {
            return;
        }
        $bezahlt = $this->bezahltRappen();
        $this->status = match (true) {
            $bezahlt >= $this->betrag_rappen => 'bezahlt',
            $bezahlt > 0 => 'teilweise',
            default => 'offen',
        };
        $this->save();
    }

    public function scopeOffen(Builder $q): Builder
    {
        return $q->whereIn('status', ['offen', 'teilweise']);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function mitgliedschaft(): BelongsTo
    {
        return $this->belongsTo(Mitgliedschaft::class);
    }

    public function zahlungen(): HasMany
    {
        return $this->hasMany(Beitragszahlung::class);
    }
}
