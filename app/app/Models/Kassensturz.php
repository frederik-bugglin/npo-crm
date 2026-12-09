<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A cash count: the counted amount against the booked balance, the difference booked with a reason. */
class Kassensturz extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kassenstuerze';

    /** Swiss notes and coins in centimes, largest first. */
    public const STUECKELUNG = [100000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 20, 10, 5];

    protected $fillable = ['kasse_id', 'datum', 'zaehlung', 'ist_rappen', 'soll_rappen', 'begruendung', 'buchung_id', 'erfasst_von'];

    protected function casts(): array
    {
        return ['datum' => 'date', 'zaehlung' => 'array'];
    }

    public function kasse(): BelongsTo
    {
        return $this->belongsTo(Kasse::class);
    }

    public function differenzRappen(): int
    {
        return $this->ist_rappen - $this->soll_rappen;
    }

    public function protokollBezeichnung(): string
    {
        return 'Kassensturz '.$this->datum->format('d.m.Y');
    }
}
