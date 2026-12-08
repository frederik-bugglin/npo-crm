<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelbstpflegeAnfrage extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'selbstpflege_anfragen';

    public const STATUS = [
        'offen' => 'Keine Antwort',
        'bestaetigt' => 'Alles stimmt',
        'eingereicht' => 'Änderung zu prüfen',
        'uebernommen' => 'Übernommen',
        'abgelehnt' => 'Abgelehnt',
        'verfallen' => 'Verfallen',
    ];

    protected $fillable = ['runde_id', 'kontakt_id', 'token', 'token_hash', 'code', 'code_hash', 'status', 'aenderungen', 'nachricht', 'geoeffnet_am', 'eingereicht_am', 'erledigt_am', 'erledigt_von'];

    protected $hidden = ['token', 'code', 'token_hash', 'code_hash'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'code' => 'encrypted',
            'aenderungen' => 'array',
            'geoeffnet_am' => 'datetime',
            'eingereicht_am' => 'datetime',
            'erledigt_am' => 'datetime',
        ];
    }

    public static function hash(string $wert): string
    {
        return hash('sha256', strtoupper(trim($wert)));
    }

    /** Fingerprint of what the treasurer saw; changes when the member sends again. */
    public function version(): string
    {
        return hash('sha256', json_encode([$this->aenderungen, $this->nachricht, $this->eingereicht_am?->toIso8601String()]));
    }

    public function runde(): BelongsTo
    {
        return $this->belongsTo(SelbstpflegeRunde::class, 'runde_id');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function link(): string
    {
        return url('/p/'.$this->token);
    }

    public function offenFuerAntwort(): bool
    {
        return in_array($this->status, ['offen', 'bestaetigt', 'eingereicht'], true) && $this->runde->laeuft();
    }
}
