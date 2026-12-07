<?php

namespace Database\Seeders;

use App\Models\Kontakt;
use Illuminate\Database\Seeder;

class KontaktSeeder extends Seeder
{
    public function run(): void
    {
        // Fixed seed so every test installation shows the same demo data.
        if (Kontakt::exists()) {
            return;
        }

        fake()->seed(42);
        Kontakt::factory()->count(120)->create();
    }
}
