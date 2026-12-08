<?php

namespace Database\Factories;

use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mitgliedschaft>
 */
class MitgliedschaftFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::aktuelleId() ?? Organisation::factory(),
            'kontakt_id' => Kontakt::factory(),
            'mitgliedschaftstyp_id' => Mitgliedschaftstyp::factory(),
            'beginn' => $this->faker->dateTimeBetween('-25 years', '-1 month')->format('Y-m-d'),
            'ende' => null,
        ];
    }
}
