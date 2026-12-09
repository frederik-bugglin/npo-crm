<?php

namespace Tests\Feature;

use App\Models\Bankbuchung;
use App\Models\Buchung;
use App\Models\Geschaeftsjahr;
use App\Models\Kontakt;
use App\Models\Konto;
use App\Models\Kostenstelle;
use App\Models\OnlineSpende;
use App\Models\Organisation;
use App\Models\Spende;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use App\Services\OnlineSpenden\OnlineSpenden;
use App\Services\Zahlungen\Zuordnung;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BuchhaltungAutomatikTest extends TestCase
{
    use RefreshDatabase;

    private Kontakt $kontakt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->kontakt = Kontakt::factory()->create();
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function einrichten(): void
    {
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    private function saldo(string $rolle): int
    {
        return app(Journal::class)->saldo(Konto::mitRolle($rolle), Geschaeftsjahr::orderBy('beginn')->first());
    }

    private function gutschrift(int $rappen, string $ref = 'R1', string $datum = '2026-03-10'): Bankbuchung
    {
        return Bankbuchung::create(['bankreferenz' => $ref, 'richtung' => 'gutschrift', 'betrag_rappen' => $rappen, 'valuta' => $datum, 'status' => 'vorgeschlagen']);
    }

    public function test_a_bank_credit_books_what_it_paid_and_the_rest_waits_as_unexplained(): void
    {
        $this->einrichten();
        $b = $this->gutschrift(15000);
        $this->assertSame(15000, $this->saldo('bank'));
        $this->assertSame(-15000, $this->saldo('ungeklaert'));

        app(Zuordnung::class)->bestaetige($b, $this->kontakt, ['spende' => 10000, 'guthaben' => 5000]);
        $this->assertSame(15000, $this->saldo('bank'));
        $this->assertSame(0, $this->saldo('ungeklaert'));
        $this->assertSame(-10000, $this->saldo('spenden'));
        $this->assertSame(-5000, $this->saldo('guthaben'));
        // The first entry was reversed and booked again; exactly one live entry remains.
        $live = Buchung::where('quelle_type', $b->getMorphClass())->where('quelle_id', $b->id)->whereNull('storno_von_id')->whereDoesntHave('storniertDurch')->get();
        $this->assertCount(1, $live);
        $this->assertSame(3, Buchung::count());

        // Running the nightly check again changes nothing.
        $this->post('/buchhaltung/nachfuehren')->assertSessionHas('status', 'Alles war schon verbucht.');
        $this->assertSame(3, Buchung::count());
    }

    public function test_a_reversal_takes_the_donation_off_the_books(): void
    {
        $this->einrichten();
        $b = $this->gutschrift(8000);
        app(Zuordnung::class)->bestaetige($b, $this->kontakt, ['spende' => 8000]);
        $zurueck = Bankbuchung::create(['bankreferenz' => 'R2', 'richtung' => 'belastung', 'ist_rueckbuchung' => true, 'betrag_rappen' => 8000, 'valuta' => '2026-03-20', 'status' => 'vorgeschlagen']);
        app(Zuordnung::class)->rueckbuchung($zurueck, $b);

        $this->assertSame(0, $this->saldo('bank'));
        $this->assertSame(0, $this->saldo('spenden'));
        $this->assertSame(0, $this->saldo('ungeklaert'));
    }

    public function test_cash_and_hand_entered_donations_book_cash_box_and_clearing_account_with_cost_centre(): void
    {
        $this->einrichten();
        $orgel = Kostenstelle::create(['name' => 'Orgel', 'art' => 'fonds']);
        $bar = $this->kontakt->spenden()->create(['betrag_rappen' => 2000, 'datum' => '2026-04-01', 'zahlungsart' => 'bar', 'zweck' => 'orgel', 'herkunft' => 'manuell']);
        $this->kontakt->spenden()->create(['betrag_rappen' => 3000, 'datum' => '2026-04-02', 'zahlungsart' => 'bank', 'herkunft' => 'manuell']);

        $this->assertSame(2000, $this->saldo('kasse'));
        $this->assertSame(3000, $this->saldo('ungeklaert'));
        $this->assertSame(-5000, $this->saldo('spenden'));
        $zeile = Buchung::where('quelle_id', $bar->id)->where('quelle_type', $bar->getMorphClass())->sole()->zeilen->firstWhere('konto_id', Konto::mitRolle('spenden')->id);
        $this->assertSame($orgel->id, $zeile->kostenstelle_id);

        // Deleting the donation reverses its entry.
        $bar->delete();
        $this->assertSame(0, $this->saldo('kasse'));
    }

    public function test_online_donations_book_fee_and_the_payout_clears_the_provider(): void
    {
        $this->einrichten();
        $o = OnlineSpende::create(['anbieter' => 'raisenow', 'transaktions_id' => 'T1', 'betrag_rappen' => 10000, 'gebuehr_rappen' => 300, 'datum' => '2026-05-01', 'auszahlung' => 'P1', 'email' => 'x@example.org', 'status' => 'vorgeschlagen', 'import_nr' => 1]);
        $this->assertSame(9700, $this->saldo('anbieter'));
        $this->assertSame(-10000, $this->saldo('ungeklaert'));

        app(OnlineSpenden::class)->bestaetige($o, $this->kontakt);
        $this->assertSame(-10000, $this->saldo('spenden'));
        $this->assertSame(300, $this->saldo('gebuehren'));
        $this->assertSame(0, $this->saldo('ungeklaert'));

        $b = $this->gutschrift(9700, 'R9', '2026-05-05');
        app(OnlineSpenden::class)->ordneSammelgutschriftZu($b, 'raisenow|P1');
        $this->assertSame(0, $this->saldo('anbieter'));
        $this->assertSame(9700, $this->saldo('bank'));
        $this->assertSame(0, $this->saldo('ungeklaert'));
    }

    public function test_existing_data_is_booked_once_and_closed_or_earlier_years_stay_untouched(): void
    {
        // Recorded before the books were set up: no entries yet.
        $this->kontakt->spenden()->create(['betrag_rappen' => 1000, 'datum' => '2025-12-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell']);
        $this->kontakt->spenden()->create(['betrag_rappen' => 4000, 'datum' => '2026-02-01', 'zahlungsart' => 'bar', 'herkunft' => 'manuell']);
        $this->assertSame(0, Buchung::count());

        $this->einrichten();
        $this->post('/buchhaltung/nachfuehren')->assertSessionHas('status', '1 Buchungen erstellt oder nachgeführt. 1 Zahlungen liegen vor dem ersten oder in einem abgeschlossenen Geschäftsjahr und bleiben unverbucht.');
        $this->assertSame(4000, $this->saldo('kasse'));

        Geschaeftsjahr::query()->update(['abgeschlossen_am' => now()]);
        // A closed year refuses the change instead of leaving the books behind.
        $this->expectException(ValidationException::class);
        try {
            Spende::where('betrag_rappen', 4000)->first()->update(['betrag_rappen' => 4500]);
        } finally {
            $this->assertSame(1, Buchung::count());
            $this->assertSame(1, Spende::where('betrag_rappen', 4000)->count());
        }
    }
}
