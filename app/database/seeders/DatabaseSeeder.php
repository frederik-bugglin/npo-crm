<?php

namespace Database\Seeders;

use App\Enums\Rolle;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data for development and the test server. Idempotent, because the setup endpoint
 * may run on every deploy. A real installation creates its organisation in the installer.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $organisation = Organisation::firstOrCreate(['name' => 'Musikverein Harmonie'], ['land' => 'CH', 'waehrung' => 'CHF']);
        Organisation::setzeAktuelle($organisation);

        $benutzer = [
            ['test@example.com', 'Test Administration', Rolle::Administration],
            ['kasse@example.com', 'Test Kasse', Rolle::Kasse],
            ['lesen@example.com', 'Test Lesen', Rolle::Lesen],
        ];
        foreach ($benutzer as [$email, $name, $rolle]) {
            User::firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => 'password',
                'email_verified_at' => now(),
                'organisation_id' => $organisation->id,
                'rolle' => $rolle,
            ]);
        }

        $this->call(KontaktSeeder::class);
        Organisation::setzeAktuelle(null);
    }
}
