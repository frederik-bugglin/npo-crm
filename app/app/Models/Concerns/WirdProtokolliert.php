<?php

namespace App\Models\Concerns;

use App\Models\Protokoll;

/**
 * Writes every create, change and delete of personal or financial data to the audit log.
 * Changes keep old and new values per field; fields listed in $protokollOhne are left out.
 */
trait WirdProtokolliert
{
    public static function bootWirdProtokolliert(): void
    {
        static::created(fn ($model) => Protokoll::schreibe('erstellt', $model, $model->protokollWerte($model->getAttributes())));

        static::updated(function ($model) {
            $neu = $model->protokollWerte($model->getChanges());
            if ($neu === []) {
                return;
            }
            $aenderungen = [];
            foreach ($neu as $feld => $wert) {
                $aenderungen[$feld] = ['alt' => $model->getOriginal($feld), 'neu' => $wert];
            }
            Protokoll::schreibe('geändert', $model, $aenderungen);
        });

        static::deleted(fn ($model) => Protokoll::schreibe('gelöscht', $model));
    }

    protected function protokollWerte(array $werte): array
    {
        $ohne = array_merge(['id', 'organisation_id', 'created_at', 'updated_at', 'password', 'remember_token'], $this->protokollOhne ?? []);

        return array_diff_key($werte, array_flip($ohne));
    }
}
