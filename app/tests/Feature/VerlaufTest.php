<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Sendung;
use App\Models\User;
use App\Models\Verlaufseintrag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class VerlaufTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Kontakt $kontakt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->actingAs($this->admin);
        $this->kontakt = Kontakt::factory()->create(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster']);
    }

    protected function tearDown(): void
    {
        Organisation::setzeAktuelle(null);
        parent::tearDown();
    }

    private function benutzer(Rolle $rolle, string $name): User
    {
        return User::factory()->create(['organisation_id' => $this->admin->organisation_id, 'rolle' => $rolle, 'name' => $name]);
    }

    private function verlauf(): array
    {
        $verlauf = [];
        $this->get("/kontakte/{$this->kontakt->id}/edit")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$verlauf) {
            $verlauf = $p->toArray()['props']['verlauf'];
        });

        return $verlauf;
    }

    public function test_the_history_collects_letters_payments_changes_and_notes_newest_first(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/spenden", ['betrag' => '50', 'datum' => '2026-03-01', 'zahlungsart' => 'bar'])->assertSessionHasNoErrors();
        $spende = $this->kontakt->spenden()->sole();
        Sendung::create(['kontakt_id' => $this->kontakt->id, 'bezug_typ' => $spende->getMorphClass(), 'bezug_id' => $spende->id, 'art' => 'dankesbrief', 'kanal' => 'email', 'status' => 'gesendet', 'email' => 'a@example.org', 'gesendet_am' => '2026-03-05 10:00:00']);
        $this->put("/kontakte/{$this->kontakt->id}", [...$this->kontakt->only(Kontakt::FELDER), 'keine_post' => false, 'keine_mail' => false, 'email_ungueltig' => false, 'adresse_ungueltig' => false, 'telefon' => '044 123 45 67'])->assertSessionHasNoErrors();
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-03-10', 'art' => 'telefonat', 'text' => 'Fragt nach dem Jahresbericht.'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $verlauf = collect($this->verlauf());
        $gruppen = $verlauf->pluck('gruppe')->unique()->values()->all();
        foreach (['notizen', 'post', 'geld', 'aenderungen'] as $gruppe) {
            $this->assertContains($gruppe, $gruppen);
        }

        $notiz = $verlauf->firstWhere('gruppe', 'notizen');
        $this->assertSame('Telefonat', $notiz['titel']);
        $this->assertSame('Fragt nach dem Jahresbericht.', $notiz['eintrag']['text']);
        $this->assertTrue($notiz['eintrag']['darf_aendern']);
        $this->assertSame('Dankesbrief per E-Mail', $verlauf->firstWhere('gruppe', 'post')['titel']);
        $this->assertSame('Spende CHF 50.00', $verlauf->firstWhere('gruppe', 'geld')['titel']);
        $this->assertTrue($verlauf->contains(fn ($e) => $e['titel'] === 'Kontakt geändert' && str_contains((string) $e['detail'], 'Telefon') && str_contains((string) $e['detail'], 'von Admin')));

        // Newest first by date.
        $daten = $verlauf->pluck('datum')->all();
        $sortiert = $daten;
        rsort($sortiert);
        $this->assertSame($sortiert, $daten);
    }

    public function test_changes_of_removed_bank_accounts_still_show(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/bankverbindungen", ['iban' => 'CH93 0076 2011 6238 5295 7'])->assertSessionHasNoErrors();
        $bank = $this->kontakt->bankverbindungen()->sole();
        $this->delete("/bankverbindungen/{$bank->id}")->assertSessionHasNoErrors();

        $titel = collect($this->verlauf())->pluck('titel');
        $this->assertContains('Bankverbindung erstellt', $titel);
        $this->assertContains('Bankverbindung gelöscht', $titel);
    }

    public function test_only_the_author_or_the_administration_may_change_or_delete_and_reading_sees_everything(): void
    {
        $kasse = $this->benutzer(Rolle::Kasse, 'Kasse');
        $andereKasse = $this->benutzer(Rolle::Kasse, 'Andere');
        $lesen = $this->benutzer(Rolle::Lesen, 'Lesen');

        $this->actingAs($kasse)->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'treffen', 'text' => 'Kaffee'])->assertSessionHasNoErrors();
        $eintrag = Verlaufseintrag::sole();
        $this->assertSame($kasse->id, $eintrag->erfasst_von);

        $this->actingAs($andereKasse)->put("/verlauf/{$eintrag->id}", ['datum' => '2026-02-01', 'art' => 'treffen', 'text' => 'Anders'])->assertForbidden();
        $this->actingAs($andereKasse)->delete("/verlauf/{$eintrag->id}")->assertForbidden();
        $this->actingAs($lesen)->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'x'])->assertForbidden();
        $this->actingAs($lesen)->put("/verlauf/{$eintrag->id}", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'x'])->assertForbidden();

        $this->actingAs($lesen);
        $notiz = collect($this->verlauf())->firstWhere('gruppe', 'notizen');
        $this->assertSame('Kaffee', $notiz['eintrag']['text']);
        $this->assertFalse($notiz['eintrag']['darf_aendern']);

        $this->actingAs($kasse)->put("/verlauf/{$eintrag->id}", ['datum' => '2026-02-02', 'art' => 'treffen', 'text' => 'Kaffee und Kuchen'])->assertSessionHasNoErrors();
        $this->assertSame('Kaffee und Kuchen', $eintrag->fresh()->text);
        $this->assertTrue(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('aktion', 'geändert')->exists());

        $this->actingAs($this->admin)->delete("/verlauf/{$eintrag->id}")->assertSessionHas('status');
        $this->assertSame(0, Verlaufseintrag::count());
        $this->assertTrue(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('aktion', 'gelöscht')->exists());
    }

    public function test_an_attachment_is_stored_replaced_removed_and_served(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", [
            'datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Brief eingescannt',
            'anhang' => UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $eintrag = Verlaufseintrag::sole();
        $erster = $eintrag->anhang_pfad;
        Storage::disk('local')->assertExists($erster);
        $this->assertSame('brief.pdf', $eintrag->anhang_name);
        $this->assertSame(64, strlen($eintrag->anhang_sha256));

        $this->get("/verlauf/{$eintrag->id}/anhang")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->put("/verlauf/{$eintrag->id}", [
            'datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Brief eingescannt',
            'anhang' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertSessionHasNoErrors();
        $eintrag->refresh();
        Storage::disk('local')->assertMissing($erster);
        Storage::disk('local')->assertExists($eintrag->anhang_pfad);
        $this->assertSame('foto.jpg', $eintrag->anhang_name);

        $this->put("/verlauf/{$eintrag->id}", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Brief eingescannt', 'anhang_entfernen' => true])->assertSessionHasNoErrors();
        $zweiter = $eintrag->anhang_pfad;
        $this->assertNull($eintrag->fresh()->anhang_pfad);
        Storage::disk('local')->assertMissing($zweiter);

        $this->post("/kontakte/{$this->kontakt->id}/verlauf", [
            'datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Falsche Datei',
            'anhang' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
        ])->assertSessionHasErrors('anhang');
    }

    public function test_entries_of_another_organisation_are_out_of_reach(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", [
            'datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Intern',
            'anhang' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        ]);
        $eintrag = Verlaufseintrag::sole();

        $fremd = User::factory()->create(['organisation_id' => Organisation::create(['name' => 'Andere', 'land' => 'CH', 'waehrung' => 'CHF'])->id]);
        Organisation::setzeAktuelle(null);
        $this->actingAs($fremd);
        $this->get("/verlauf/{$eintrag->id}/anhang")->assertNotFound();
        $this->put("/verlauf/{$eintrag->id}", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'x'])->assertNotFound();
        $this->delete("/verlauf/{$eintrag->id}")->assertNotFound();
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'x'])->assertNotFound();
    }

    public function test_anonymising_removes_notes_and_files_and_blocks_new_ones(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", [
            'datum' => '2026-02-01', 'art' => 'telefonat', 'text' => 'Persönliches',
            'anhang' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        ]);
        $eintrag = Verlaufseintrag::sole();
        $pfad = $eintrag->anhang_pfad;

        $this->post("/kontakte/{$this->kontakt->id}/anonymisieren")->assertSessionHas('status');

        $this->assertSame(0, Verlaufseintrag::count());
        Storage::disk('local')->assertMissing($pfad);
        $this->assertFalse(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('objekt_id', $eintrag->id)->exists());
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'x'])->assertForbidden();
    }

    public function test_anonymising_also_clears_the_audit_trail_of_notes_deleted_earlier(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Heikles Detail']);
        $eintrag = Verlaufseintrag::sole();
        $this->put("/verlauf/{$eintrag->id}", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Noch heikler']);
        $this->delete("/verlauf/{$eintrag->id}");
        $this->assertTrue(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('objekt_id', $eintrag->id)->exists());

        $this->post("/kontakte/{$this->kontakt->id}/anonymisieren")->assertSessionHas('status');

        $this->assertFalse(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('objekt_id', $eintrag->id)->exists());
    }

    public function test_after_a_merge_anonymising_still_clears_notes_deleted_in_between(): void
    {
        $dublette = Kontakt::factory()->create(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster']);
        $this->post("/kontakte/{$dublette->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Heikles Detail']);
        $eintrag = Verlaufseintrag::sole();
        $this->post("/kontakte/{$this->kontakt->id}/zusammenfuehren/{$dublette->id}", ['wahl' => []])->assertRedirect();
        $this->delete("/verlauf/{$eintrag->id}")->assertSessionHas('status');

        $this->post("/kontakte/{$this->kontakt->id}/anonymisieren")->assertSessionHas('status');

        $this->assertFalse(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('objekt_id', $eintrag->id)->exists());
    }

    public function test_deleting_a_contact_removes_the_audit_entries_of_its_notes(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Heikles Detail']);
        $id = Verlaufseintrag::sole()->id;

        $this->delete("/kontakte/{$this->kontakt->id}")->assertRedirect('/kontakte');

        $this->assertFalse(Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('objekt_id', $id)->exists());
    }

    public function test_merging_moves_notes_and_deleting_a_contact_removes_them(): void
    {
        $dublette = Kontakt::factory()->create(['typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster']);
        $this->post("/kontakte/{$dublette->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Von der Dublette']);
        $this->post("/kontakte/{$this->kontakt->id}/zusammenfuehren/{$dublette->id}", ['wahl' => []])->assertRedirect();
        $this->assertSame($this->kontakt->id, Verlaufseintrag::sole()->kontakt_id);

        $this->post("/kontakte/{$this->kontakt->id}/verlauf", [
            'datum' => '2026-02-01', 'art' => 'notiz', 'text' => 'Mit Datei',
            'anhang' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
        ]);
        $pfad = Verlaufseintrag::whereNotNull('anhang_pfad')->sole()->anhang_pfad;
        $this->delete("/kontakte/{$this->kontakt->id}")->assertRedirect('/kontakte');
        $this->assertSame(0, Verlaufseintrag::count());
        Storage::disk('local')->assertMissing($pfad);
    }

    public function test_the_access_report_contains_the_notes(): void
    {
        $this->post("/kontakte/{$this->kontakt->id}/verlauf", ['datum' => '2026-02-01', 'art' => 'treffen', 'text' => 'Besuch an der GV']);

        $csv = (string) $this->get("/kontakte/{$this->kontakt->id}/auskunft.csv")->assertOk()->getContent();
        $this->assertStringContainsString('Verlauf: Notizen', $csv);
        $this->assertStringContainsString('Besuch an der GV', $csv);
    }
}
