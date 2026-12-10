<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A further e-mail address of a contact. Letters and links go to the main address on the contact. */
class KontaktEmail extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kontakt_emails';

    protected $fillable = ['kontakt_id', 'email', 'art'];

    public const ARTEN = ['privat' => 'Privat', 'geschaeftlich' => 'Geschäftlich', 'andere' => 'Andere'];

    protected static function booted(): void
    {
        static::saving(fn (self $e) => $e->email = mb_strtolower(trim($e->email)));
    }

    public function protokollBezeichnung(): string
    {
        return $this->email;
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }
}
