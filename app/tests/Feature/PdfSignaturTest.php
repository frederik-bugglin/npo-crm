<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Mail\BriefMail;
use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\Protokoll;
use App\Models\Spende;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PdfSignaturTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-10');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['name' => 'Musikverein Bern', 'iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bescheinigung(string $email = 'anna@example.org'): Bescheinigung
    {
        $k = Kontakt::factory()->create(['email' => $email]);
        Spende::create(['kontakt_id' => $k->id, 'betrag_rappen' => 5000, 'datum' => '2026-04-01', 'zahlungsart' => 'bank', 'herkunft' => 'manuell', 'dank_status' => 'vorgeschlagen']);
        $this->post('/bescheinigungen/erstellen', ['jahr' => 2026]);

        return Bescheinigung::where('kontakt_id', $k->id)->firstOrFail();
    }

    /** Checks the PDF signature like a reader does: the signed byte ranges against the embedded PKCS#7. Returns the signer's name. */
    private function pruefeSignatur(string $pdf): ?string
    {
        if (! preg_match('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $m)) {
            return null;
        }
        [$a, $b, $c, $d] = array_map('intval', array_slice($m, 1));
        $this->assertSame([0, strlen($pdf)], [$a, $c + $d], 'Die Signatur deckt das ganze Dokument ab.');
        $hex = substr($pdf, $b + 1, $c - $b - 2);
        // The length comes from the DER header (30 82 + two bytes): trimming the zero padding would also cut a signature that ends in 00.
        $this->assertStringStartsWith('3082', $hex);
        $der = substr(hex2bin($hex), 0, 4 + hexdec(substr($hex, 4, 4)));

        $sig = tempnam(sys_get_temp_dir(), 'sig');
        $daten = tempnam(sys_get_temp_dir(), 'dat');
        $signer = tempnam(sys_get_temp_dir(), 'crt');
        file_put_contents($sig, $der);
        file_put_contents($daten, substr($pdf, $a, $b).substr($pdf, $c, $d));
        try {
            // NOVERIFY skips the trust chain (self-signed), the digest over the signed bytes is still checked.
            $ok = openssl_cms_verify($daten, OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED | OPENSSL_CMS_NOVERIFY, $signer, [], null, null, null, $sig, OPENSSL_ENCODING_DER);

            return $ok ? (openssl_x509_parse((string) file_get_contents($signer))['subject']['CN'] ?? '') : null;
        } finally {
            @unlink($sig);
            @unlink($daten);
            @unlink($signer);
        }
    }

    public function test_without_certificate_receipts_stay_unsigned(): void
    {
        $b = $this->bescheinigung();

        $pdf = $this->get("/bescheinigungen/{$b->id}/pdf")->assertOk()->getContent();

        $this->assertStringNotContainsString('/ByteRange', $pdf);
    }

    public function test_created_certificate_signs_single_receipts_and_a_change_breaks_the_signature(): void
    {
        $this->post('/organisation/signatur/erzeugen')->assertSessionHasNoErrors();
        $b = $this->bescheinigung();

        $pdf = $this->get("/bescheinigungen/{$b->id}/pdf")->assertOk()->getContent();

        $this->assertSame('Musikverein Bern', $this->pruefeSignatur($pdf));
        // Any change inside the signed bytes, e.g. in the page content, must break it.
        $stelle = strpos($pdf, 'stream') + 20;
        $geaendert = substr_replace($pdf, $pdf[$stelle] === 'x' ? 'y' : 'x', $stelle, 1);
        $this->assertNull($this->pruefeSignatur($geaendert));
    }

    public function test_a_print_run_with_several_receipts_is_not_signed(): void
    {
        $this->post('/organisation/signatur/erzeugen');
        $this->bescheinigung('anna@example.org');
        $this->bescheinigung('beat@example.org');

        $pdf = $this->get('/bescheinigungen/pdf?jahr=2026')->assertOk()->getContent();

        $this->assertStringNotContainsString('/ByteRange', $pdf);
    }

    public function test_the_mailed_receipt_is_signed(): void
    {
        Mail::fake();
        $this->post('/organisation/signatur/erzeugen');
        $this->bescheinigung();
        $this->post('/bescheinigungen/versenden', ['jahr' => 2026]);

        $this->post('/versand/senden');

        Mail::assertSent(BriefMail::class, function (BriefMail $m) {
            $pdf = $m->attachments()[0]->attachWith(fn () => null, fn ($daten) => $daten());

            return $this->pruefeSignatur($pdf) === 'Musikverein Bern';
        });
    }

    public function test_uploaded_certificate_needs_the_right_password_and_is_used(): void
    {
        // @: openssl may warn that it cannot save its random seed; irrelevant for the test.
        $schluessel = @openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $ca = @openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $caCert = @openssl_csr_sign(@openssl_csr_new(['commonName' => 'Test CA'], $ca), null, $ca, 30);
        $cert = @openssl_csr_sign(@openssl_csr_new(['commonName' => 'Musikverein Bern (gekauft)'], $schluessel), $caCert, $ca, 365);
        @openssl_pkcs12_export($cert, $p12, $schluessel, 'geheim');
        $datei = fn () => UploadedFile::fake()->createWithContent('verein.p12', $p12);

        $this->post('/organisation/signatur/hochladen', ['zertifikat' => $datei(), 'passwort' => 'falsch'])->assertSessionHasErrors('zertifikat');
        $this->assertNull($this->user->organisation->fresh()->signatur);

        $this->post('/organisation/signatur/hochladen', ['zertifikat' => $datei(), 'passwort' => 'geheim'])->assertSessionHasNoErrors();
        $this->get('/organisation')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('signatur.name', 'Musikverein Bern (gekauft)')
            ->where('signatur.aussteller', 'Test CA')
            ->where('signatur.selbst', false));

        $b = $this->bescheinigung();
        $this->assertSame('Musikverein Bern (gekauft)', $this->pruefeSignatur($this->get("/bescheinigungen/{$b->id}/pdf")->getContent()));
    }

    public function test_the_private_key_stays_encrypted_out_of_the_log_and_the_page(): void
    {
        $this->post('/organisation/signatur/erzeugen');

        $roh = DB::table('organisationen')->where('id', $this->user->organisation_id)->value('signatur');
        $this->assertStringNotContainsString('PRIVATE KEY', $roh);
        $this->assertStringNotContainsString('PRIVATE KEY', Protokoll::all()->toJson());
        $this->assertStringContainsString('Zertifikat erzeugt', Protokoll::all()->toJson());
        $this->get('/organisation')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('signatur.selbst', true)
            ->where('signatur.abgelaufen', false)
            ->missing('organisation.signatur'));
        $this->assertStringNotContainsString('PRIVATE KEY', $this->get('/organisation')->getContent());

        $this->delete('/organisation/signatur')->assertSessionHasNoErrors();
        $this->assertNull($this->user->organisation->fresh()->signatur);
    }

    public function test_only_the_administration_manages_the_certificate(): void
    {
        $kasse = User::factory()->create(['organisation_id' => $this->user->organisation_id, 'rolle' => Rolle::Kasse]);

        $this->actingAs($kasse)->post('/organisation/signatur/erzeugen')->assertForbidden();
        $this->actingAs($kasse)->delete('/organisation/signatur')->assertForbidden();
        $this->assertNull($this->user->organisation->fresh()->signatur);
    }
}
