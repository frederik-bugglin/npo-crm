<?php

namespace Database\Factories;

use App\Models\Kontakt;
use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kontakt>
 */
class KontaktFactory extends Factory
{
    public function definition(): array
    {
        $faker = $this->faker;

        return [
            'organisation_id' => Organisation::aktuelleId() ?? Organisation::factory(),
            'vorname' => $faker->firstName(),
            'nachname' => $faker->lastName(),
            'email' => $faker->optional(0.85)->safeEmail(),
            'strasse' => $faker->streetAddress(),
            'plz' => $faker->postcode(),
            'ort' => $faker->city(),
            'land' => $faker->randomElement(['CH', 'CH', 'CH', 'CH', 'DE', 'AT']),
            'eintritt' => $faker->optional(0.8)->dateTimeBetween('-30 years', 'now'),
            'mitgliedschaft' => $faker->randomElement(array_keys(Kontakt::MITGLIEDSCHAFTEN)),
            'notiz' => $faker->optional(0.2)->sentence(),
        ];
    }
}
