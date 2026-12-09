<?php

namespace App\Enums;

enum Rolle: string
{
    case Administration = 'administration';
    case Kasse = 'kasse';
    case Lesen = 'lesen';
    // Time-limited read access to the books for the auditors.
    case Revision = 'revision';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Administration => 'Administration',
            self::Kasse => 'Kasse',
            self::Lesen => 'Lesen',
            self::Revision => 'Revision',
        };
    }

    /** Administration and Kasse may change contacts, payments and documents. */
    public function darfBearbeiten(): bool
    {
        return $this === self::Administration || $this === self::Kasse;
    }

    public static function optionen(): array
    {
        return collect([self::Administration, self::Kasse, self::Lesen])->mapWithKeys(fn (self $r) => [$r->value => $r->bezeichnung()])->all();
    }
}
