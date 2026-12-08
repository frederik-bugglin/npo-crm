<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Protokoll extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'protokoll';

    public const UPDATED_AT = null;

    protected $fillable = ['organisation_id', 'user_id', 'aktion', 'objekt_typ', 'objekt_id', 'bezeichnung', 'aenderungen'];

    protected function casts(): array
    {
        return ['aenderungen' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function schreibe(string $aktion, Model $objekt, ?array $aenderungen = null): self
    {
        return self::create([
            'organisation_id' => $objekt instanceof Organisation ? $objekt->getKey() : ($objekt->getAttribute('organisation_id') ?? Organisation::aktuelleId()),
            'user_id' => auth()->id(),
            'aktion' => $aktion,
            'objekt_typ' => class_basename($objekt),
            'objekt_id' => $objekt->getKey(),
            'bezeichnung' => method_exists($objekt, 'protokollBezeichnung') ? $objekt->protokollBezeichnung() : null,
            'aenderungen' => $aenderungen,
        ]);
    }
}
