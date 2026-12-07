<?php

namespace App\Enums;

enum Rolle: string
{
    case Administration = 'administration';
    case Kasse = 'kasse';
    case Lesen = 'lesen';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Administration => 'Administration',
            self::Kasse => 'Kasse',
            self::Lesen => 'Lesen',
        };
    }

    /** Administration and Kasse may change contacts, payments and documents. */
    public function darfBearbeiten(): bool
    {
        return $this !== self::Lesen;
    }

    public static function optionen(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->bezeichnung()])->all();
    }
}
