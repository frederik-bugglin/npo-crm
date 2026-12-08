<?php

namespace Database\Factories;

use App\Models\Beitragsrechnung;
use App\Models\Kontakt;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Beitragsrechnung> */
class BeitragsrechnungFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kontakt_id' => Kontakt::factory(),
            'jahr' => 2026,
            'betrag_rappen' => 8000,
            'rechnungsdatum' => '2026-02-01',
            'faellig_am' => '2026-03-31',
            'status' => 'offen',
        ];
    }
}
