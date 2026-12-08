<?php

namespace Tests\Feature;

use App\Mail\BriefMail;
use App\Models\Beitragsrechnung;
use App\Models\Beitragszahlung;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Sendung;
use App\Models\User;
use App\Models\Vorlage;
use App\Services\Versand\Versand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class VersandTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->user->organisation->update(['iban' => 'CH9300762011623852957', 'strasse' => 'Dorfstrasse 12', 'plz' => '3000', 'ort' => 'Bern', 'email' => 'kasse@example.org']);
    }

    private function rechnung(array $kontakt = []): Beitragsrechnung
    {
        return Beitragsrechnung::factory()->create(['kontakt_id' => Kontakt::factory()->create(['strasse' => 'Gasse 1', 'plz' => '8000', 'ort' => 'Zürich', ...$kontakt])->id]);
    }

    public function test_invoices_go_by_mail_or_post_and_are_queued_only_once(): void
    {
        $mail = $this->rechnung(['email' => 'anna@example.org']);
        $post = $this->rechnung(['email' => null]);
        $this->rechnung(['email' => 'beat@example.org', 'keine_mail' => true]);

        $this->post('/beitraege/versenden', ['jahr' => 2026])->assertSessionHas('status', '3 Beitragsrechnungen vorbereitet: 1 per E-Mail, 2 per Post. Die Briefe druckst du unter «Versand».');
        $this->post('/beitraege/versenden', ['jahr' => 2026])->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Keine neuen'));

        $this->assertSame('email', Sendung::where('bezug_id', $mail->id)->value('kanal'));
        $this->assertSame('post', Sendung::where('bezug_id', $post->id)->value('kanal'));
        Mail::assertNothingSent();
    }

    public function test_sending_mails_the_letter_as_pdf_and_respects_the_hourly_limit(): void
    {
        $this->user->organisation->update(['mail_limit_stunde' => 2]);
        foreach (['a', 'b', 'c'] as $n) {
            $this->rechnung(['email' => "{$n}@example.org"]);
        }
        $this->post('/beitraege/versenden', ['jahr' => 2026]);

        $this->post('/versand/senden')->assertSessionHas('status', '2 E-Mails gesendet, 1 warten noch.');
        Mail::assertSent(BriefMail::class, 2);
        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('a@example.org')
            && $m->hasReplyTo('kasse@example.org')
            && str_contains($m->envelope()->subject, 'Mitgliederbeitrag')
            && count($m->attachments()) === 1);

        $this->post('/versand/senden')->assertSessionHas('fehler', fn ($s) => str_contains($s, 'Limit von 2 Mails'));
        $this->travel(61)->minutes();
        $this->post('/versand/senden');
        Mail::assertSent(BriefMail::class, 3);
        $this->assertSame(3, Sendung::where('status', 'gesendet')->count());
    }

    public function test_scheduled_command_sends_for_every_organisation(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        Organisation::setzeAktuelle(null);

        $this->artisan('versand:abarbeiten')->assertSuccessful();

        Mail::assertSent(BriefMail::class, 1);
        $this->get('/versand')->assertInertia(fn (AssertableInertia $p) => $p->component('versand/index')->where('cron_aktiv', true)->where('zahlen.mail', 0));
    }

    public function test_post_letters_are_printed_together_and_then_marked(): void
    {
        $this->rechnung(['email' => null]);
        $this->rechnung(['email' => null]);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);

        $pdf = $this->get('/versand/druck-pdf?'.http_build_query(['ids' => Sendung::pluck('id')->all()]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf->getContent()));

        $this->post('/versand/gedruckt', ['ids' => Sendung::pluck('id')->all()])->assertSessionHas('status', '2 Briefe als gedruckt markiert.');
        $this->assertSame(0, Sendung::postOffen()->count());
    }

    public function test_failed_mail_is_retried_three_times_then_can_go_by_post(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP nicht erreichbar'));

        foreach (range(1, 3) as $i) {
            $this->post('/versand/senden');
        }
        $s = Sendung::first();
        $this->assertSame(['fehler', 3, 'SMTP nicht erreichbar'], [$s->status, $s->versuche, $s->fehler]);

        $this->post("/versand/{$s->id}/post");
        $this->assertSame(['post', 'wartend'], [$s->fresh()->kanal, $s->fresh()->status]);
    }

    public function test_bounce_marks_address_and_queues_a_printed_letter(): void
    {
        $r = $this->rechnung(['email' => 'alt@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $this->post('/versand/senden');
        $s = Sendung::first();

        $this->post("/versand/{$s->id}/ruecklaeufer");

        $this->assertTrue($r->kontakt->fresh()->email_ungueltig);
        $this->assertSame('ruecklaeufer', $s->fresh()->status);
        $this->assertSame(1, Sendung::postOffen()->count());
        $this->assertDatabaseHas('protokoll', ['aktion' => 'Rückläufer']);
    }

    public function test_a_corrected_address_clears_the_mark_and_sends_bounced_letters_by_mail_again(): void
    {
        $r = $this->rechnung(['email' => 'alt@example.org', 'typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'land' => 'CH']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $this->post('/versand/senden');
        $this->post('/versand/'.Sendung::first()->id.'/ruecklaeufer');
        $k = $r->kontakt->fresh();

        // The form sends the stored mark along; a new address must clear it anyway.
        $this->put("/kontakte/{$k->id}", [...$k->only(Kontakt::FELDER), 'geburtsdatum' => null, 'email' => 'neu@example.org', 'email_ungueltig' => true])
            ->assertSessionHasNoErrors();

        $this->assertFalse($k->fresh()->email_ungueltig);
        $neu = Sendung::where('status', 'wartend')->sole();
        $this->assertSame('email', $neu->kanal);
        $this->assertSame(0, Sendung::postOffen()->count());

        $this->post('/versand/senden');
        Mail::assertSent(BriefMail::class, fn ($m) => $m->hasTo('neu@example.org'));
    }

    public function test_keeping_the_address_keeps_the_mark_and_the_printed_letter(): void
    {
        $r = $this->rechnung(['email' => 'alt@example.org', 'typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'land' => 'CH']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $this->post('/versand/senden');
        $this->post('/versand/'.Sendung::first()->id.'/ruecklaeufer');
        $k = $r->kontakt->fresh();

        $this->put("/kontakte/{$k->id}", [...$k->only(Kontakt::FELDER), 'geburtsdatum' => null, 'telefon' => '044 123 45 67'])->assertSessionHasNoErrors();

        $this->assertTrue($k->fresh()->email_ungueltig);
        $this->assertSame(1, Sendung::postOffen()->count());
    }

    private function sendeRechnung(): void
    {
        $this->rechnung(['email' => 'anna@example.org', 'typ' => 'person', 'vorname' => 'Anna', 'nachname' => 'Muster', 'land' => 'CH']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $this->post('/versand/senden');
    }

    public function test_the_mail_adds_the_built_in_sentence_before_the_signature(): void
    {
        $this->user->organisation->update(['name' => 'Musikverein Altstätten']);
        $this->sendeRechnung();

        Mail::assertSent(BriefMail::class, function (BriefMail $m) {
            $m->assertSeeInOrderInText(['Bitte überweise', 'Du kannst den QR-Code direkt in deiner Banking-App scannen.', $this->user->organisation->name]);
            // Without signers the mail ends with the name only, never with the organisation's data.
            $m->assertDontSeeInText('"iban"', false);

            return true;
        });
    }

    public function test_the_mail_sentence_follows_the_template_and_can_be_left_out(): void
    {
        $this->put('/vorlagen/beitragsrechnung', ['betreff' => 'Beitrag {jahr}', 'text' => "{anrede}\n\nIhr Beitrag beträgt CHF {betrag}.", 'mail_zusatz' => 'Sie finden die Rechnung für {jahr} im Anhang.'])
            ->assertSessionHasNoErrors();
        $this->sendeRechnung();
        Mail::assertSent(BriefMail::class, function (BriefMail $m) {
            $m->assertSeeInText('Sie finden die Rechnung für 2026 im Anhang.');
            $m->assertDontSeeInText('deiner Banking-App');

            return true;
        });

        Sendung::query()->delete();
        $this->put('/vorlagen/beitragsrechnung', ['betreff' => 'Beitrag {jahr}', 'text' => "{anrede}\n\nIhr Beitrag beträgt CHF {betrag}.", 'mail_zusatz' => ''])->assertSessionHasNoErrors();
        Mail::fake();
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $this->post('/versand/senden');
        Mail::assertSent(BriefMail::class, function (BriefMail $m) {
            $m->assertDontSeeInText('im Anhang');

            return true;
        });
    }

    public function test_templates_saved_before_the_mail_sentence_existed_keep_the_built_in_one(): void
    {
        Vorlage::create(['art' => 'beitragsrechnung', 'sprache' => 'de', 'betreff' => 'Beitrag {jahr}', 'text' => 'Eigener Text.']);

        $this->sendeRechnung();

        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => (bool) $m->assertSeeInText('Eigener Text.')->assertSeeInText('deiner Banking-App'));
    }

    public function test_reminders_are_queued_when_raised(): void
    {
        $r = $this->rechnung(['email' => 'a@example.org']);
        $r->update(['faellig_am' => '2026-01-01']);
        $this->travelTo('2026-02-15');

        $this->post('/beitraege/mahnen')->assertSessionHas('status', fn ($s) => str_starts_with($s, '1 Zahlungserinnerungen vorbereitet'));
        $this->assertSame(1, Sendung::where('art', 'mahnung')->count());
    }

    public function test_queue_stays_within_the_organisation(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $s = Sendung::first();

        $this->actingAs($this->fremderBenutzer());
        $this->get("/versand/{$s->id}")->assertNotFound();
        $this->post('/versand/senden');
        Mail::assertNothingSent();
    }

    public function test_scheduler_sends_in_the_same_process_without_proc_open(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        Organisation::setzeAktuelle(null);

        $this->artisan('schedule:run')->assertSuccessful();

        Mail::assertSent(BriefMail::class, 1);
    }

    public function test_consent_and_address_are_checked_again_when_sending(): void
    {
        $neu = $this->rechnung(['email' => 'alt@example.org']);
        $weg = $this->rechnung(['email' => 'nein@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $neu->kontakt->update(['email' => 'neu@example.org']);
        $weg->kontakt->update(['keine_mail' => true]);

        $this->post('/versand/senden');

        Mail::assertSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('neu@example.org'));
        Mail::assertNotSent(BriefMail::class, fn (BriefMail $m) => $m->hasTo('nein@example.org') || $m->hasTo('alt@example.org'));
        $this->assertSame('post', Sendung::where('bezug_id', $weg->id)->value('kanal'));
    }

    public function test_a_claimed_letter_is_not_sent_twice(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $s = Sendung::first();
        Sendung::whereKey($s->id)->update(['status' => 'sendet']);

        $this->assertFalse(app(Versand::class)->sende($s, $this->user->organisation));
        Mail::assertNothingSent();

        // A run that died mid-send is retried after 15 minutes.
        $this->travel(16)->minutes();
        $this->post('/versand/senden');
        Mail::assertSent(BriefMail::class, 1);
    }

    public function test_parallel_run_is_skipped_while_another_holds_the_lock(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $lock = Cache::lock('versand:organisation:'.$this->user->organisation_id, 600);
        $lock->get();

        $this->post('/versand/senden');
        Mail::assertNothingSent();
        $lock->release();
    }

    public function test_letters_that_became_unnecessary_are_neither_sent_nor_printed(): void
    {
        $mail = $this->rechnung(['email' => 'a@example.org']);
        $post = $this->rechnung(['email' => null]);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        foreach ([$mail, $post] as $r) {
            Beitragszahlung::create(['beitragsrechnung_id' => $r->id, 'betrag_rappen' => $r->betrag_rappen, 'datum' => '2026-03-01', 'herkunft' => 'manuell']);
            $r->aktualisiereStatus();
        }

        $this->post('/versand/senden');
        $this->get('/versand/druck-pdf?'.http_build_query(['ids' => Sendung::pluck('id')->all()]));

        Mail::assertNothingSent();
        $this->assertSame(['hinfaellig', 'hinfaellig'], Sendung::orderBy('id')->pluck('status')->all());
        $this->assertSame(0, Sendung::postOffen()->count());
    }

    public function test_print_comes_in_batches_and_marking_covers_only_the_batch(): void
    {
        foreach (range(1, 101) as $i) {
            $this->rechnung(['email' => null]);
        }
        $this->post('/beitraege/versenden', ['jahr' => 2026]);

        $this->get('/versand')->assertInertia(fn (AssertableInertia $p) => $p->has('druck_stapel', 2)->has('druck_stapel.0', 100)->has('druck_stapel.1', 1));
        $this->get('/versand/druck-pdf?'.http_build_query(['ids' => Sendung::pluck('id')->all()]))->assertSessionHasErrors('ids');
    }

    public function test_a_letter_that_keeps_crashing_the_run_stops_blocking_the_queue(): void
    {
        $this->rechnung(['email' => 'a@example.org']);
        $this->post('/beitraege/versenden', ['jahr' => 2026]);
        $s = Sendung::sole();

        foreach (range(1, Sendung::MAX_VERSUCHE) as $i) {
            Sendung::whereKey($s->id)->update(['status' => 'sendet', 'updated_at' => now()->subHour()]);
            app(Versand::class)->abarbeiten(0);
        }

        $this->assertSame(['fehler', Sendung::MAX_VERSUCHE], [$s->fresh()->status, $s->fresh()->versuche]);
    }
}
