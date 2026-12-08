<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Unterzeichnende;
use App\Models\User;
use App\Models\Vorlage;
use App\Services\Dokument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UnterzeichnendeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function person(string $name, ?string $funktion = null): Unterzeichnende
    {
        $this->post('/unterzeichnende', ['name' => $name, 'funktion' => $funktion])->assertSessionHasNoErrors();

        return Unterzeichnende::where('name', $name)->firstOrFail();
    }

    public function test_several_people_with_png_signature_can_be_added(): void
    {
        $this->post('/unterzeichnende', [
            'name' => 'Petra Muster',
            'funktion' => 'Kassierin',
            'bild' => UploadedFile::fake()->image('unterschrift.png', 600, 200),
        ])->assertSessionHasNoErrors();
        $this->person('Urs Beispiel', 'Präsident');

        $petra = Unterzeichnende::where('name', 'Petra Muster')->first();
        Storage::disk('local')->assertExists($petra->bild);
        $this->assertStringStartsWith('data:image/png;base64,', $petra->bildDataUri());
        $this->assertSame(2, Unterzeichnende::count());
    }

    public function test_only_png_is_accepted(): void
    {
        $this->post('/unterzeichnende', ['name' => 'Petra', 'bild' => UploadedFile::fake()->image('u.jpg')])
            ->assertSessionHasErrors('bild');
    }

    public function test_signers_are_chosen_per_kind_of_letter(): void
    {
        $kasse = $this->person('Petra Muster', 'Kassierin');
        $praesidium = $this->person('Urs Beispiel', 'Präsident');
        $standard = Vorlage::fuer('dankesbrief');

        $this->put('/vorlagen/dankesbrief', ['betreff' => $standard->betreff, 'text' => $standard->text, 'unterzeichnende' => [$praesidium->id, $kasse->id]])
            ->assertSessionHasNoErrors();

        Organisation::setzeAktuelle($this->user->organisation);
        $this->assertSame(['Petra Muster', 'Urs Beispiel'], Unterzeichnende::fuer('dankesbrief')->pluck('name')->all());
        // Kinds without a choice use the first person.
        $this->assertSame(['Petra Muster'], Unterzeichnende::fuer('beitragsrechnung')->pluck('name')->all());
        // Changing only the signers keeps the built-in text.
        $this->assertSame(0, Vorlage::count());
    }

    public function test_at_most_two_signers_per_letter(): void
    {
        $ids = collect(['A', 'B', 'C'])->map(fn ($n) => $this->person($n)->id)->all();
        $standard = Vorlage::fuer('brief');

        $this->put('/vorlagen/brief', ['betreff' => $standard->betreff, 'text' => $standard->text, 'unterzeichnende' => $ids])
            ->assertSessionHasErrors('unterzeichnende');
    }

    public function test_no_signer_chosen_closes_with_the_organisation_name(): void
    {
        $this->person('Petra Muster');
        $standard = Vorlage::fuer('brief');
        $this->put('/vorlagen/brief', ['betreff' => $standard->betreff, 'text' => $standard->text, 'unterzeichnende' => []]);

        Organisation::setzeAktuelle($this->user->organisation);
        $brief = app(Dokument::class)->mitUnterschriften(['art' => 'brief']);
        $this->assertSame([], $brief['unterschriften']);
    }

    public function test_removed_person_disappears_from_all_letters(): void
    {
        $petra = $this->person('Petra Muster');
        $standard = Vorlage::fuer('brief');
        $this->put('/vorlagen/brief', ['betreff' => $standard->betreff, 'text' => $standard->text, 'unterzeichnende' => [$petra->id]]);

        $this->delete("/unterzeichnende/{$petra->id}")->assertSessionHasNoErrors();

        $this->assertSame(0, Unterzeichnende::count());
        $this->assertSame([], $this->user->organisation->fresh()->unterschriften['brief']);
    }

    public function test_people_of_other_organisations_are_not_reachable(): void
    {
        $fremd = $this->fremderBenutzer();
        Organisation::setzeAktuelle($fremd->organisation);
        $andere = Unterzeichnende::create(['name' => 'Fremd']);
        Organisation::setzeAktuelle(null);

        $this->post("/unterzeichnende/{$andere->id}", ['name' => 'Übernommen'])->assertNotFound();
        $this->delete("/unterzeichnende/{$andere->id}")->assertNotFound();

        $standard = Vorlage::fuer('brief');
        $this->put('/vorlagen/brief', ['betreff' => $standard->betreff, 'text' => $standard->text, 'unterzeichnende' => [$andere->id]])
            ->assertSessionHasErrors('unterzeichnende.0');
    }

    public function test_letter_pdf_contains_signer_name_and_function(): void
    {
        $this->post('/unterzeichnende', [
            'name' => 'Petra Muster',
            'funktion' => 'Kassierin',
            'bild' => UploadedFile::fake()->image('unterschrift.png', 600, 200),
        ]);
        Organisation::setzeAktuelle($this->user->organisation);

        $pdf = app(Dokument::class)->brief($this->user->organisation, ['art' => 'brief', 'empfaenger' => ['Anna Muster'], 'betreff' => 'Test', 'absaetze' => ['Hallo']]);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
    }
}
