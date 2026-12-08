<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A donation through a payment provider, with the donor's details as the provider delivered them. */
class OnlineSpende extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'online_spenden';

    public const ANBIETER = [
        'raisenow' => 'RaiseNow',
        'payrexx' => 'Payrexx',
        'stripe' => 'Stripe',
        'paypal' => 'PayPal',
        'datatrans' => 'Datatrans',
        'andere' => 'Anderer Anbieter',
    ];

    public const STATUS = [
        'vorgeschlagen' => 'Zu prüfen',
        'automatisch' => 'Automatisch zugeordnet',
        'bestaetigt' => 'Bestätigt',
        'ignoriert' => 'Keine Spende',
        'erstattet' => 'Erstattet',
    ];

    protected $fillable = [
        'anbieter', 'transaktions_id', 'betrag_rappen', 'gebuehr_rappen', 'waehrung', 'datum', 'auszahlung', 'zahlart',
        'vorname', 'nachname', 'firma', 'email', 'strasse', 'plz', 'ort', 'land', 'zweck',
        'status', 'hinweis', 'kontakt_id', 'bankbuchung_id', 'import_nr',
    ];

    protected function casts(): array
    {
        return ['datum' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return self::ANBIETER[$this->anbieter].' '.$this->transaktions_id.' CHF '.Betrag::formatiere($this->betrag_rappen);
    }

    public function spenderName(): string
    {
        $person = trim(($this->vorname ?? '').' '.($this->nachname ?? ''));

        return $person !== '' ? $person : ($this->firma ?: ($this->email ?: 'Unbekannt'));
    }

    /** What reached the account after the provider's fee. */
    public function nettoRappen(): int
    {
        return $this->betrag_rappen - (int) $this->gebuehr_rappen;
    }

    /** Donations booked count for the payout: everything not refunded or dismissed. */
    public function scopeVerbucht(Builder $q): Builder
    {
        return $q->whereIn('status', ['automatisch', 'bestaetigt', 'vorgeschlagen']);
    }

    public function scopePruefliste(Builder $q): Builder
    {
        return $q->where('status', 'vorgeschlagen');
    }

    /** Groups donations paid out together: the provider's payout, otherwise the import they came with. */
    public function gruppe(): string
    {
        return $this->anbieter.'|'.($this->auszahlung ?: 'import-'.$this->import_nr);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function bankbuchung(): BelongsTo
    {
        return $this->belongsTo(Bankbuchung::class);
    }

    public function spende(): HasOne
    {
        return $this->hasOne(Spende::class);
    }
}
