<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Geschaeftsjahr extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'geschaeftsjahre';

    protected $fillable = ['beginn', 'ende', 'abgeschlossen_am', 'anhang', 'leistungsbericht'];

    protected function casts(): array
    {
        return ['beginn' => 'date', 'ende' => 'date', 'abgeschlossen_am' => 'datetime'];
    }

    public function eroeffnungssalden(): HasMany
    {
        return $this->hasMany(Eroeffnungssaldo::class);
    }

    public function istAbgeschlossen(): bool
    {
        return $this->abgeschlossen_am !== null;
    }

    public function protokollBezeichnung(): string
    {
        return 'Geschäftsjahr '.$this->bezeichnung();
    }

    /** "2026" for a calendar year, "2026/27" otherwise. */
    public function bezeichnung(): string
    {
        return $this->beginn->year === $this->ende->year ? (string) $this->beginn->year : $this->beginn->year.'/'.$this->ende->format('y');
    }
}
