<?php

namespace App\Services\Abstimmungen;

use App\Models\Abstimmung;
use App\Models\AbstimmungFrage;
use App\Models\AbstimmungStimme;
use App\Models\AbstimmungZugang;
use App\Models\Organisation;
use App\Models\SitzungTeilnahme;
use App\Models\Vorlage;
use App\Services\Sitzungen\Einladung;
use App\Services\Versand\Versand;
use App\Support\StandardVorlagen;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Votes by personal link. Everybody with a vote on the meeting's list gets a link; the ballot is
 * secret: the access only records that a person voted, the answers are stored without any reference.
 */
class Abstimmungen
{
    /**
     * Opens the vote: one personal link per person with a vote, queued as mail or letter.
     *
     * @return array{email: int, post: int, ohne: int}
     */
    public function starten(Abstimmung $a, Versand $versand): array
    {
        return DB::transaction(function () use ($a, $versand) {
            $teilnahmen = $a->sitzung->teilnahmen()->where('stimmberechtigt', true)->get();
            $zugaenge = $teilnahmen->map(function (SitzungTeilnahme $t) use ($a) {
                $token = Str::random(40);

                return AbstimmungZugang::create(['abstimmung_id' => $a->id, 'kontakt_id' => $t->kontakt_id, 'token' => $token, 'token_hash' => AbstimmungZugang::hash($token)]);
            });
            $a->update(['gestartet_am' => now()]);

            return $versand->vormerken('abstimmung', $zugaenge->load('kontakt'));
        });
    }

    /**
     * Stores one ballot. The access is claimed first, so a double click or a second tab cannot vote twice.
     *
     * @param  array<int, string>  $antworten  question id => ja | nein | enthaltung
     */
    public function abstimmen(AbstimmungZugang $z, array $antworten): bool
    {
        return DB::transaction(function () use ($z, $antworten) {
            if (AbstimmungZugang::whereKey($z->id)->whereNull('abgestimmt_am')->update(['abgestimmt_am' => now()]) !== 1) {
                return false;
            }
            // Shuffled, so not even the order of the rows within one ballot follows the questions.
            foreach (collect($z->abstimmung->fragen)->shuffle() as $f) {
                AbstimmungStimme::create(['frage_id' => $f->id, 'antwort' => $antworten[$f->id]]);
            }

            return true;
        });
    }

    /** @return array{abgestimmt: int, berechtigt: int} */
    public static function beteiligung(Abstimmung $a): array
    {
        return ['abgestimmt' => $a->zugaenge()->whereNotNull('abgestimmt_am')->count(), 'berechtigt' => $a->zugaenge()->count()];
    }

    /**
     * Result per question. Abstentions are shown but do not count: a question passes with more yes than no.
     *
     * @return list<array{text: string, ja: int, nein: int, enthaltung: int, angenommen: bool}>
     */
    public static function ergebnis(Abstimmung $a): array
    {
        return $a->fragen->map(function (AbstimmungFrage $f) {
            $zahl = $f->stimmen()->selectRaw('antwort, COUNT(*) AS n')->groupBy('antwort')->pluck('n', 'antwort');
            $ja = (int) ($zahl['ja'] ?? 0);
            $nein = (int) ($zahl['nein'] ?? 0);

            return ['text' => $f->text, 'ja' => $ja, 'nein' => $nein, 'enthaltung' => (int) ($zahl['enthaltung'] ?? 0), 'angenommen' => $ja > $nein];
        })->values()->all();
    }

    /** Letter or mail with the personal link; on paper also as QR code. */
    public function brief(AbstimmungZugang $z, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $a = $z->abstimmung;
        $k = $z->kontakt;
        $sprache = StandardVorlagen::sprache($k->sprache);
        $fragen = $a->fragen->values()->map(fn (AbstimmungFrage $f, int $i) => ($i + 1).'. '.$f->text)->implode("\n");
        $werte = [
            ...StandardVorlagen::organisationWerte($o),
            ...StandardVorlagen::kontaktWerte($k, $sprache),
            'abstimmung' => $a->titel,
            'sitzung' => $a->sitzung->titel,
            'frist' => Einladung::datum($a->frist, $sprache).', '.$a->frist->format('H:i'),
            'fragen' => $fragen,
            'link' => $z->link(),
        ];
        $vorlage = Vorlage::fuer('abstimmung', $sprache, $k->anredeformFuer($o));
        $qr = (new PngWriter)->write(new QrCode(data: $z->link(), size: 300, margin: 0))->getDataUri();
        $absaetze = Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte));
        // On paper the QR code stands right below the link.
        $stelle = collect($absaetze)->search(fn ($t) => str_contains($t, $z->link()));

        return [
            'empfaenger' => $k->hatPostadresse() ? $k->adresszeilen($o->land) : [$k->anzeigename()],
            'betreff' => Vorlage::fuelle($vorlage->betreff, $werte),
            'art' => 'abstimmung',
            'absaetze' => $absaetze,
            'mail_zusatz' => Vorlage::fuelle($vorlage->mailZusatz(), $werte),
            'zusatz_nach' => $stelle === false ? null : $stelle + 1,
            'zusatz' => '<p style="margin-top:4mm"><img src="'.$qr.'" alt="" style="width:30mm;height:30mm"></p>',
            'sprache' => $sprache,
        ];
    }
}
