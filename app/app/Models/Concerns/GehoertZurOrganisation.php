<?php

namespace App\Models\Concerns;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scopes every query to the current organisation and fills organisation_id on create.
 * Without a current organisation (migrations, installer) no filter applies.
 */
trait GehoertZurOrganisation
{
    public static function bootGehoertZurOrganisation(): void
    {
        static::addGlobalScope('organisation', function (Builder $query) {
            if ($id = Organisation::aktuelleId()) {
                $query->where($query->qualifyColumn('organisation_id'), $id);
            }
        });

        static::creating(function ($model) {
            $model->organisation_id ??= Organisation::aktuelleId();
        });
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
