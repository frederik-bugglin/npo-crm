<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Geschaeftsjahr;
use App\Models\Konto;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BelegTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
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

    private function pdf(string $name = 'rechnung.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function buchen(array $belege = []): Buchung
    {
        $aufwand = Konto::where('art', 'aufwand')->where('aktiv', true)->firstOrFail();
        $this->post('/buchhaltung/buchungen', [
            'art' => 'ausgabe', 'datum' => '2026-06-01', 'text' => 'Saalmiete', 'betrag' => '250',
            'soll' => $aufwand->id, 'haben' => Konto::mitRolle('bank')->id, 'belege' => $belege,
        ])->assertSessionHasNoErrors();

        return Buchung::latest('id')->firstOrFail();
    }

    public function test_receipts_are_stored_with_their_entry_and_proven_unchanged(): void
    {
        $b = $this->buchen([$this->pdf(), UploadedFile::fake()->image('quittung.jpg')]);

        $this->assertCount(2, $b->belege);
        $beleg = $b->belege->first();
        $this->assertSame('rechnung.pdf', $beleg->dateiname);
        $this->assertSame('application/pdf', $beleg->mime);
        Storage::disk('local')->assertExists($beleg->pfad);
        $this->assertTrue($beleg->unveraendert());
        $this->assertTrue(Protokoll::where('objekt_typ', 'Beleg')->where('objekt_id', $beleg->id)->where('aktion', 'erstellt')->exists());

        $this->get("/buchhaltung/buchungen/{$b->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->has('buchung.belege', 2)->where('buchung.belege.0.dateiname', 'rechnung.pdf')->where('buchung.belege.1.bild', true));

        $antwort = $this->get("/buchhaltung/belege/{$beleg->id}")->assertOk();
        $this->assertSame('application/pdf', $antwort->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $antwort->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $antwort->headers->get('X-Content-Type-Options'));
    }

    public function test_receipts_can_be_added_later_and_wrong_types_are_refused(): void
    {
        $b = $this->buchen();
        $this->post("/buchhaltung/buchungen/{$b->id}/belege", ['belege' => [$this->pdf('nachgereicht.pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(['nachgereicht.pdf'], $b->belege()->pluck('dateiname')->all());

        $this->post("/buchhaltung/buchungen/{$b->id}/belege", ['belege' => [UploadedFile::fake()->createWithContent('bild.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')]])
            ->assertSessionHasErrors('belege.0');
        $this->post("/buchhaltung/buchungen/{$b->id}/belege", ['belege' => [UploadedFile::fake()->create('gross.pdf', 11000, 'application/pdf')]])
            ->assertSessionHasErrors('belege.0');
        $this->assertSame(1, $b->belege()->count());
    }

    public function test_a_wrong_upload_can_be_removed_until_the_year_is_closed(): void
    {
        $b = $this->buchen([$this->pdf()]);
        $beleg = $b->belege->first();
        $this->delete("/buchhaltung/belege/{$beleg->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($beleg);
        Storage::disk('local')->assertMissing($beleg->pfad);

        $zweiter = Beleg::ablegen($this->pdf('zweiter.pdf'), $b);
        Geschaeftsjahr::query()->update(['abgeschlossen_am' => now()]);
        $this->delete("/buchhaltung/belege/{$zweiter->id}")->assertForbidden();
        $this->post("/buchhaltung/buchungen/{$b->id}/belege", ['belege' => [$this->pdf()]])->assertForbidden();
        $this->assertModelExists($zweiter);
    }

    public function test_read_only_users_and_auditors_open_receipts_other_organisations_do_not(): void
    {
        $beleg = $this->buchen([$this->pdf()])->belege->first();

        $leser = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Lesen]);
        $this->actingAs($leser)->get("/buchhaltung/belege/{$beleg->id}")->assertOk();
        $this->actingAs($leser)->delete("/buchhaltung/belege/{$beleg->id}")->assertForbidden();

        $revision = User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => Rolle::Revision, 'gueltig_bis' => '2026-12-31']);
        $this->actingAs($revision)->get("/buchhaltung/belege/{$beleg->id}")->assertOk();

        $fremd = User::factory()->create(['organisation_id' => Organisation::factory()->create()->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd)->get("/buchhaltung/belege/{$beleg->id}")->assertNotFound();
    }
}
