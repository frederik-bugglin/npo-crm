<?php

namespace Database\Seeders;

use App\Models\Bankverbindung;
use App\Models\Haushalt;
use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Mitgliedschaftstyp;
use App\Support\Iban;
use Illuminate\Database\Seeder;

class KontaktSeeder extends Seeder
{
    public function run(): void
    {
        if (Kontakt::exists()) {
            return;
        }
        // Fixed seed so every test installation shows the same demo data.
        fake()->seed(42);

        $typen = collect([
            ['Aktivmitglied', 8000, false, 1],
            ['Passivmitglied', 4000, false, 2],
            ['Gönnerin/Gönner', 10000, true, 3],
            ['Ehrenmitglied', 0, false, 4],
        ])->map(fn ($t) => Mitgliedschaftstyp::create(['name' => $t[0], 'beitrag_rappen' => $t[1], 'zaehlt_als_spende' => $t[2], 'reihenfolge' => $t[3]]));

        $personen = Kontakt::factory()->count(110)->create();
        $organisationen = Kontakt::factory()->organisation()->count(10)->create();

        foreach ($personen->concat($organisationen) as $i => $kontakt) {
            if (fake()->boolean(80)) {
                $beginn = fake()->dateTimeBetween('-25 years', '-2 months');
                Mitgliedschaft::create([
                    'kontakt_id' => $kontakt->id,
                    'mitgliedschaftstyp_id' => $typen[$kontakt->istOrganisation() ? 2 : fake()->randomElement([0, 0, 1, 1, 1, 2, 3])]->id,
                    'beginn' => $beginn->format('Y-m-d'),
                    // Some former members, so the list filter has something to show.
                    'ende' => fake()->boolean(10) ? fake()->dateTimeBetween($beginn, '-1 month')->format('Y-m-d') : null,
                ]);
            }
            if (fake()->boolean(40)) {
                Bankverbindung::create(['kontakt_id' => $kontakt->id, 'iban' => Iban::ausBban('CH', '00762'.str_pad((string) (1000000000 + $i * 7919), 12, '0', STR_PAD_LEFT))]);
            }
        }

        // Ten households of two people with the same family name and address.
        foreach ($personen->take(20)->chunk(2) as $paar) {
            [$a, $b] = $paar->values()->all();
            $haushalt = Haushalt::create(['name' => "Familie {$a->nachname}"]);
            $a->update(['haushalt_id' => $haushalt->id]);
            $b->update(['haushalt_id' => $haushalt->id, 'nachname' => $a->nachname, 'strasse' => $a->strasse, 'plz' => $a->plz, 'ort' => $a->ort, 'land' => $a->land]);
        }

        // One obvious duplicate to try the merge with.
        $original = $personen[30];
        Kontakt::create(['vorname' => $original->vorname, 'nachname' => $original->nachname, 'plz' => $original->plz, 'ort' => $original->ort, 'land' => $original->land, 'email' => $original->email, 'telefon' => '+41 79 000 00 00']);
    }
}
