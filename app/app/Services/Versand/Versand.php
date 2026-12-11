<?php

namespace App\Services\Versand;

use App\Mail\BriefMail;
use App\Models\Beitragsrechnung;
use App\Models\Bescheinigung;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Sendung;
use App\Models\SitzungTeilnahme;
use App\Models\Verdankung;
use App\Services\Abstimmungen\Abstimmungen;
use App\Services\Beitraege\Beitragslauf;
use App\Services\Bescheinigungen\Bescheinigungslauf;
use App\Services\Dokument;
use App\Services\PdfSignatur;
use App\Services\Selbstpflege\Selbstpflege;
use App\Services\Sitzungen\Einladung;
use App\Services\Verdankungen\Verdankungen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Throwable;

/**
 * Outgoing letters: e-mail through a queue that respects the hosting limit per hour,
 * everything else as one PDF for printing.
 */
class Versand
{
    public function __construct(private Dokument $dokument, private Beitragslauf $beitragslauf, private Bescheinigungslauf $bescheinigungslauf) {}

    /**
     * Queues one letter per record. Records that already have this letter are skipped;
     * a reminder counts as new once its level was raised after the last one.
     *
     * @param  Collection<int, Beitragsrechnung|Bescheinigung|Verdankung|SitzungTeilnahme>  $bezuege
     * @return array{email: int, post: int, ohne: int}
     */
    public function vormerken(string $art, Collection $bezuege): array
    {
        $zahl = ['email' => 0, 'post' => 0, 'ohne' => 0];

        DB::transaction(function () use ($art, $bezuege, &$zahl) {
            foreach ($bezuege as $bezug) {
                $vorhanden = Sendung::where('art', $art)->where('bezug_typ', $bezug->getMorphClass())->where('bezug_id', $bezug->getKey())
                    ->when($art === 'mahnung' && $bezug->gemahnt_am, fn ($q) => $q->whereDate('created_at', '>=', $bezug->gemahnt_am))
                    ->exists();
                if ($vorhanden) {
                    continue;
                }
                $k = $bezug->kontakt;
                // A thank-you letter is optional: without a way to reach the donor it is left out.
                if ($art === 'dankesbrief' && ! $k->istErreichbar()) {
                    $zahl['ohne']++;

                    continue;
                }
                $zahl[$this->anlegen($art, $bezug, $k)]++;
            }
        });

        return $zahl;
    }

    /** Queues one letter to one contact and returns its channel. */
    public function anlegen(string $art, Model $bezug, Kontakt $k): string
    {
        $kanal = $k->istPerMailErreichbar() ? 'email' : 'post';
        Sendung::create([
            'kontakt_id' => $k->id,
            'art' => $art,
            'bezug_typ' => $bezug->getMorphClass(),
            'bezug_id' => $bezug->getKey(),
            'kanal' => $kanal,
            'status' => 'wartend',
            'email' => $kanal === 'email' ? $k->email : null,
        ]);

        return $kanal;
    }

    public function brief(Sendung $s, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $bezug = $s->bezug;

        return match ($s->art) {
            'beitragsrechnung', 'mahnung' => $this->beitragslauf->brief($bezug, $s->art, $o),
            'dankesbrief' => app(Verdankungen::class)->brief($bezug, $o),
            'spendenbescheinigung' => $this->bescheinigungslauf->brief($bezug, $o),
            'selbstpflege' => app(Selbstpflege::class)->brief($bezug, $o),
            'einladung' => app(Einladung::class)->brief($bezug, $o),
            'abstimmung' => app(Abstimmungen::class)->brief($bezug, $o),
            'rundschreiben' => app(Rundversand::class)->brief($bezug, collect([$s->kontakt]), $o),
        };
    }

    /**
     * Why a queued letter must not go out any more, or null. Payments, corrections and reversals
     * after queuing would otherwise send a reminder for nothing or a superseded receipt.
     */
    public function grundHinfaellig(Sendung $s): ?string
    {
        $b = $s->bezug;

        return match (true) {
            ! $b => 'Der zugehörige Beleg existiert nicht mehr.',
            $s->art === 'beitragsrechnung', $s->art === 'mahnung' => $b->offenRappen() === 0 ? 'Der Beitrag ist inzwischen bezahlt oder erlassen.' : null,
            $s->art === 'spendenbescheinigung' => $b->ersetzt_durch_id || $b->widerrufen_am ? 'Die Bescheinigung wurde ersetzt oder widerrufen.' : null,
            $s->art === 'dankesbrief' => $b->spenden()->gueltig()->doesntExist() ? 'Die verdankten Spenden wurden zurückgebucht.' : null,
            $s->art === 'einladung' => $b->sitzung->istVorbei() ? 'Die Sitzung hat bereits stattgefunden.' : null,
            $s->art === 'abstimmung' => match (true) {
                $b->abgestimmt_am !== null => 'Die Person hat bereits abgestimmt.',
                $b->abstimmung->status() === 'beendet' => 'Die Abstimmung ist beendet.',
                default => null,
            },
            default => null,
        };
    }

    private function alsHinfaelligMarkieren(Sendung $s, string $grund): void
    {
        $s->update(['status' => 'hinfaellig', 'fehler' => $grund]);
    }

    /** How many mails may still go out in the current hour. */
    public function kontingent(Organisation $o): int
    {
        $gesendet = Sendung::where('kanal', 'email')->where('gesendet_am', '>=', now()->subHour())->count();

        return max(0, $o->mail_limit_stunde - $gesendet);
    }

    /**
     * Sends waiting mails of the current organisation, within the hourly limit. Button and cron
     * may run at the same time; a lock per organisation keeps them from sending twice.
     */
    public function abarbeiten(?int $hoechstens = null): int
    {
        $o = Organisation::aktuelle();
        $lock = Cache::lock("versand:organisation:{$o->id}", 600);
        if (! $lock->get()) {
            return 0;
        }
        try {
            // A run that died mid-send leaves letters in "sendet". They count as a failed attempt,
            // so a letter that crashes PHP every time stops blocking the others.
            foreach (Sendung::where('status', 'sendet')->where('updated_at', '<', now()->subMinutes(15))->get() as $haengend) {
                $versuche = $haengend->versuche + 1;
                $haengend->update([
                    'versuche' => $versuche,
                    'status' => $versuche >= Sendung::MAX_VERSUCHE ? 'fehler' : 'wartend',
                    'fehler' => 'Der Versand dieses Briefs brach ab.',
                ]);
            }

            $anzahl = min($this->kontingent($o), $hoechstens ?? PHP_INT_MAX);
            $gesendet = 0;
            if ($anzahl > 0) {
                // Stays well within common PHP time limits; the rest goes out with the next run.
                $ende = microtime(true) + 40;
                foreach (Sendung::zuSenden()->with(['kontakt', 'bezug'])->orderBy('versuche')->orderBy('id')->limit($anzahl)->get() as $s) {
                    if (microtime(true) > $ende) {
                        break;
                    }
                    $gesendet += $this->sende($s, $o) ? 1 : 0;
                }
            }

            return $gesendet;
        } finally {
            $lock->release();
        }
    }

    public function sende(Sendung $s, Organisation $o): bool
    {
        // Claim the letter atomically, so a parallel run cannot send it as well.
        if (Sendung::whereKey($s->id)->where('status', 'wartend')->where('kanal', 'email')->update(['status' => 'sendet', 'updated_at' => now()]) !== 1) {
            return false;
        }
        $s->refresh();
        $k = $s->kontakt;
        // Consent and address may have changed since the letter was queued.
        if (! $k->istPerMailErreichbar()) {
            $s->update(['kanal' => 'post', 'status' => 'wartend', 'email' => null, 'fehler' => 'Kontakt ist nicht mehr per E-Mail erreichbar, deshalb per Post.']);

            return false;
        }
        $s->email = $k->email;
        if ($grund = $this->grundHinfaellig($s)) {
            $this->alsHinfaelligMarkieren($s, $grund);

            return false;
        }
        try {
            $brief = $this->dokument->mitUnterschriften($this->brief($s, $o), $o);
            $pdf = $this->dokument->brief($o, $brief);
            if (in_array($s->art, PdfSignatur::ARTEN, true)) {
                $pdf = app(PdfSignatur::class)->signiere($pdf, $o, $brief['betreff']);
            }
            Mail::to($s->email, $s->kontakt->anzeigename())->send(new BriefMail($o, $brief, $pdf, $s->art));
        } catch (RfcComplianceException) {
            // The address itself is invalid: remember it and print the letter instead.
            $s->kontakt->update(['email_ungueltig' => true]);
            $s->update(['kanal' => 'post', 'status' => 'wartend', 'fehler' => 'Ungültige E-Mail-Adresse, deshalb per Post.']);

            return false;
        } catch (Throwable $e) {
            $versuche = $s->versuche + 1;
            $s->update([
                'versuche' => $versuche,
                'fehler' => mb_substr($e->getMessage(), 0, 500),
                'status' => $versuche >= Sendung::MAX_VERSUCHE ? 'fehler' : 'wartend',
            ]);
            report($e);

            return false;
        }
        $s->update(['status' => 'gesendet', 'gesendet_am' => now(), 'fehler' => null]);
        $this->erledigt($s);

        return true;
    }

    /**
     * Letters for printing; outdated ones are set aside first, so they neither print nor count as printed.
     *
     * @param  Collection<int, Sendung>  $sendungen
     */
    public function postPdf(Collection $sendungen): ?string
    {
        $briefe = $this->postBriefe($sendungen);

        return $briefe ? $this->dokument->briefe(Organisation::aktuelle(), $briefe) : null;
    }

    /**
     * The letters for printing, one envelope after the other.
     *
     * @param  Collection<int, Sendung>  $sendungen
     */
    public function postBriefe(Collection $sendungen): array
    {
        $o = Organisation::aktuelle();
        $gueltig = $sendungen->filter(function (Sendung $s) {
            $grund = $this->grundHinfaellig($s);
            if ($grund) {
                $this->alsHinfaelligMarkieren($s, $grund);
            }

            return ! $grund;
        });

        return self::couverts($gueltig)->flatMap(fn (Collection $c) => $this->couvertBriefe($c, $o))->values()->all();
    }

    /**
     * Letters of the same kind to people of one household at one address share an envelope.
     * Groups keep the order of their first letter; letters of a group move up next to it.
     * Two different circular letters stay apart, each is one joint letter of its own.
     *
     * @param  Collection<int, Sendung>  $sendungen
     * @return Collection<int, Collection<int, Sendung>>
     */
    public static function couverts(Collection $sendungen): Collection
    {
        $art = fn (Sendung $s) => $s->art === 'rundschreiben' ? "{$s->art}-{$s->bezug_id}" : $s->art;

        return $sendungen->values()
            ->groupBy(fn (Sendung $s) => ($schluessel = $s->kontakt->couvertSchluessel()) ? $art($s).'|'.$schluessel : 'einzeln|'.$s->id)
            ->values()
            ->map(fn (Collection $c) => $c->values());
    }

    /**
     * The letters of one envelope: thank-you and circular letters are written once for everybody, other
     * letters stay personal (own payment part, own receipt) and only the first one shows the shared address.
     *
     * @param  Collection<int, Sendung>  $couvert
     */
    private function couvertBriefe(Collection $couvert, Organisation $o): array
    {
        if ($couvert->count() === 1) {
            return [$this->brief($couvert->first(), $o)];
        }
        $kontakte = $couvert->map(fn (Sendung $s) => $s->kontakt)->values();
        if ($couvert->first()->art === 'rundschreiben' && Rundversand::gemeinsam($couvert->first()->bezug, $kontakte, $o)) {
            return [app(Rundversand::class)->brief($couvert->first()->bezug, $kontakte, $o)];
        }
        if ($couvert->first()->art === 'dankesbrief' && Verdankungen::gemeinsamVerdankbar($kontakte, $o)) {
            return [app(Verdankungen::class)->haushaltsbrief($couvert->map(fn (Sendung $s) => $s->bezug)->values(), $o)];
        }
        $briefe = $couvert->map(fn (Sendung $s) => $this->brief($s, $o))->values()->all();
        $briefe[0]['empfaenger'] = Kontakt::gemeinsameAdresszeilen($kontakte, $o->land);

        return $briefe;
    }

    /** @param  Collection<int, Sendung>  $sendungen */
    public function alsGedrucktMarkieren(Collection $sendungen): void
    {
        DB::transaction(fn () => $sendungen->each(function (Sendung $s) {
            $s->update(['status' => 'gedruckt', 'gesendet_am' => now()]);
            $this->erledigt($s);
        }));
    }

    /** A sent mail bounced: mark the address and print the letter instead. */
    public function ruecklaeufer(Sendung $s): Sendung
    {
        return DB::transaction(function () use ($s) {
            $s->update(['status' => 'ruecklaeufer']);
            $s->kontakt->update(['email_ungueltig' => true]);
            Protokoll::schreibe('Rückläufer', $s->kontakt, ['email' => $s->email]);

            return Sendung::create([...$s->only(['kontakt_id', 'art', 'bezug_typ', 'bezug_id']), 'kanal' => 'post', 'status' => 'wartend', 'fehler' => 'E-Mail kam zurück, deshalb per Post.']);
        });
    }

    /**
     * A corrected address: letters that went to print or failed because of the old one go by mail again.
     * Letters set to post on purpose (no error noted) stay as they are.
     */
    public function nachEmailKorrektur(Kontakt $k): int
    {
        if (! $k->istPerMailErreichbar()) {
            return 0;
        }

        return Sendung::where('kontakt_id', $k->id)
            ->whereNotNull('fehler')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('kanal', 'post')->where('status', 'wartend'))
                ->orWhere(fn ($q) => $q->where('kanal', 'email')->where('status', 'fehler')))
            ->update(['kanal' => 'email', 'status' => 'wartend', 'email' => null, 'versuche' => 0, 'fehler' => null, 'updated_at' => now()]);
    }

    public function perPost(Sendung $s): void
    {
        $s->update(['kanal' => 'post', 'status' => 'wartend']);
    }

    public function erneut(Sendung $s): void
    {
        $s->update(['status' => 'wartend', 'versuche' => 0, 'fehler' => null]);
    }

    private function erledigt(Sendung $s): void
    {
        if ($s->art === 'dankesbrief') {
            app(Verdankungen::class)->versandt($s->bezug);
        }
    }
}
