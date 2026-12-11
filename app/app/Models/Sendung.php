<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Sendung extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'sendungen';

    public const ARTEN = ['beitragsrechnung' => 'Beitragsrechnung', 'mahnung' => 'Zahlungserinnerung', 'dankesbrief' => 'Dankesbrief', 'spendenbescheinigung' => 'Spendenbescheinigung', 'selbstpflege' => 'Angaben prüfen', 'rundschreiben' => 'Rundschreiben', 'einladung' => 'Einladung', 'abstimmung' => 'Online-Abstimmung'];

    public const STATUS = [
        'wartend' => 'Wartet',
        'sendet' => 'Wird gesendet',
        'gesendet' => 'Gesendet',
        'fehler' => 'Fehlgeschlagen',
        'gedruckt' => 'Gedruckt',
        'ruecklaeufer' => 'Unzustellbar',
        'hinfaellig' => 'Nicht mehr nötig',
    ];

    // After this many failed attempts a mail is no longer retried automatically.
    public const MAX_VERSUCHE = 3;

    protected $fillable = ['kontakt_id', 'art', 'bezug_typ', 'bezug_id', 'kanal', 'status', 'email', 'versuche', 'fehler', 'gesendet_am'];

    protected function casts(): array
    {
        return ['gesendet_am' => 'datetime'];
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function bezug(): MorphTo
    {
        return $this->morphTo('bezug', 'bezug_typ', 'bezug_id');
    }

    public function scopeZuSenden(Builder $q): Builder
    {
        return $q->where('kanal', 'email')->where('status', 'wartend');
    }

    public function scopePostOffen(Builder $q): Builder
    {
        return $q->where('kanal', 'post')->where('status', 'wartend');
    }

    public function statusText(): string
    {
        return $this->kanal === 'post' && $this->status === 'wartend' ? 'Druck offen' : self::STATUS[$this->status];
    }
}
