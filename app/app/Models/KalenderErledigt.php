<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;

class KalenderErledigt extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'kalender_erledigt';

    protected $fillable = ['kalenderschritt_id', 'durchgang', 'user_id'];
}
