<?php

namespace Database\Factories;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organisation>
 */
class OrganisationFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Musikverein '.fake()->city(), 'land' => 'CH', 'waehrung' => 'CHF'];
    }
}
