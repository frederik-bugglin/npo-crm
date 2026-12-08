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
        $land = $faker->randomElement(['CH', 'CH', 'CH', 'CH', 'CH', 'DE', 'AT']);

        return [
            'organisation_id' => Organisation::aktuelleId() ?? Organisation::factory(),
            'typ' => 'person',
            'anrede' => $faker->randomElement(['frau', 'herr']),
            'vorname' => $faker->firstName(),
            'nachname' => $faker->lastName(),
            'email' => $faker->optional(0.85)->safeEmail(),
            'telefon' => $faker->optional(0.5)->numerify('+41 7# ### ## ##'),
            'strasse' => $faker->streetAddress(),
            'plz' => $land === 'DE' ? $faker->numerify('#####') : $faker->numerify('####'),
            'ort' => $faker->city(),
            'land' => $land,
            'sprache' => 'de',
            'notiz' => $faker->optional(0.2)->sentence(),
        ];
    }

    public function organisation(): static
    {
        return $this->state(fn () => [
            'typ' => 'organisation',
            'anrede' => null,
            'vorname' => null,
            'nachname' => null,
            'firma' => $this->faker->randomElement(['Stiftung', 'Genossenschaft', 'Bäckerei', 'Garage']).' '.$this->faker->lastName(),
        ]);
    }
}
