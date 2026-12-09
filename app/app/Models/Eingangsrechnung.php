<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An invoice the organisation has to pay. While open it stands in the books as a payable. */
class Eingangsrechnung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'eingangsrechnungen';

    protected $fillable = ['lieferant', 'iban', 'referenz', 'mitteilung', 'betrag_rappen', 'rechnungsdatum', 'faellig_am', 'text', 'konto_id', 'kostenstelle_id', 'status', 'erfasst_von', 'freigabe1_von', 'freigabe1_am', 'freigabe2_von', 'freigabe2_am', 'zahlungslauf_id', 'bankbuchung_id', 'bezahlt_am', 'spesenzugang_id', 'zahlung_buchung_id', 'positionen', 'strasse', 'hausnummer', 'plz', 'ort', 'land', 'waehrung', 'fremdbetrag_rappen', 'kurs'];

    public const STATUS = ['eingereicht' => 'zu prüfen', 'offen' => 'offen', 'freigegeben' => 'freigegeben', 'in_zahlung' => 'in Zahlung', 'bezahlt' => 'bezahlt', 'storniert' => 'storniert'];

    /** Not yet paid: still owed to the supplier. */
    public const UNBEZAHLT = ['eingereicht', 'offen', 'freigegeben', 'in_zahlung'];

    protected function casts(): array
    {
        return ['rechnungsdatum' => 'date', 'faellig_am' => 'date', 'betrag_rappen' => 'integer', 'freigabe1_am' => 'datetime', 'freigabe2_am' => 'datetime', 'bezahlt_am' => 'date', 'positionen' => 'array', 'fremdbetrag_rappen' => 'integer', 'kurs' => 'decimal:6'];
    }

    /** The currency the supplier is paid in; book values stay in the organisation's currency. */
    public function zahlwaehrung(): string
    {
        return $this->waehrung ?: Betrag::waehrung();
    }

    public function istFremdwaehrung(): bool
    {
        return $this->zahlwaehrung() !== Betrag::waehrung();
    }

    /** The amount owed to the supplier, in the currency the supplier is paid in. */
    public function zahlbetragRappen(): int
    {
        return $this->istFremdwaehrung() ? (int) $this->fremdbetrag_rappen : $this->betrag_rappen;
    }

    public function protokollBezeichnung(): string
    {
        return "Rechnung {$this->lieferant}";
    }

    public function konto(): BelongsTo
    {
        return $this->belongsTo(Konto::class);
    }

    public function kostenstelle(): BelongsTo
    {
        return $this->belongsTo(Kostenstelle::class);
    }

    public function belege(): HasMany
    {
        return $this->hasMany(Beleg::class)->orderBy('id');
    }

    public function spesenzugang(): BelongsTo
    {
        return $this->belongsTo(Spesenzugang::class);
    }

    public function zahlungslauf(): BelongsTo
    {
        return $this->belongsTo(Zahlungslauf::class);
    }

    public function zahlungBuchung(): BelongsTo
    {
        return $this->belongsTo(Buchung::class, 'zahlung_buchung_id');
    }

    /** Released and not yet on its way: may be paid in a payment file, in cash or by card. */
    public function istZahlbar(): bool
    {
        return $this->status === 'freigegeben';
    }

    public function istStornierbar(): bool
    {
        return in_array($this->status, ['eingereicht', 'offen', 'freigegeben'], true);
    }

    public function istOffen(): bool
    {
        return in_array($this->status, self::UNBEZAHLT, true);
    }

    public function freigabe1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'freigabe1_von');
    }

    public function freigabe2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'freigabe2_von');
    }

    public static function benoetigteFreigaben(): int
    {
        return Organisation::aktuelle()?->freigabe_zwei ? 2 : 1;
    }

    /** With two releases, they must come from two different people. */
    public function darfFreigeben(User $user): bool
    {
        return $user->darfBearbeiten() && $this->status === 'offen'
            && $this->freigabe1_von !== $user->id && $this->freigabe2_von !== $user->id;
    }

    public function freigeben(User $user): void
    {
        $felder = $this->freigabe1_von === null
            ? ['freigabe1_von' => $user->id, 'freigabe1_am' => now()]
            : ['freigabe2_von' => $user->id, 'freigabe2_am' => now()];
        $anzahl = ($this->freigabe1_von === null ? 0 : 1) + 1;
        $this->update($felder + ($anzahl >= self::benoetigteFreigaben() ? ['status' => 'freigegeben'] : []));
    }

    public function freigabeZuruecknehmen(): void
    {
        $this->update(['status' => 'offen', 'freigabe1_von' => null, 'freigabe1_am' => null, 'freigabe2_von' => null, 'freigabe2_am' => null]);
    }

    public function istUeberfaellig(): bool
    {
        return $this->istOffen() && today()->gt($this->faellig_am);
    }
}
