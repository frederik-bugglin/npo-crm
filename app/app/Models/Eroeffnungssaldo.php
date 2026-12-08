<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Opening balance of a balance sheet account in a financial year; scoped through its year. */
class Eroeffnungssaldo extends Model
{
    protected $table = 'eroeffnungssalden';

    public $timestamps = false;

    protected $fillable = ['geschaeftsjahr_id', 'konto_id', 'saldo_rappen'];

    protected function casts(): array
    {
        return ['saldo_rappen' => 'integer'];
    }

    public function konto(): BelongsTo
    {
        return $this->belongsTo(Konto::class);
    }
}
