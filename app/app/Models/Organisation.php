<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organisation extends Model
{
    use HasFactory;

    protected $table = 'organisationen';

    protected $fillable = ['name', 'land', 'waehrung'];

    // v1 runs one organisation per installation, but every table carries organisation_id so
    // several tenants stay possible later. The current one is set per request or per command.
    private static ?int $aktuelleId = null;

    public static function setzeAktuelle(?Organisation $organisation): void
    {
        self::$aktuelleId = $organisation?->id;
    }

    public static function aktuelleId(): ?int
    {
        return self::$aktuelleId ?? auth()->user()?->organisation_id;
    }

    public static function aktuelle(): ?self
    {
        $id = self::aktuelleId();

        return $id ? self::find($id) : null;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
