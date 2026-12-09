<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\SpesenEingangMail;
use App\Models\Buchung;
use App\Models\Eingangsrechnung;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\Spesenzugang;
use App\Models\User;
use App\Services\Buchhaltung\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SpesenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-05-20');
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->post('/buchhaltung/einrichten', ['jahr' => 2026, 'monat' => 1]);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function zugang(): array
    {
        $this->post('/buchhaltung/spesen', ['name' => 'Lea Muster'])->assertSessionHasNoErrors();
        $z = Spesenzugang::sole();

        return [$z, $z->token];
    }

    private function einreichen(string $token, array $felder = [])
    {
        return $this->post("/s/{$token}", $felder + [
            'iban' => 'CH56 0483 5012 3456 7800 9',
            'positionen' => [
                ['datum' => '2026-05-18', 'text' => 'Zugbillett', 'betrag' => '34.80'],
                ['datum' => '2026-05-19', 'text' => 'Apéro', 'betrag' => '120'],
            ],
            'belege' => [UploadedFile::fake()->create('quittung.pdf', 50, 'application/pdf')],
        ]);
    }

    public function test_a_person_hands_in_expenses_without_login_and_nothing_is_booked_yet(): void
    {
        [$z, $token] = $this->zugang();
        auth()->logout();
        Organisation::setzeAktuelle(null);

        $this->get("/s/{$token}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('spesen/oeffentlich')->where('name', 'Lea Muster'));
        $this->einreichen($token)->assertSessionHasNoErrors()->assertSessionHas('status');

        $r = Eingangsrechnung::withoutGlobalScopes()->sole();
        $this->assertSame(['eingereicht', 15480, 'CH5604835012345678009', $z->id], [$r->status, $r->betrag_rappen, $r->iban, $r->spesenzugang_id]);
        $this->assertCount(2, $r->positionen);
        $this->assertSame(1, $r->belege()->withoutGlobalScopes()->count());
        $this->assertSame(0, Buchung::withoutGlobalScopes()->where('quelle_type', $r->getMorphClass())->count());
        $this->get("/s/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->where('bisher.0.stand', 'wird geprüft')->where('iban', 'CH5604835012345678009'));
    }

    public function test_receipts_and_valid_amounts_are_required(): void
    {
        [, $token] = $this->zugang();
        $this->einreichen($token, ['belege' => []])->assertSessionHasErrors('belege');
        $this->einreichen($token, ['positionen' => [['datum' => '2026-05-18', 'text' => 'X', 'betrag' => '0']]])->assertSessionHasErrors('positionen.0.betrag');
        $this->einreichen($token, ['positionen' => [['datum' => '2026-06-30', 'text' => 'X', 'betrag' => '5']]])->assertSessionHasErrors('positionen.0.datum');
        $this->assertSame(0, Eingangsrechnung::count());
    }

    public function test_the_cashier_checks_books_and_releases_submitted_expenses(): void
    {
        [, $token] = $this->zugang();
        $this->einreichen($token);
        $r = Eingangsrechnung::sole();
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->updated_at->getTimestamp()])->assertForbidden();

        $this->put("/buchhaltung/rechnungen/{$r->id}", [
            'lieferant' => 'Lea Muster', 'betrag' => '154.80', 'rechnungsdatum' => '2026-05-20', 'text' => $r->text,
            'konto' => Konto::where('nummer', '6000')->sole()->id, 'iban' => $r->iban,
        ])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame('offen', $r->status);
        $this->assertSame(1, Buchung::where('quelle_type', $r->getMorphClass())->where('quelle_id', $r->id)->count());
        $this->post("/buchhaltung/rechnungen/{$r->id}/freigabe", ['stand' => $r->updated_at->getTimestamp()]);
        $this->assertSame('freigegeben', $r->fresh()->status);
    }

    public function test_the_cashier_is_told_by_mail_and_falls_back_to_the_administration(): void
    {
        Mail::fake();
        [, $token] = $this->zugang();
        $this->einreichen($token)->assertSessionHasNoErrors();
        Mail::assertSent(SpesenEingangMail::class, fn ($m) => $m->hasTo($this->admin->email));

        $kasse = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Kasse]);
        $this->einreichen($token)->assertSessionHasNoErrors();
        Mail::assertSent(SpesenEingangMail::class, fn ($m) => $m->hasTo($kasse->email));
        Mail::assertSent(SpesenEingangMail::class, 2);
    }

    public function test_each_expense_item_can_carry_its_own_category(): void
    {
        [, $token] = $this->zugang();
        $this->einreichen($token);
        $r = Eingangsrechnung::sole();
        $reise = Konto::where('nummer', '6000')->sole();
        $anlaesse = Konto::where('nummer', '6600')->sole();

        $this->put("/buchhaltung/rechnungen/{$r->id}", [
            'lieferant' => 'Lea Muster', 'betrag' => '154.80', 'rechnungsdatum' => '2026-05-20', 'text' => $r->text,
            'konto' => $reise->id, 'iban' => $r->iban, 'positionen_konten' => ['', (string) $anlaesse->id],
        ])->assertSessionHasNoErrors();

        $jahr = Geschaeftsjahr::sole();
        $this->assertSame(3480, app(Journal::class)->saldo($reise, $jahr));
        $this->assertSame(12000, app(Journal::class)->saldo($anlaesse, $jahr));
        $this->assertSame($anlaesse->id, $r->fresh()->positionen[1]['konto_id']);
    }

    public function test_a_blocked_or_renewed_link_no_longer_works(): void
    {
        [$z, $token] = $this->zugang();
        $this->post("/buchhaltung/spesen/{$z->id}/link");
        $this->get("/s/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->component('spesen/ungueltig'));
        $neu = $z->fresh()->token;
        $this->post("/buchhaltung/spesen/{$z->id}/beenden");
        $this->get("/s/{$neu}")->assertInertia(fn (AssertableInertia $p) => $p->component('spesen/ungueltig'));
        $this->einreichen($neu)->assertNotFound();
    }

    public function test_links_belong_to_their_organisation_and_only_cashier_or_admin_manage_them(): void
    {
        [$z] = $this->zugang();
        $leser = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser)->get('/buchhaltung/spesen')->assertForbidden();

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd)->post("/buchhaltung/spesen/{$z->id}/beenden")->assertNotFound();
        $this->assertTrue($z->fresh()->aktiv);
    }
}
