<?php

namespace Database\Factories;

use App\Models\Mitgliedschaftstyp;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mitgliedschaftstyp>
 */
class MitgliedschaftstypFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organisation_id' => Organisation::aktuelleId() ?? Organisation::factory(),
            'name' => $this->faker->unique()->randomElement(['Aktivmitglied', 'Passivmitglied', 'Gönnerin/Gönner', 'Ehrenmitglied', 'Familie', 'Jugend']),
            'beitrag_rappen' => $this->faker->randomElement([3000, 5000, 8000, 10000]),
        ];
    }
}
