<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Postal code format per country: 4 digits in CH, LI and AT, 5 in DE, FR and IT. */
class Postleitzahl implements ValidationRule
{
    private const STELLEN = ['CH' => 4, 'LI' => 4, 'AT' => 4, 'DE' => 5, 'FR' => 5, 'IT' => 5];

    public function __construct(private string $land) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $stellen = self::STELLEN[$this->land] ?? null;
        if ($stellen && ! preg_match('/^\d{'.$stellen.'}$/', (string) $value)) {
            $fail("Die PLZ besteht in diesem Land aus {$stellen} Ziffern.");
        }
    }
}
