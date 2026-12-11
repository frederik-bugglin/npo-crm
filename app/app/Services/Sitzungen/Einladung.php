<?php

namespace App\Services\Sitzungen;

use App\Models\Kontakt;
use App\Models\Mitgliedschaft;
use App\Models\Organisation;
use App\Models\Sitzung;
use App\Models\SitzungTeilnahme;
use App\Models\Traktandum;
use App\Models\Vorlage;
use App\Services\Versand\Versand;
use App\Support\StandardVorlagen;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Who is invited to a meeting, and the invitation letter that goes out through the regular mail queue. */
class Einladung
{
    /** Adds everybody with a membership active on the day of the meeting. Returns how many were added. */
    public function mitgliederHinzufuegen(Sitzung $s): int
    {
        $ids = Mitgliedschaft::aktivAm($s->beginn)->distinct()->pluck('kontakt_id');

        return $this->hinzufuegen($s, $ids->all());
    }

    /** @param  array<int>  $kontaktIds */
    public function hinzufuegen(Sitzung $s, array $kontaktIds, bool $anwesend = false): int
    {
        // Ids from other organisations drop out through the tenant scope.
        $neu = Kontakt::whereIn('id', $kontaktIds)->whereNull('anonymisiert_am')
            ->whereNotIn('id', $s->teilnahmen()->select('kontakt_id'))->pluck('id');

        $stimme = $this->stimmberechtigte($s, $neu->all());
        DB::transaction(fn () => $neu->each(fn ($id) => SitzungTeilnahme::create([
            'sitzung_id' => $s->id, 'kontakt_id' => $id, 'stimmberechtigt' => isset($stimme[$id]), 'anwesend' => $anwesend,
        ])));

        return $neu->count();
    }

    /**
     * Who of these contacts may vote: a membership with a vote, active on the day of the meeting.
     *
     * @param  array<int>  $kontaktIds
     * @return array<int, true>
     */
    public function stimmberechtigte(Sitzung $s, array $kontaktIds): array
    {
        return Mitgliedschaft::aktivAm($s->beginn)->whereIn('kontakt_id', $kontaktIds)
            ->whereHas('typ', fn ($q) => $q->where('stimmrecht', true))
            ->pluck('kontakt_id')->mapWithKeys(fn ($id) => [$id => true])->all();
    }

    /**
     * Counts for the chair: present, present with a vote, and the majorities among them.
     *
     * @return array{anwesend: int, stimmen: int, mehr: int, zweidrittel: int}
     */
    public static function praesenz(Sitzung $s): array
    {
        $anwesend = $s->teilnahmen()->where('anwesend', true)->count();
        $stimmen = $s->teilnahmen()->where('anwesend', true)->where('stimmberechtigt', true)->count();

        return [
            'anwesend' => $anwesend,
            'stimmen' => $stimmen,
            // Absolute majority: more than half of the votes present.
            'mehr' => intdiv($stimmen, 2) + 1,
            'zweidrittel' => (int) ceil($stimmen * 2 / 3),
        ];
    }

    /**
     * Queues the invitation for everybody not yet invited. People added later get theirs with the next call.
     *
     * @return array{email: int, post: int, ohne: int}
     */
    public function vorbereiten(Sitzung $s, Versand $versand): array
    {
        return DB::transaction(function () use ($s, $versand) {
            $zahl = $versand->vormerken('einladung', $s->teilnahmen()->with('kontakt')->get());
            if ($zahl['email'] + $zahl['post'] > 0) {
                $s->update(['eingeladen_am' => now()]);
            }

            return $zahl;
        });
    }

    /** Invitation letter; also works for an unsaved participation (preview). */
    public function brief(SitzungTeilnahme $t, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $s = $t->sitzung;
        $k = $t->kontakt;
        $sprache = StandardVorlagen::sprache($k?->sprache);
        $werte = [
            ...StandardVorlagen::organisationWerte($o),
            ...StandardVorlagen::kontaktWerte($k, $sprache),
            ...self::sitzungWerte($s, $sprache),
        ];
        $vorlage = Vorlage::fuer('einladung', $sprache, $k ? $k->anredeformFuer($o) : 'du');
        $anhaenge = $s->anhaenge;

        return [
            'empfaenger' => $k?->hatPostadresse() ? $k->adresszeilen($o->land) : [$k?->anzeigename() ?? ''],
            'betreff' => Vorlage::fuelle($vorlage->betreff, $werte),
            'art' => 'einladung',
            'absaetze' => Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte)),
            // The sentence about attachments only makes sense when there are some.
            'mail_zusatz' => $anhaenge->isEmpty() ? '' : Vorlage::fuelle($vorlage->mailZusatz(), $werte),
            'anhaenge' => $anhaenge->map(fn ($a) => ['pfad' => $a->pfad, 'dateiname' => $a->dateiname, 'mime' => $a->mime])->all(),
            'sprache' => $sprache,
        ];
    }

    /** Placeholder values of the meeting; the agenda becomes one numbered paragraph per item. */
    public static function sitzungWerte(Sitzung $s, string $sprache = 'de'): array
    {
        $traktanden = $s->traktanden->values()->map(fn (Traktandum $t, int $i) => ($i + 1).'. '.$t->titel.(filled($t->beschreibung) ? "\n".trim($t->beschreibung) : ''));

        return [
            'sitzung' => $s->titel,
            'sitzungsdatum' => self::datum($s->beginn, $sprache),
            'zeit' => $s->beginn->format('H:i'),
            'ort' => (string) $s->ort,
            'traktanden' => $traktanden->implode("\n\n"),
            'hinweis' => trim((string) $s->hinweis),
        ];
    }

    public static function datum(CarbonInterface $tag, string $sprache = 'de'): string
    {
        return $tag->copy()->locale($sprache)->isoFormat($sprache === 'de' ? 'dddd, D. MMMM YYYY' : 'dddd D MMMM YYYY');
    }
}
