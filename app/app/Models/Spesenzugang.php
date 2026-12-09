<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A personal link for one person to hand in expenses without an account. */
class Spesenzugang extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'spesenzugaenge';

    protected $fillable = ['name', 'iban', 'token', 'token_hash', 'aktiv', 'erstellt_von'];

    protected $hidden = ['token', 'token_hash'];

    protected $protokollOhne = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'aktiv' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $z) {
            $z->iban = $z->iban ? Iban::normalisiere($z->iban) : null;
        });
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Sets a new token; the old link stops working. */
    public function neuerToken(): void
    {
        $token = Str::random(40);
        $this->fill(['token' => $token, 'token_hash' => self::hash($token)]);
    }

    public static function finde(string $token): ?self
    {
        $z = self::withoutGlobalScopes()->where('token_hash', self::hash($token))->where('aktiv', true)->first();
        if ($z) {
            Organisation::setzeAktuelle($z->organisation);
        }

        return $z;
    }

    public function link(): string
    {
        return route('spesen.oeffentlich', $this->token);
    }

    public function protokollBezeichnung(): string
    {
        return "Spesenlink {$this->name}";
    }

    public function abrechnungen(): HasMany
    {
        return $this->hasMany(Eingangsrechnung::class);
    }
}
