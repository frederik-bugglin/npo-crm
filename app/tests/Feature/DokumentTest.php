<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Vorlage;
use App\Services\Dokument;
use App\Services\QrRechnung;
use App\Support\Referenz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PdfA;
use Tests\TestCase;

class DokumentTest extends TestCase
{
    use PdfA, RefreshDatabase;

    private User $user;

    private Organisation $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->org = $this->user->organisation;
        $this->org->update(['name' => 'Musikverein Harmonie', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern', 'iban' => 'CH93 0076 2011 6238 5295 7']);
    }

    public function test_references_round_trip_for_creditor_and_qr_references(): void
    {
        $rf = Referenz::scor(Referenz::ZWECK_BEITRAG, 42, 7);
        $this->assertStringStartsWith('RF', $rf);
        $this->assertSame(['zweck' => 20, 'kontakt_id' => 42, 'beleg_id' => 7], Referenz::lies($rf));
        $this->assertSame(['zweck' => 20, 'kontakt_id' => 42, 'beleg_id' => 7], Referenz::lies(Referenz::formatiere($rf)));

        $qr = Referenz::qr(Referenz::ZWECK_SPENDE, 123456, 0);
        $this->assertSame(27, strlen($qr));
        $this->assertSame(['zweck' => 30, 'kontakt_id' => 123456, 'beleg_id' => 0], Referenz::lies($qr));

        // A typo in the reference must not be assigned to the wrong contact.
        $falsch = substr($qr, 0, 20).(($qr[20] + 1) % 10).substr($qr, 21);
        $this->assertNull(Referenz::lies($falsch));
        $this->assertNull(Referenz::lies('RF00'.substr($rf, 4)));
        $this->assertNull(Referenz::lies('Rechnung 2027'));
    }

    public function test_qr_iban_gets_a_qr_reference_and_normal_iban_a_creditor_reference(): void
    {
        $kontakt = Kontakt::factory()->create(['strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH']);
        $dienst = new QrRechnung;

        $normal = $dienst->erstelle($this->org, $kontakt, 8000, Referenz::ZWECK_BEITRAG);
        $this->assertSame('SCOR', $normal->getPaymentReference()->getType());
        $this->assertSame(80.0, $normal->getPaymentAmountInformation()->getAmount());

        $this->org->update(['qr_iban' => 'CH44 3199 9123 0008 8901 2']);
        $qr = $dienst->erstelle($this->org->fresh(), $kontakt, null, Referenz::ZWECK_SPENDE);
        $this->assertSame('QRR', $qr->getPaymentReference()->getType());
        $this->assertNull($qr->getPaymentAmountInformation()->getAmount());
        $this->assertSame($kontakt->id, Referenz::lies($qr->getPaymentReference()->getReference())['kontakt_id']);
    }

    public function test_payment_slip_pdf_is_created_for_a_contact(): void
    {
        $kontakt = Kontakt::factory()->create(['strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', 'land' => 'CH']);

        $antwort = $this->get("/kontakte/{$kontakt->id}/einzahlungsschein?zweck=spende");

        $antwort->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertArchivtauglich($antwort->getContent());
    }

    public function test_long_letters_continue_on_further_pages_and_the_payment_part_moves_with_them(): void
    {
        $dokument = app(Dokument::class);
        $seiten = fn (string $pdf) => preg_match_all('#/Type\s*/Page\b#', $pdf);
        $brief = fn (int $absaetze, bool $zahlteil) => $dokument->brief($this->org, [
            'empfaenger' => ['Anna Muster', 'Gasse 1', '3000 Bern'],
            'betreff' => 'Test',
            'absaetze' => array_fill(0, $absaetze, str_repeat('Ein Satz, der eine Zeile füllt. ', 6)),
            'zahlteil' => $zahlteil ? app(QrRechnung::class)->erstelle($this->org, Kontakt::factory()->create(['strasse' => 'Gasse 1', 'plz' => '3000', 'ort' => 'Bern']), 5000, Referenz::ZWECK_SPENDE, 0, null) : null,
        ]);

        $this->assertSame(1, $seiten($brief(3, true)));
        // Too long for the space above the payment part: the payment part goes to the bottom of a second page.
        $this->assertSame(2, $seiten($brief(12, true)));
        // Formerly cut off at the end of the page.
        $lang = $brief(40, false);
        $this->assertGreaterThanOrEqual(2, $seiten($lang));
        $this->assertArchivtauglich($lang);
    }

    public function test_payment_slip_explains_what_is_missing_without_account(): void
    {
        $this->org->update(['iban' => null]);
        $kontakt = Kontakt::factory()->create();

        $this->from("/kontakte/{$kontakt->id}/edit")->get("/kontakte/{$kontakt->id}/einzahlungsschein")
            ->assertRedirect("/kontakte/{$kontakt->id}/edit")->assertSessionHas('fehler');
    }

    public function test_organisation_details_are_saved_and_qr_iban_is_kept_apart(): void
    {
        $this->get('/organisation')->assertInertia(fn (AssertableInertia $p) => $p->component('organisation/edit')->where('bereit', true));

        $daten = ['name' => 'Harmonie', 'strasse' => 'Weg 2', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH', 'iban' => 'CH44 3199 9123 0008 8901 2'];
        $this->put('/organisation', $daten)->assertSessionHasErrors('iban');

        $this->put('/organisation', [...$daten, 'iban' => 'CH9300762011623852957', 'qr_iban' => 'CH44 3199 9123 0008 8901 2'])->assertSessionHasNoErrors();
        $this->assertSame('CH4431999123000889012', $this->org->fresh()->qr_iban);
        $this->assertDatabaseHas('protokoll', ['aktion' => 'geändert', 'objekt_typ' => 'Organisation', 'organisation_id' => $this->org->id]);
    }

    public function test_logo_and_truetype_font_are_stored_and_other_fonts_rejected(): void
    {
        Storage::fake('local');
        $basis = ['logo_position' => 'links', 'logo_breite' => 40, 'farbe' => '#204060', 'adressfeld' => 'rechts', 'rand' => 20];

        $this->post('/organisation/erscheinungsbild', [...$basis, 'schrift_text' => UploadedFile::fake()->createWithContent('schrift.woff', 'wOFF....')])
            ->assertSessionHasErrors('schrift_text');

        $this->post('/organisation/erscheinungsbild', [
            ...$basis,
            'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
            'schrift_text' => UploadedFile::fake()->createWithContent('schrift.ttf', "\x00\x01\x00\x00rest"),
            'schrift_text_fett' => UploadedFile::fake()->createWithContent('schrift-fett.ttf', "\x00\x01\x00\x00rest"),
        ])->assertSessionHasNoErrors();

        $design = $this->org->fresh()->design();
        $this->assertNotNull($design->datei('logo'));
        $this->assertNotNull($design->datei('schrift_text'));
        $this->assertNotNull($design->datei('schrift_text_fett'));
        $this->assertSame('#204060', $design->farbe);

        $this->post('/organisation/erscheinungsbild', [...$basis, 'entferne' => ['logo', 'schrift_text_fett']])->assertSessionHasNoErrors();
        $this->assertNull($this->org->fresh()->design()->datei('logo'));
        $this->assertNull($this->org->fresh()->design()->datei('schrift_text_fett'));
    }

    public function test_template_text_can_be_changed_previewed_and_reset(): void
    {
        $this->get('/vorlagen/beitragsrechnung')->assertInertia(fn (AssertableInertia $p) => $p->component('vorlagen/edit')->where('angepasst', false));

        $this->put('/vorlagen/beitragsrechnung', ['betreff' => 'Beitrag {jahr}', 'text' => "{anrede}\n\nBitte zahle CHF {betrag}."])->assertSessionHasNoErrors();
        $this->assertSame('Beitrag {jahr}', Vorlage::fuer('beitragsrechnung')->betreff);

        $pdf = $this->post('/vorlagen/beitragsrechnung/vorschau', ['betreff' => 'Beitrag {jahr}', 'text' => 'Hallo {vorname}']);
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->delete('/vorlagen/beitragsrechnung');
        $this->assertFalse(Vorlage::fuer('beitragsrechnung')->exists);
    }

    public function test_placeholders_are_filled_and_unknown_ones_stay_visible(): void
    {
        $this->assertSame('Hallo Anna, {unbekannt}', Vorlage::fuelle('Hallo {vorname}, {unbekannt}', ['vorname' => 'Anna']));
        $this->assertSame(['Erster Absatz', "Zweiter\nmit Umbruch"], Vorlage::absaetze("Erster Absatz\n\n  \nZweiter\nmit Umbruch"));
    }

    public function test_settings_are_for_administration_only_and_templates_stay_per_organisation(): void
    {
        $this->actingAs(User::factory()->create(['rolle' => Rolle::Kasse]));
        $this->get('/organisation')->assertForbidden();
        $this->get('/vorlagen')->assertForbidden();

        $fremd = $this->fremderBenutzer();
        Organisation::setzeAktuelle($fremd->organisation);
        Vorlage::create(['art' => 'mahnung', 'sprache' => 'de', 'betreff' => 'Fremd', 'text' => 'Fremd']);
        Organisation::setzeAktuelle(null);

        $this->actingAs($this->user);
        $this->assertFalse(Vorlage::fuer('mahnung')->exists);
    }
}
