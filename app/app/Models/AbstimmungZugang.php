<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's personal link to a vote. Records whether they voted, never how. */
class AbstimmungZugang extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'abstimmung_zugaenge';

    protected $fillable = ['abstimmung_id', 'kontakt_id', 'token', 'token_hash', 'abgestimmt_am'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'abgestimmt_am' => 'datetime'];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** The access for a link, from any organisation; sets that organisation as the current one. */
    public static function finde(string $token): ?self
    {
        $z = self::withoutGlobalScopes()->where('token_hash', self::hash($token))->first();
        if ($z) {
            Organisation::setzeAktuelle($z->organisation);
        }

        return $z;
    }

    public function abstimmung(): BelongsTo
    {
        return $this->belongsTo(Abstimmung::class);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function link(): string
    {
        return url('/a/'.$this->token);
    }
}
