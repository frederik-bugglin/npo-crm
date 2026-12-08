<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;

/** Cost centre: a project, area, earmarked fund or event that income and expenses are attributed to. */
class Kostenstelle extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kostenstellen';

    protected $fillable = ['nummer', 'name', 'art', 'beginn', 'ende', 'aktiv'];

    public const ARTEN = ['projekt' => 'Projekt', 'bereich' => 'Bereich', 'fonds' => 'Zweckgebundener Fonds', 'anlass' => 'Anlass'];

    protected function casts(): array
    {
        return ['beginn' => 'date', 'ende' => 'date', 'aktiv' => 'boolean'];
    }

    public function protokollBezeichnung(): string
    {
        return $this->bezeichnung();
    }

    public function bezeichnung(): string
    {
        return trim(($this->nummer ? "{$this->nummer} " : '').$this->name);
    }

    public function gilt(\DateTimeInterface $datum): bool
    {
        $tag = $datum->format('Y-m-d');

        return (! $this->beginn || $this->beginn->toDateString() <= $tag) && (! $this->ende || $this->ende->toDateString() >= $tag);
    }
}
