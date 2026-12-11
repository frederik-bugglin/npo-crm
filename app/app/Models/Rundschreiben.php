<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Support\StandardVorlagen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** One text to a chosen group, by e-mail or letter. A draft until it is sent, locked afterwards. */
class Rundschreiben extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'rundschreiben';

    protected $fillable = ['betreff', 'text', 'uebersetzungen', 'auswahl', 'auswahl_name', 'versendet_am', 'user_id'];

    protected function casts(): array
    {
        return ['uebersetzungen' => 'array', 'versendet_am' => 'datetime'];
    }

    public function sendungen(): MorphMany
    {
        return $this->morphMany(Sendung::class, 'bezug', 'bezug_typ', 'bezug_id');
    }

    public function protokollBezeichnung(): string
    {
        return $this->betreff;
    }

    /** The language a contact gets: their own if there is a text in it, otherwise German. */
    public function spracheFuer(Kontakt $k): string
    {
        $sprache = StandardVorlagen::sprache($k->sprache);

        return isset($this->uebersetzungen[$sprache]) ? $sprache : 'de';
    }

    /** @return array<string, array{betreff: string, text: string}> every written text, German first */
    public function texte(): array
    {
        return ['de' => ['betreff' => (string) $this->betreff, 'text' => (string) $this->text], ...($this->uebersetzungen ?? [])];
    }
}
