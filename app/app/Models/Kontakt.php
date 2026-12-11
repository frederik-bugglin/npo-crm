<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\StandardVorlagen;
use App\Support\Telefon;
use Database\Factories\KontaktFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Kontakt extends Model
{
    /** @use HasFactory<KontaktFactory> */
    use GehoertZurOrganisation, HasFactory, WirdProtokolliert;

    protected $table = 'kontakte';

    public const FELDER = [
        'typ', 'anrede', 'titel', 'vorname', 'nachname', 'firma', 'adresszusatz', 'strasse', 'postfach',
        'plz', 'ort', 'land', 'email', 'telefon', 'sprache', 'anredeform', 'geburtsdatum', 'haushalt_id',
        'keine_post', 'keine_mail', 'email_ungueltig', 'adresse_ungueltig', 'notiz',
    ];

    protected $fillable = self::FELDER;

    public const ANREDEFORMEN = ['du' => 'du', 'sie' => 'Sie'];

    /** "du" or "sie" for letters: the contact's own choice, otherwise the organisation's default. */
    public function kategorien(): BelongsToMany
    {
        return $this->belongsToMany(Kategorie::class, 'kategorie_kontakt');
    }

    public function anredeformFuer(?Organisation $o = null): string
    {
        $form = $this->anredeform ?: ($o ?? Organisation::aktuelle())?->anredeform;

        return isset(self::ANREDEFORMEN[$form]) ? $form : 'du';
    }

    public const TYPEN = ['person' => 'Person', 'organisation' => 'Organisation'];

    public const LAENDER = ['CH' => 'Schweiz', 'LI' => 'Liechtenstein', 'DE' => 'Deutschland', 'AT' => 'Österreich', 'FR' => 'Frankreich', 'IT' => 'Italien'];

    public const SPRACHEN = ['de' => 'Deutsch', 'fr' => 'Französisch', 'it' => 'Italienisch', 'en' => 'Englisch'];

    protected function casts(): array
    {
        return [
            'geburtsdatum' => 'date',
            'anonymisiert_am' => 'datetime',
            'keine_post' => 'boolean',
            'keine_mail' => 'boolean',
            'email_ungueltig' => 'boolean',
            'adresse_ungueltig' => 'boolean',
        ];
    }

    /** Always stored as "+41 79 123 45 67", whether typed, imported or sent by the member. */
    protected function telefon(): Attribute
    {
        return Attribute::make(set: fn (?string $wert) => Telefon::normalisiere($wert));
    }

    public function istOrganisation(): bool
    {
        return $this->typ === 'organisation';
    }

    /** Name for lists, sorted by family name: "Muster Anna" or "Stiftung Beispiel". */
    public function listenname(): string
    {
        if ($this->istOrganisation()) {
            return (string) $this->firma;
        }

        return trim("{$this->nachname} {$this->vorname}");
    }

    /** Name as written on letters: "Anna Muster" or "Stiftung Beispiel". */
    public function anzeigename(): string
    {
        if ($this->istOrganisation()) {
            return (string) $this->firma;
        }

        return trim("{$this->vorname} {$this->nachname}");
    }

    public function protokollBezeichnung(): string
    {
        return $this->anzeigename();
    }

    /** Address lines for an envelope window, without country for domestic mail. */
    public function adresszeilen(string $heimatland = 'CH'): array
    {
        $zeilen = [];
        if ($this->istOrganisation()) {
            $zeilen[] = $this->firma;
            if ($this->vorname || $this->nachname) {
                $zeilen[] = trim("{$this->vorname} {$this->nachname}");
            }
        } else {
            $zeilen[] = Anrede::fuer($this)?->text('anschrift', StandardVorlagen::sprache($this->sprache));
            $zeilen[] = trim("{$this->titel} {$this->vorname} {$this->nachname}");
        }

        return array_values(array_filter([...$zeilen, ...$this->postzeilen($heimatland)], fn ($z) => $z !== null && trim($z) !== ''));
    }

    /** The lines below the name: addition, street, PO box, town, and the country for mail abroad. */
    public function postzeilen(string $heimatland = 'CH'): array
    {
        $zeilen = [$this->adresszusatz, $this->strasse, $this->postfach, trim(($this->land !== $heimatland ? $this->land.'-' : '')."{$this->plz} {$this->ort}")];
        if ($this->land !== $heimatland) {
            $zeilen[] = self::LAENDER[$this->land] ?? $this->land;
        }

        return array_values(array_filter($zeilen, fn ($z) => $z !== null && trim($z) !== ''));
    }

    /**
     * One address for several people of a household: «Anna und Beat Muster»,
     * or «Anna Muster und Beat Keller» when the last names differ.
     *
     * @param  Collection<int, Kontakt>  $personen
     */
    public static function gemeinsameAdresszeilen(Collection $personen, string $heimatland = 'CH'): array
    {
        $erste = $personen->first();
        $kurz = $personen->pluck('nachname')->unique()->count() === 1 && $personen->every(fn (Kontakt $k) => filled($k->vorname));
        $namen = $personen->map(fn (Kontakt $k) => trim($kurz ? "{$k->titel} {$k->vorname}" : "{$k->titel} {$k->vorname} {$k->nachname}"))->values()->all();
        $letzter = array_pop($namen);
        $name = $namen ? implode(', ', $namen).' '.__('brief.und', [], StandardVorlagen::sprache($erste->sprache)).' '.$letzter : $letzter;

        return [$kurz ? "{$name} {$erste->nachname}" : $name, ...$erste->postzeilen($heimatland)];
    }

    /** Same household and same postal address, so letters can share an envelope. */
    public function couvertSchluessel(): ?string
    {
        if (! $this->haushalt_id || $this->istOrganisation() || ! $this->hatPostadresse()) {
            return null;
        }
        $teile = array_map(fn ($w) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $w))), [$this->adresszusatz, $this->strasse, $this->postfach, $this->plz, $this->ort, $this->land]);

        return $this->haushalt_id.'|'.implode('|', $teile);
    }

    public function hatPostadresse(): bool
    {
        return ! $this->adresse_ungueltig && filled($this->plz) && filled($this->ort) && (filled($this->strasse) || filled($this->postfach));
    }

    public function istPerMailErreichbar(): bool
    {
        return filled($this->email) && ! $this->email_ungueltig && ! $this->keine_mail;
    }

    /** By mail, or by post unless the person does not want any. For letters that are not mandatory. */
    public function istErreichbar(): bool
    {
        return $this->istPerMailErreichbar() || (! $this->keine_post && $this->hatPostadresse());
    }

    public function scopeSuche(Builder $query, ?string $suche): Builder
    {
        if (blank($suche)) {
            return $query;
        }

        return $query->where(fn ($w) => $w
            ->where('vorname', 'like', "%{$suche}%")
            ->orWhere('nachname', 'like', "%{$suche}%")
            ->orWhere('firma', 'like', "%{$suche}%")
            ->orWhere('email', 'like', "%{$suche}%")
            ->orWhere('ort', 'like', "%{$suche}%")
            ->orWhereHas('emails', fn ($e) => $e->where('email', 'like', "%{$suche}%"))
            // The contact number shown on the contact page.
            ->when(ctype_digit(trim($suche)), fn ($w) => $w->orWhere('id', (int) trim($suche))));
    }

    public function haushalt(): BelongsTo
    {
        return $this->belongsTo(Haushalt::class);
    }

    public function mitgliedschaften(): HasMany
    {
        return $this->hasMany(Mitgliedschaft::class);
    }

    public function bankverbindungen(): HasMany
    {
        return $this->hasMany(Bankverbindung::class);
    }

    /** Further e-mail addresses; letters and links go to the main address in email. */
    public function emails(): HasMany
    {
        return $this->hasMany(KontaktEmail::class)->orderBy('id');
    }

    public function spenden(): HasMany
    {
        return $this->hasMany(Spende::class);
    }

    public function beitragsrechnungen(): HasMany
    {
        return $this->hasMany(Beitragsrechnung::class);
    }

    public function guthaben(): HasMany
    {
        return $this->hasMany(Guthaben::class);
    }

    /** Donations and invoices are financial records that must be kept (and appear on receipts). */
    public function hatFinanzdaten(): bool
    {
        return $this->spenden()->exists() || $this->beitragsrechnungen()->exists() || $this->guthaben()->exists()
            || Bescheinigung::where('kontakt_id', $this->id)->exists() || Verdankung::where('kontakt_id', $this->id)->exists();
    }

    public function beziehungen(): HasMany
    {
        return $this->hasMany(Beziehung::class);
    }

    public function beziehungenZuMir(): HasMany
    {
        return $this->hasMany(Beziehung::class, 'bezogener_kontakt_id');
    }
}
