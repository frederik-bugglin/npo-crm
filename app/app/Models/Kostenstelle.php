<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Cost centre: a project, area, earmarked fund or event that income and expenses are attributed to. */
class Kostenstelle extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kostenstellen';

    protected $fillable = ['nummer', 'name', 'art', 'beginn', 'ende', 'aktiv', 'funktion'];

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

    /** The cost centre a purpose names, by name or number, if it is valid on that date. */
    public static function ausZweck(?string $zweck, \DateTimeInterface $datum, ?Collection $alle = null): ?self
    {
        $zweck = mb_strtolower(trim((string) $zweck));
        if ($zweck === '') {
            return null;
        }
        $k = ($alle ?? self::all())->first(fn (self $k) => mb_strtolower($k->name) === $zweck || ($k->nummer && mb_strtolower($k->nummer) === $zweck));

        return $k && $k->gilt($datum) ? $k : null;
    }

    public function gilt(\DateTimeInterface $datum): bool
    {
        $tag = $datum->format('Y-m-d');

        return (! $this->beginn || $this->beginn->toDateString() <= $tag) && (! $this->ende || $this->ende->toDateString() >= $tag);
    }
}
