<?php

namespace App\Models;

use App\Models\Concerns\WirdProtokolliert;
use App\Support\Erscheinungsbild;
use App\Support\Iban;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organisation extends Model
{
    use HasFactory, WirdProtokolliert;

    protected $table = 'organisationen';

    protected $fillable = [
        'name', 'land', 'waehrung', 'adresszusatz', 'strasse', 'plz', 'ort', 'email', 'telefon', 'website', 'uid',
        'iban', 'qr_iban', 'anredeform', 'unterschriften', 'foto_platz', 'erscheinungsbild', 'auto_spende', 'mail_limit_stunde', 'kalender_start', 'bescheinigung_minimum_rappen', 'bescheinigung_hinweis', 'dank_ab_rappen', 'dank_persoenlich_ab_rappen', 'geschaeftsjahr_beginn_monat', 'debitoren_fuehren', 'freigabe_zwei',
    ];

    protected function casts(): array
    {
        return ['erscheinungsbild' => 'array', 'unterschriften' => 'array', 'foto_platz' => 'array', 'auto_spende' => 'boolean', 'debitoren_fuehren' => 'boolean', 'freigabe_zwei' => 'boolean', 'geschaeftsjahr_beginn_monat' => 'integer'];
    }

    protected static function booted(): void
    {
        static::created(function (self $o) {
            Beziehungsart::legeStandardAn($o);
            Anrede::legeStandardAn($o);
        });
        static::saving(function (self $o) {
            $o->iban = $o->iban ? Iban::normalisiere($o->iban) : null;
            $o->qr_iban = $o->qr_iban ? Iban::normalisiere($o->qr_iban) : null;
        });
    }

    public function protokollBezeichnung(): string
    {
        return $this->name;
    }

    public function design(): Erscheinungsbild
    {
        return new Erscheinungsbild($this->erscheinungsbild ?? [], $this->id);
    }

    /** Lines of the sender address as printed on letters and the payment part. */
    public function adresszeilen(): array
    {
        return array_values(array_filter([$this->name, $this->adresszusatz, $this->strasse, trim("{$this->plz} {$this->ort}")]));
    }

    /** Ready for payment slips: needs an account and a complete address. */
    public function kannZahlteilErstellen(): bool
    {
        return filled($this->iban ?? $this->qr_iban) && filled($this->plz) && filled($this->ort);
    }

    public function vorlagen(): HasMany
    {
        return $this->hasMany(Vorlage::class);
    }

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
