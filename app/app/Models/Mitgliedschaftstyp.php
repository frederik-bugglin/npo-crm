<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Database\Factories\MitgliedschaftstypFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mitgliedschaftstyp extends Model
{
    /** @use HasFactory<MitgliedschaftstypFactory> */
    use GehoertZurOrganisation, HasFactory, WirdProtokolliert;

    protected $table = 'mitgliedschaftstypen';

    protected $fillable = ['name', 'beitrag_rappen', 'zaehlt_als_spende', 'stimmrecht', 'aktiv', 'reihenfolge'];

    protected function casts(): array
    {
        return ['zaehlt_als_spende' => 'boolean', 'stimmrecht' => 'boolean', 'aktiv' => 'boolean', 'beitrag_rappen' => 'integer'];
    }

    public function protokollBezeichnung(): string
    {
        return $this->name;
    }

    public function mitgliedschaften(): HasMany
    {
        return $this->hasMany(Mitgliedschaft::class);
    }

    /** @return array<int, string> id => name, in display order */
    public static function optionen(bool $nurAktive = true): array
    {
        return self::query()->when($nurAktive, fn ($q) => $q->where('aktiv', true))
            ->orderBy('reihenfolge')->orderBy('name')->pluck('name', 'id')->all();
    }
}
