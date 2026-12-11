<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A free label for contacts, such as board, volunteers or sponsors. */
class Kategorie extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kategorien';

    protected $fillable = ['name'];

    /** The usual groups; every category is also an address list. */
    public const STANDARD = ['Vorstand', 'Mitarbeitende', 'Freiwillige', 'Stiftungen'];

    public static function legeStandardAn(Organisation $o): void
    {
        foreach (self::STANDARD as $name) {
            // Defaults are not a change anyone made, so they stay out of the audit trail.
            (new self)->forceFill(['organisation_id' => $o->id, 'name' => $name])->saveQuietly();
        }
    }

    public static function optionen(): array
    {
        return self::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
    }

    public function kontakte(): BelongsToMany
    {
        return $this->belongsToMany(Kontakt::class, 'kategorie_kontakt');
    }

    public function protokollBezeichnung(): string
    {
        return "Kategorie {$this->name}";
    }
}
