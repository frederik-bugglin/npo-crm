<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Database\Factories\KontaktFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kontakt extends Model
{
    /** @use HasFactory<KontaktFactory> */
    use GehoertZurOrganisation, HasFactory, WirdProtokolliert;

    protected $table = 'kontakte';

    protected $fillable = [
        'vorname', 'nachname', 'email', 'strasse', 'plz', 'ort', 'land',
        'eintritt', 'mitgliedschaft', 'notiz',
    ];

    protected function casts(): array
    {
        return ['eintritt' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return trim("{$this->vorname} {$this->nachname}");
    }

    public const LAENDER = ['CH' => 'Schweiz', 'DE' => 'Deutschland', 'AT' => 'Österreich'];

    public const MITGLIEDSCHAFTEN = [
        'aktiv' => 'Aktivmitglied',
        'passiv' => 'Passivmitglied',
        'goenner' => 'Gönnerin/Gönner',
        'keine' => 'Keine Mitgliedschaft',
    ];
}
