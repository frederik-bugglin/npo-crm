<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** One answer to one question, without any link to the person who gave it. */
class AbstimmungStimme extends Model
{
    use GehoertZurOrganisation, HasUuids;

    protected $table = 'abstimmung_stimmen';

    public $timestamps = false;

    protected $fillable = ['frage_id', 'antwort'];

    /** Random ids, not ordered ones: the order of the rows must not reveal the order of the voters. */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }
}
