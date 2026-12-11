<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A meeting: the general assembly, a board meeting or another gathering, with its agenda and invitation. */
class Sitzung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'sitzungen';

    public const ARTEN = ['mitgliederversammlung' => 'Mitgliederversammlung', 'vorstand' => 'Vorstandssitzung', 'andere' => 'Andere Sitzung'];

    protected $fillable = ['art', 'titel', 'beginn', 'ort', 'hinweis', 'eingeladen_am', 'vorsitz', 'protokoll_fuehrung', 'protokoll_abgeschlossen_am'];

    protected function casts(): array
    {
        return ['beginn' => 'datetime', 'eingeladen_am' => 'datetime', 'protokoll_abgeschlossen_am' => 'datetime'];
    }

    public function traktanden(): HasMany
    {
        return $this->hasMany(Traktandum::class)->orderBy('position');
    }

    public function anhaenge(): HasMany
    {
        return $this->hasMany(SitzungAnhang::class)->orderBy('id');
    }

    public function teilnahmen(): HasMany
    {
        return $this->hasMany(SitzungTeilnahme::class);
    }

    public function eintraege(): HasMany
    {
        return $this->hasMany(SitzungEintrag::class)->orderBy('id');
    }

    public function istVorbei(): bool
    {
        return $this->beginn->isPast();
    }

    public function protokollBezeichnung(): string
    {
        return "Sitzung {$this->titel} vom {$this->beginn->format('d.m.Y')}";
    }
}
