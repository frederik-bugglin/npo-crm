<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Bankbuchung;
use App\Models\Eingangsrechnung;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BuchhaltungUebersichtTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function rechnung(string $status, string $faellig, ?string $iban = null, int $rappen = 10000): void
    {
        Eingangsrechnung::create([
            'lieferant' => 'Druckerei Muster', 'betrag_rappen' => $rappen, 'rechnungsdatum' => '2026-05-01', 'faellig_am' => $faellig,
            'text' => 'Programmhefte', 'konto_id' => Konto::where('nummer', '6000')->sole()->id, 'status' => $status, 'iban' => $iban,
            'erfasst_von' => $this->admin->id,
        ]);
    }

    public function test_next_steps_list_what_waits_most_urgent_first(): void
    {
        $this->get('/buchhaltung')->assertInertia(fn (AssertableInertia $p) => $p
            ->component('buchhaltung/index')
            ->has('naechstes', 1)
            ->where('naechstes.0.titel', 'Anfangsbestände erfassen'));

        $this->rechnung('offen', '2026-06-01');
        $this->rechnung('freigegeben', '2026-06-10', 'CH9300762011623852957', 25000);
        $this->rechnung('freigegeben', '2026-07-31', 'CH9300762011623852957', 15050);
        $this->rechnung('eingereicht', '2026-07-15');
        $this->rechnung('bezahlt', '2026-01-31');
        Bankbuchung::create(['bankreferenz' => 'R1', 'richtung' => 'gutschrift', 'betrag_rappen' => 5000, 'valuta' => '2026-06-01', 'status' => 'vorgeschlagen']);

        $this->get('/buchhaltung')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('naechstes.0.titel', 'Rechnungen überfällig')
            ->where('naechstes.0.anzahl', 2)
            ->where('naechstes.0.dringend', true)
            ->where('naechstes.1.titel', 'Zahlung ungeklärt')
            ->where('naechstes.1.href', '/zahlungen')
            ->where('naechstes.2.titel', 'Spesenabrechnung zu prüfen')
            ->where('naechstes.3.titel', 'Rechnung zur Freigabe')
            ->where('naechstes.4.titel', 'Zahlungen bereit')
            ->where('naechstes.4.text', fn (string $t) => str_contains($t, '400.50'))
            ->where('naechstes.5.titel', 'Anfangsbestände erfassen'));
    }

    public function test_readers_see_no_next_steps(): void
    {
        $leser = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->rechnung('offen', '2026-06-01');

        $this->actingAs($leser)->get('/buchhaltung')->assertInertia(fn (AssertableInertia $p) => $p->where('naechstes', []));
    }

    public function test_both_settings_save_together_and_unchanged_values_do_nothing(): void
    {
        $this->put('/buchhaltung/einstellungen', ['debitoren' => true, 'freigabe_zwei' => true])
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'zwei Personen') && str_contains($s, 'Debitoren'));
        $o = Organisation::aktuelle()->fresh();
        $this->assertTrue($o->debitoren_fuehren);
        $this->assertTrue((bool) $o->freigabe_zwei);

        $this->put('/buchhaltung/einstellungen', ['debitoren' => true, 'freigabe_zwei' => true])->assertSessionHas('status', 'Nichts geändert.');

        // The cashier may change the receivables but not the release rule.
        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->actingAs($kasse)->put('/buchhaltung/einstellungen', ['debitoren' => false])->assertSessionHasNoErrors();
        $this->assertFalse(Organisation::aktuelle()->fresh()->debitoren_fuehren);
        $this->actingAs($kasse)->put('/buchhaltung/einstellungen', ['debitoren' => false, 'freigabe_zwei' => false])->assertForbidden();
    }
}
