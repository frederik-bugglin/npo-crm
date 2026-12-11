<?php

namespace App\Services\Zahlungen;

use App\Models\Bankbuchung;
use App\Models\Beitragsrechnung;
use App\Models\Kontakt;
use App\Support\KontaktVorschlag;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Contacts that may be behind a payment nobody could be matched to for certain, best first, each with
 * the reasons. Only ever a proposal: a person picks one, nothing is booked from here.
 */
class KontaktKandidaten
{
    private const HOECHSTENS = 5;

    /** A last name, an address, or a similar name backed by something else. */
    private const MINDESTENS = 40;

    /** Words that say nothing about who it is. */
    private const FUELLWOERTER = ['und', 'von', 'van', 'der', 'die', 'das', 'den', 'des', 'del', 'della', 'fuer', 'im', 'in', 'de', 'la', 'le', 'et', 'ag', 'gmbh', 'sa', 'sarl', 'kg', 'ev', 'herr', 'frau'];

    /** Kinds of organisation: two foundations have nothing else in common. */
    private const GATTUNG = ['stiftung', 'verein', 'verband', 'genossenschaft', 'gesellschaft', 'gemeinde', 'kirchgemeinde', 'fondation', 'association', 'fondazione', 'associazione', 'commune', 'comune'];

    /** @return list<array{id: int, name: string, adresse: string, gruende: list<string>}> */
    public function fuer(Bankbuchung $b): array
    {
        $namen = self::woerter($b->gegenpartei_name);
        $mitteilung = self::woerter($b->mitteilung);
        $angaben = KontaktVorschlag::ausBuchung($b);
        $strasse = self::strasse($angaben['strasse'] ?? null);
        $plz = $angaben['plz'] ?? null;

        $treffer = Kontakt::whereNull('anonymisiert_am')->get(['id', 'typ', 'vorname', 'nachname', 'firma', 'strasse', 'plz', 'ort'])
            ->map(fn (Kontakt $k) => ['kontakt' => $k, ...$this->bewerte($k, $namen, $mitteilung, $strasse, $plz)])
            ->filter(fn (array $t) => $t['punkte'] >= self::MINDESTENS);

        // An open fee of exactly this amount supports a match, but never makes one.
        $offen = Beitragsrechnung::offen()->whereIn('kontakt_id', $treffer->pluck('kontakt.id'))->get()
            ->filter(fn (Beitragsrechnung $r) => $r->offenRappen() === $b->betrag_rappen)->pluck('kontakt_id')->flip();

        return $treffer
            ->map(fn (array $t) => $offen->has($t['kontakt']->id)
                ? [...$t, 'punkte' => $t['punkte'] + 15, 'gruende' => [...$t['gruende'], 'offener Beitrag in gleicher Höhe']]
                : $t)
            ->sortBy([['punkte', 'desc'], fn (array $x, array $y) => $x['kontakt']->listenname() <=> $y['kontakt']->listenname()])
            ->take(self::HOECHSTENS)
            ->map(fn (array $t) => [
                'id' => $t['kontakt']->id,
                'name' => $t['kontakt']->anzeigename(),
                'adresse' => implode(', ', array_filter([$t['kontakt']->strasse, trim("{$t['kontakt']->plz} {$t['kontakt']->ort}")])),
                'gruende' => $t['gruende'],
            ])->values()->all();
    }

    /** @return array{punkte: int, gruende: list<string>} */
    private function bewerte(Kontakt $k, Collection $namen, Collection $mitteilung, ?string $strasse, ?string $plz): array
    {
        [$punkte, $grund] = $k->istOrganisation() ? $this->organisation($k, $namen) : $this->person($k, $namen);
        $gruende = $grund ? [$grund] : [];

        // Parents paying for a child, or a company paying for someone: the name stands in the message.
        $eigene = $k->istOrganisation() ? self::woerter($k->firma) : self::woerter("{$k->vorname} {$k->nachname}");
        if ($eigene->count() > 1 && $eigene->diff($mitteilung)->isEmpty()) {
            $punkte += 50;
            $gruende[] = 'Name in der Mitteilung';
        }
        if ($plz !== null && $k->plz === $plz) {
            $gleich = $strasse !== null && self::strasse($k->strasse) === $strasse;
            $punkte += $gleich ? 40 : 10;
            $gruende[] = $gleich ? 'gleiche Adresse' : 'gleiche PLZ';
        }

        return ['punkte' => $punkte, 'gruende' => $gruende];
    }

    /** @return array{0: int, 1: ?string} */
    private function person(Kontakt $k, Collection $namen): array
    {
        $vorname = self::woerter($k->vorname)->intersect($namen)->isNotEmpty();
        $nachnamen = self::woerter($k->nachname);
        if ($nachnamen->intersect($namen)->isNotEmpty()) {
            return $vorname ? [70, 'gleicher Name'] : [40, 'gleicher Nachname'];
        }
        // Typing errors and spellings such as Meier and Meyer; short names would match by chance.
        $aehnlich = $nachnamen->contains(fn (string $n) => strlen($n) >= 5 && $namen->contains(fn (string $w) => levenshtein($n, $w) === 1));

        return match (true) {
            $aehnlich && $vorname => [55, 'ähnlicher Name'],
            $aehnlich => [30, 'ähnlicher Nachname'],
            default => [0, null],
        };
    }

    /** @return array{0: int, 1: ?string} */
    private function organisation(Kontakt $k, Collection $namen): array
    {
        $woerter = self::woerter($k->firma);
        if ($woerter->isEmpty()) {
            return [0, null];
        }
        $gemeinsam = $woerter->intersect($namen);
        $anteil = $gemeinsam->count() / max($woerter->count(), $namen->count());

        return match (true) {
            $anteil === 1 => [70, 'gleicher Name'],
            $anteil >= 0.5 && $gemeinsam->diff(self::GATTUNG)->isNotEmpty() => [45, 'ähnlicher Name'],
            default => [0, null],
        };
    }

    /** Words for comparing: lower case, Müller like MUELLER, Léa like Lea. */
    private static function woerter(?string $text): Collection
    {
        return collect(preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii((string) $text, 'de'))))
            ->filter(fn (string $w) => strlen($w) > 1 && ! in_array($w, self::FUELLWOERTER, true))->unique()->values();
    }

    /** «Seestrasse 4», «Seestr. 4» and «Seestraße 4» are the same. */
    private static function strasse(?string $text): ?string
    {
        $s = preg_replace(['/strasse|str\./', '/[^a-z0-9]+/'], ['str', ''], Str::lower(Str::ascii((string) $text, 'de')));

        return $s === '' ? null : $s;
    }
}
