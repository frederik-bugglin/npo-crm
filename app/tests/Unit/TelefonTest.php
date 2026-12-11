<?php

namespace Tests\Unit;

use App\Support\Telefon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelefonTest extends TestCase
{
    public static function nummern(): array
    {
        return [
            ['079 123 45 67', '+41 79 123 45 67'],
            ['0791234567', '+41 79 123 45 67'],
            ['+41 (0)79 123 45 67', '+41 79 123 45 67'],
            ['0041 44 123 45 67', '+41 44 123 45 67'],
            ['0800 123 456', '+41 800 123 456'],
            ['+423 234 56 78', '+423 234 56 78'],
            ['+49 30 1234567', '+49 301 234 567'],
            ['+33 6 12 34 56 78', '+33 6 12 34 56 78'],
            ['+39 02 1234 5678', '+39 021 234 56 78'],
            ['+81 3 1234 5678', '+813 123 456 78'],
            ['abends 079 123 45 67', 'abends 079 123 45 67'],
            ['', null],
            ['+41', null],
        ];
    }

    #[DataProvider('nummern')]
    public function test_vereinheitlicht(string $eingabe, ?string $erwartet): void
    {
        $this->assertSame($erwartet, Telefon::normalisiere($eingabe));
    }
}
