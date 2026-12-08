<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One debit or credit line of a journal entry; scoped through its entry. */
class Buchungszeile extends Model
{
    protected $table = 'buchungszeilen';

    public $timestamps = false;

    protected $fillable = ['buchung_id', 'konto_id', 'kostenstelle_id', 'soll_rappen', 'haben_rappen'];

    protected function casts(): array
    {
        return ['soll_rappen' => 'integer', 'haben_rappen' => 'integer'];
    }

    public function konto(): BelongsTo
    {
        return $this->belongsTo(Konto::class);
    }

    public function kostenstelle(): BelongsTo
    {
        return $this->belongsTo(Kostenstelle::class);
    }

    public function buchung(): BelongsTo
    {
        return $this->belongsTo(Buchung::class);
    }
}
