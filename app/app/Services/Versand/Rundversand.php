<?php

namespace App\Services\Versand;

use App\Models\Kategorie;
use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\Rundschreiben;
use App\Models\Vorlage;
use App\Support\StandardVorlagen;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Circular letters and invitations: one text to a chosen group. Everyone gets it personally by e-mail
 * or by post; people of one household at one address share a printed letter.
 */
class Rundversand
{
    /** @return array<string, string> groups to choose from */
    public static function auswahlen(): array
    {
        return ['mitglieder' => 'Alle aktiven Mitglieder',
            ...Kategorie::orderBy('name')->get()->mapWithKeys(fn (Kategorie $k) => ["kategorie:{$k->id}" => "Kategorie {$k->name}"])->all()];
    }

    /** @return Collection<int, Kontakt> everyone in the group, reachable or not */
    public function empfaenger(string $auswahl): Collection
    {
        $kategorie = str_starts_with($auswahl, 'kategorie:') ? (int) substr($auswahl, 10) : null;

        return Kontakt::whereNull('anonymisiert_am')
            ->when($kategorie !== null, fn ($q) => $q->whereHas('kategorien', fn ($k) => $k->where('kategorien.id', $kategorie)),
                fn ($q) => $q->whereHas('mitgliedschaften', fn ($m) => $m->aktivAm(today())))
            ->orderBy('nachname')->orderBy('vorname')->orderBy('id')->get();
    }

    /**
     * Who gets the text and how, shown before sending.
     *
     * @return array{email: int, post: int, couverts: int, ohne: array, sprachen: array<string, int>}
     */
    public function uebersicht(string $auswahl): array
    {
        [$erreichbar, $ohne] = $this->empfaenger($auswahl)->partition(fn (Kontakt $k) => $k->istErreichbar());
        [$mail, $post] = $erreichbar->partition(fn (Kontakt $k) => $k->istPerMailErreichbar());

        return [
            'email' => $mail->count(),
            'post' => $post->count(),
            'couverts' => $post->map(fn (Kontakt $k) => $k->couvertSchluessel() ?? "einzeln|{$k->id}")->unique()->count(),
            'ohne' => $ohne->map(fn (Kontakt $k) => ['id' => $k->id, 'name' => $k->listenname()])->values()->all(),
            'sprachen' => $erreichbar->countBy(fn (Kontakt $k) => StandardVorlagen::sprache($k->sprache))->all(),
        ];
    }

    /**
     * Gaps that must be filled before sending: the bracketed blanks of the template and unknown placeholders.
     *
     * @return list<string>
     */
    public function luecken(Rundschreiben $r): array
    {
        return collect($r->texte())->flatMap(function (array $t, string $sprache) {
            $vorlagen = collect(['du', 'sie'])->map(fn (string $form) => Vorlage::fuer('rundschreiben', $sprache, $form)->text)->implode("\n");
            preg_match_all('/\[[^\[\]\n]+\]/u', $vorlagen, $leer);
            $text = "{$t['betreff']}\n{$t['text']}";
            preg_match_all('/\{([a-z_]+)\}/', $text, $platzhalter);

            return [
                ...array_filter(array_unique($leer[0]), fn (string $l) => str_contains($text, $l)),
                ...collect($platzhalter[1])->diff([...array_keys(StandardVorlagen::PLATZHALTER_ALLGEMEIN), 'unterschrift'])->map(fn (string $p) => "{{$p}}"),
            ];
        })->unique()->values()->all();
    }

    /**
     * Queues the text for everyone who can be reached, once: a second click finds it already sent.
     *
     * @return array{email: int, post: int, ohne: int}|null null if it was sent before
     */
    public function versenden(Rundschreiben $r, Versand $versand): ?array
    {
        return DB::transaction(function () use ($r, $versand) {
            if (Rundschreiben::whereKey($r->id)->whereNull('versendet_am')->update(['versendet_am' => now(), 'user_id' => auth()->id()]) !== 1) {
                return null;
            }
            $zahl = ['email' => 0, 'post' => 0, 'ohne' => 0];
            foreach ($this->empfaenger($r->auswahl) as $k) {
                $zahl[$k->istErreichbar() ? $versand->anlegen('rundschreiben', $r, $k) : 'ohne']++;
            }
            Protokoll::schreibe('Rundschreiben versendet', $r, ['an' => $r->auswahl_name, ...$zahl]);

            return $zahl;
        });
    }

    /** Whether these people can share one letter: same text language and same form of address. */
    public static function gemeinsam(Rundschreiben $r, Collection $kontakte, Organisation $o): bool
    {
        return $kontakte->map(fn (Kontakt $k) => $r->spracheFuer($k).'|'.$k->anredeformFuer($o))->unique()->count() === 1;
    }

    /** @param  Collection<int, Kontakt>  $kontakte one person, or several who share a letter */
    public function brief(Rundschreiben $r, Collection $kontakte, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $k = $kontakte->first();
        $sprache = $r->spracheFuer($k);
        $werte = $kontakte->count() > 1 ? StandardVorlagen::haushaltWerte($kontakte, $sprache) : StandardVorlagen::kontaktWerte($k, $sprache);
        // One text goes to everybody, so the greeting follows the person (du or Sie), whichever placeholder is used.
        $anrede = $k->anredeformFuer($o) === 'sie' ? $werte['anrede'] : $werte['anrede_du'];
        $werte = [...$werte, ...StandardVorlagen::organisationWerte($o), 'anrede' => $anrede, 'anrede_du' => $anrede];
        $text = $r->texte()[$sprache];

        return [
            'empfaenger' => match (true) {
                $kontakte->count() > 1 => Kontakt::gemeinsameAdresszeilen($kontakte, $o->land),
                $k->hatPostadresse() => $k->adresszeilen($o->land),
                default => [$k->anzeigename()],
            },
            'betreff' => Vorlage::fuelle($text['betreff'], $werte),
            'art' => 'rundschreiben',
            'absaetze' => Vorlage::absaetze(Vorlage::fuelle($text['text'], $werte)),
            'sprache' => $sprache,
        ];
    }

    /** One example letter per written language, to the first person who gets it; sample data if there is none. */
    public function beispiele(Rundschreiben $r, Organisation $o): array
    {
        $empfaenger = $this->empfaenger($r->auswahl);

        return collect($r->texte())->keys()->map(function (string $sprache) use ($r, $o, $empfaenger) {
            $k = $empfaenger->first(fn (Kontakt $k) => $r->spracheFuer($k) === $sprache)
                ?? new Kontakt(['typ' => 'person', 'anrede' => 'frau', 'vorname' => 'Anna', 'nachname' => 'Muster', 'strasse' => 'Musterweg 1', 'plz' => '3000', 'ort' => 'Bern', 'land' => 'CH', 'sprache' => $sprache]);

            return $this->brief($r, collect([$k]), $o);
        })->all();
    }
}
