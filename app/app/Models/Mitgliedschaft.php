<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Carbon\CarbonInterface;
use Database\Factories\MitgliedschaftFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mitgliedschaft extends Model
{
    /** @use HasFactory<MitgliedschaftFactory> */
    use GehoertZurOrganisation, HasFactory, WirdProtokolliert;

    protected $table = 'mitgliedschaften';

    protected $fillable = ['kontakt_id', 'mitgliedschaftstyp_id', 'beitrag_rappen', 'beginn', 'ende'];

    protected function casts(): array
    {
        return ['beginn' => 'date', 'ende' => 'date', 'beitrag_rappen' => 'integer'];
    }

    public function protokollBezeichnung(): string
    {
        return trim(($this->typ?->name ?? 'Mitgliedschaft').' '.($this->kontakt?->anzeigename() ?? ''));
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function typ(): BelongsTo
    {
        return $this->belongsTo(Mitgliedschaftstyp::class, 'mitgliedschaftstyp_id');
    }

    public function beitragsrechnungen(): HasMany
    {
        return $this->hasMany(Beitragsrechnung::class);
    }

    public function beitragRappen(): int
    {
        return $this->beitrag_rappen ?? $this->typ?->beitrag_rappen ?? 0;
    }

    /** Active on the given day: started on or before it and not ended before it. */
    public function scopeAktivAm(Builder $query, CarbonInterface $tag): Builder
    {
        return $query->whereDate('beginn', '<=', $tag)
            ->where(fn ($w) => $w->whereNull('ende')->orWhereDate('ende', '>=', $tag));
    }

    public function istAktivAm(CarbonInterface $tag): bool
    {
        return $this->beginn->lte($tag) && ($this->ende === null || $this->ende->gte($tag));
    }
}
