<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SelbstpflegeRunde extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'selbstpflege_runden';

    protected $fillable = ['titel', 'frist', 'gueltig_bis', 'user_id'];

    protected function casts(): array
    {
        return ['frist' => 'date', 'gueltig_bis' => 'date'];
    }

    public function anfragen(): HasMany
    {
        return $this->hasMany(SelbstpflegeAnfrage::class, 'runde_id');
    }

    public function laeuft(): bool
    {
        return today()->lte($this->gueltig_bis);
    }
}
