<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Haushalt extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'haushalte';

    protected $fillable = ['name', 'briefanrede'];

    public function protokollBezeichnung(): string
    {
        return $this->name;
    }

    public function mitglieder(): HasMany
    {
        return $this->hasMany(Kontakt::class);
    }
}
