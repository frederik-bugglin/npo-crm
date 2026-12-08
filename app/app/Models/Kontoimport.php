<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kontoimport extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'kontoimporte';

    protected $fillable = ['user_id', 'dateiname', 'format', 'konto_iban', 'anzahl_neu', 'anzahl_bekannt', 'anzahl_automatisch'];

    public function buchungen(): HasMany
    {
        return $this->hasMany(Bankbuchung::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
