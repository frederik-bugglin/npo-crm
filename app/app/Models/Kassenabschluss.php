<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Closes a cash box up to a date: its balance is fixed and no entry may touch it on or before that date. */
class Kassenabschluss extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kassenabschluesse';

    protected $fillable = ['kasse_id', 'bis', 'bestand_rappen', 'erfasst_von'];

    protected function casts(): array
    {
        return ['bis' => 'date'];
    }

    public function kasse(): BelongsTo
    {
        return $this->belongsTo(Kasse::class);
    }

    /** Why entries on these accounts on this date are refused, or null when the cash boxes are open. */
    public static function sperre(array $kontoIds, \DateTimeInterface $datum): ?string
    {
        $a = self::query()->join('kassen', 'kassen.id', '=', 'kassenabschluesse.kasse_id')
            ->whereIn('kassen.konto_id', $kontoIds)->where('kassenabschluesse.bis', '>=', $datum->format('Y-m-d'))
            ->orderByDesc('kassenabschluesse.bis')->first(['kassenabschluesse.bis', 'kassen.name']);

        return $a ? "Die Kasse {$a->name} ist bis ".$a->bis->format('d.m.Y').' abgeschlossen.' : null;
    }

    public function protokollBezeichnung(): string
    {
        return 'Kassenabschluss bis '.$this->bis->format('d.m.Y');
    }
}
