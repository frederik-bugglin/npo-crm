<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Beziehungsart extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'beziehungsarten';

    protected $fillable = ['schluessel', 'name'];

    public const STANDARD = ['ansprechperson' => 'Ansprechperson', 'partner' => 'Partnerin/Partner', 'elternteil' => 'Elternteil', 'kind' => 'Kind', 'arbeitgeber' => 'Arbeitgeber', 'andere' => 'Andere'];

    protected static function booted(): void
    {
        static::creating(function (self $a) {
            $a->schluessel ??= Str::limit(Str::slug($a->name, '_'), 30, '').'_'.Str::lower(Str::random(6));
        });
    }

    /** Key => name for the current organisation. */
    public static function optionen(): array
    {
        return self::orderBy('name')->pluck('name', 'schluessel')->all();
    }

    public static function legeStandardAn(Organisation $o): void
    {
        foreach (self::STANDARD as $schluessel => $name) {
            if (! self::withoutGlobalScopes()->where('organisation_id', $o->id)->where('schluessel', $schluessel)->exists()) {
                // Defaults are not a change anyone made, so they stay out of the audit trail.
                (new self)->forceFill(['organisation_id' => $o->id, 'schluessel' => $schluessel, 'name' => $name])->saveQuietly();
            }
        }
    }

    public function anzahlVerwendet(): int
    {
        return Beziehung::where('art', $this->schluessel)->count();
    }

    public function protokollBezeichnung(): string
    {
        return "Beziehungsart {$this->name}";
    }
}
