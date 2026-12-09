<?php

namespace App\Services\Verdankungen;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Sendung;
use App\Models\Spende;
use App\Models\Verdankung;
use App\Models\Vorlage;
use App\Services\Versand\Versand;
use App\Support\Betrag;
use App\Support\StandardVorlagen;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Thanking donors: all open donations of a person are thanked together, by letter or in person.
 * Small totals can be skipped, large ones are left to the board to thank personally.
 */
class Verdankungen
{
    public const GRUPPEN = [
        'brief' => 'Dankesbrief',
        'persoenlich' => 'Persönlich verdanken',
        'klein' => 'Unter dem Mindestbetrag',
        'unerreichbar' => 'Weder Adresse noch E-Mail',
    ];

    /** Donations still waiting for a thank-you. */
    public function offeneSpenden()
    {
        return Spende::gueltig()->where('dank_status', 'vorgeschlagen')->whereNull('verdankung_id');
    }

    /**
     * Open donations per donor, with the suggested way to thank.
     *
     * @return Collection<int, array{kontakt: Kontakt, spenden: Collection, betrag_rappen: int, gruppe: string, erste: bool}>
     */
    public function offen(?Organisation $o = null, ?array $kontaktIds = null): Collection
    {
        $o ??= Organisation::aktuelle();
        $spenden = $this->offeneSpenden()->when($kontaktIds !== null, fn ($q) => $q->whereIn('kontakt_id', $kontaktIds))
            ->with('kontakt')->orderBy('datum')->orderBy('id')->get();
        // Donors who were thanked before: their open donations are not their first.
        $frueher = Spende::gueltig()->whereIn('kontakt_id', $spenden->pluck('kontakt_id')->unique())
            ->where(fn ($q) => $q->where('dank_status', '!=', 'vorgeschlagen')->orWhereNotNull('verdankung_id'))
            ->distinct()->pluck('kontakt_id')->flip();

        return $spenden->groupBy('kontakt_id')->map(function (Collection $liste) use ($o, $frueher) {
            $k = $liste->first()->kontakt;
            $betrag = (int) $liste->sum('betrag_rappen');

            return [
                'kontakt' => $k,
                'spenden' => $liste->values(),
                'betrag_rappen' => $betrag,
                'gruppe' => $this->gruppe($k, $betrag, $o),
                'erste' => ! $frueher->has($k->id),
            ];
        })->sortBy(fn ($z) => $z['kontakt']->listenname())->values();
    }

    private function gruppe(Kontakt $k, int $betrag, Organisation $o): string
    {
        return match (true) {
            $o->dank_persoenlich_ab_rappen !== null && $betrag >= $o->dank_persoenlich_ab_rappen => 'persoenlich',
            $betrag < $o->dank_ab_rappen => 'klein',
            ! $this->erreichbar($k) => 'unerreichbar',
            default => 'brief',
        };
    }

    private function erreichbar(Kontakt $k): bool
    {
        return $k->istPerMailErreichbar() || (! $k->keine_post && $k->hatPostadresse());
    }

    /**
     * Queues one thank-you letter per donor. Without ids: everyone in the letter group;
     * with ids: those donors, also if they would be thanked in person.
     *
     * @return array{email: int, post: int, ohne: int}
     */
    public function briefeVorbereiten(Versand $versand, ?array $kontaktIds = null): array
    {
        // Only donors a letter can reach; others keep their donations open for a personal thank-you.
        $offen = $this->offen(null, $kontaktIds)
            ->filter(fn ($z) => ($kontaktIds !== null || $z['gruppe'] === 'brief') && $this->erreichbar($z['kontakt']));
        $ohne = $kontaktIds === null ? 0 : count($kontaktIds) - $offen->count();

        $zahl = DB::transaction(fn () => $versand->vormerken('dankesbrief', $offen->map(fn ($z) => $this->erfasse($z, 'brief'))->values()));
        $zahl['ohne'] += max(0, $ohne);

        return $zahl;
    }

    /** Records a personal thank-you (call, visit, handwritten card) for all open donations of a donor. */
    public function persoenlichVerdankt(Kontakt $k, ?string $notiz): ?Verdankung
    {
        $z = $this->offen(null, [$k->id])->first();

        return $z ? DB::transaction(fn () => $this->erfasse($z, 'persoenlich', $notiz)) : null;
    }

    /** Marks the open donations of these donors as not needing a thank-you. */
    public function keinDank(array $kontaktIds): int
    {
        return $this->offeneSpenden()->whereIn('kontakt_id', $kontaktIds)->update(['dank_status' => 'nicht_noetig']);
    }

    private function erfasse(array $z, string $art, ?string $notiz = null): Verdankung
    {
        $v = Verdankung::create([
            'kontakt_id' => $z['kontakt']->id,
            'art' => $art,
            'betrag_rappen' => $z['betrag_rappen'],
            'notiz' => $notiz,
            'user_id' => auth()->id(),
        ]);
        Spende::whereIn('id', $z['spenden']->pluck('id'))->update([
            'verdankung_id' => $v->id,
            // A letter counts as sent once it went out; a personal thank-you is done right away.
            'dank_status' => $art === 'persoenlich' ? 'persoenlich' : 'vorgeschlagen',
        ]);
        $v->setRelation('kontakt', $z['kontakt'])->setRelation('spenden', $z['spenden']);

        return $v;
    }

    /** Called when the letter was sent or printed. */
    public function versandt(Verdankung $v): void
    {
        $v->spenden()->update(['dank_status' => 'verschickt']);
    }

    /** Letter for a thank-you; also works for an unsaved one (preview). */
    public function brief(Verdankung $v, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $k = $v->kontakt;
        $spenden = $v->spenden;
        $sprache = StandardVorlagen::sprache($k->sprache);
        $mehrere = $spenden->count() > 1;
        $werte = [
            ...StandardVorlagen::organisationWerte($o),
            ...StandardVorlagen::kontaktWerte($k),
            'betrag' => Betrag::formatiere($v->betrag_rappen),
            'spendendatum' => $spenden->last()->datum->format('d.m.Y'),
            'anzahl' => (string) $spenden->count(),
            'spenden_text' => __('brief.spenden_text.'.$k->anredeformFuer($o).'.'.($mehrere ? 'mehrere' : 'eine'), [
                'anzahl' => $spenden->count(),
                'betrag' => Betrag::mitWaehrung($v->betrag_rappen),
                'datum' => $spenden->first()->datum->format('d.m.Y'),
            ], $sprache),
        ];
        $vorlage = Vorlage::fuer('dankesbrief', $sprache, $k->anredeformFuer($o));
        $absaetze = Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte));
        $stelle = array_search('{zuwendungen}', $absaetze, true);
        if ($stelle !== false) {
            array_splice($absaetze, $stelle, 1);
        }
        $brief = [
            'empfaenger' => $k->hatPostadresse() ? $k->adresszeilen($o->land) : [$k->anzeigename()],
            'betreff' => Vorlage::fuelle($vorlage->betreff, $werte),
            'art' => 'dankesbrief',
            'absaetze' => $absaetze,
            'mail_zusatz' => Vorlage::fuelle($vorlage->mailZusatz(), $werte),
            'sprache' => $sprache,
        ];
        // A single donation is named in the text; several get a list.
        if ($mehrere) {
            $brief['zusatz'] = view('pdf.zuwendungen', [
                'positionen' => $spenden->map(fn (Spende $s) => ['datum' => $s->datum->format('Y-m-d'), 'betrag_rappen' => $s->betrag_rappen, 'art' => 'Spende', 'zweck' => $s->zweck])->all(),
                'total' => $v->betrag_rappen,
                'totalText' => __('brief.total', [], $sprache),
                'sprache' => $sprache,
            ])->render();
            $brief['zusatz_nach'] = $stelle === false ? null : $stelle;
        }

        return $brief;
    }

    /** Unsaved thank-you for the preview of open donations. */
    public function entwurf(Kontakt $k): ?Verdankung
    {
        $z = $this->offen(null, [$k->id])->first();
        if (! $z) {
            return null;
        }
        $v = new Verdankung(['kontakt_id' => $k->id, 'art' => 'brief', 'betrag_rappen' => $z['betrag_rappen']]);

        return $v->setRelation('kontakt', $k)->setRelation('spenden', $z['spenden']);
    }

    /** Letters already queued but not yet sent, so the page can say so. */
    public function wartend(): int
    {
        return Sendung::where('art', 'dankesbrief')->whereIn('status', ['wartend', 'sendet', 'fehler'])->count();
    }
}
