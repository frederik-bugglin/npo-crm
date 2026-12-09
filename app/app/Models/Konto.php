<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;

/** An account of the chart of accounts. Balance sheet accounts (aktiv, passiv) carry over; income and expense accounts start at zero each year. */
class Konto extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'konten';

    protected $fillable = ['nummer', 'name', 'art', 'rolle', 'aktiv', 'kostenstelle_pflicht'];

    public function istErfolgskonto(): bool
    {
        return in_array($this->art, ['ertrag', 'aufwand'], true);
    }

    public const ARTEN = ['aktiv' => 'Aktiven', 'passiv' => 'Passiven', 'ertrag' => 'Einnahmen', 'aufwand' => 'Ausgaben'];

    // Roles the automatic bookings rely on; the account holding a role cannot be deleted or deactivated.
    public const ROLLEN = [
        'bank' => 'Bankkonto',
        'kasse' => 'Kasse',
        'anbieter' => 'Zahlungsanbieter',
        'ungeklaert' => 'Ungeklärte Zahlungen',
        'debitoren' => 'Offene Beiträge',
        'guthaben' => 'Vorauszahlungen',
        'verbindlichkeiten' => 'Rechnungen zum Bezahlen',
        'kapital' => 'Organisationskapital',
        'beitraege' => 'Mitgliederbeiträge',
        'spenden' => 'Spenden',
        'gebuehren' => 'Bank- und Zahlungsgebühren',
        'kassendifferenzen' => 'Kassendifferenzen',
    ];

    protected function casts(): array
    {
        return ['aktiv' => 'boolean', 'kostenstelle_pflicht' => 'boolean'];
    }

    public function protokollBezeichnung(): string
    {
        return "{$this->nummer} {$this->name}";
    }

    public function istBilanzkonto(): bool
    {
        return in_array($this->art, ['aktiv', 'passiv'], true);
    }

    public static function mitRolle(string $rolle): ?self
    {
        return self::where('rolle', $rolle)->first();
    }
}
