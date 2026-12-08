<?php

namespace App\Rules;

use App\Support\Iban;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class GueltigeIban implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Iban::istGueltig((string) $value)) {
            $fail('Die IBAN ist ungültig. Bitte prüfe die Eingabe, z.B. CH93 0076 2011 6238 5295 7.');
        }
    }
}
