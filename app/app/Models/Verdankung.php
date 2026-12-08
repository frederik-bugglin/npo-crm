<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Betrag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A thank-you to one donor for one or more donations, by letter or in person. */
class Verdankung extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'verdankungen';

    public const ARTEN = ['brief' => 'Dankesbrief', 'persoenlich' => 'Persönlich'];

    protected $fillable = ['kontakt_id', 'art', 'betrag_rappen', 'notiz', 'user_id'];

    public function protokollBezeichnung(): string
    {
        return self::ARTEN[$this->art].' über CHF '.Betrag::formatiere($this->betrag_rappen);
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function spenden(): HasMany
    {
        return $this->hasMany(Spende::class)->orderBy('datum')->orderBy('id');
    }
}
