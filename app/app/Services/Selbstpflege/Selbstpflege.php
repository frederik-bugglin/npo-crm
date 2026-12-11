<?php

namespace App\Services\Selbstpflege;

use App\Models\Kontakt;
use App\Models\Organisation;
use App\Models\Protokoll;
use App\Models\SelbstpflegeAnfrage;
use App\Models\SelbstpflegeRunde;
use App\Models\Spende;
use App\Models\Vorlage;
use App\Services\Versand\Versand;
use App\Support\StandardVorlagen;
use App\Support\Telefon;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Members check their own details through a personal link. What they send back is a suggestion:
 * nothing changes until the treasurer accepts it, so a forwarded mail cannot overwrite data.
 */
class Selbstpflege
{
    /** Fields a member may see and correct, by contact type. */
    public const FELDER = [
        'person' => ['anrede', 'titel', 'vorname', 'nachname'],
        'organisation' => ['firma'],
        'alle' => ['adresszusatz', 'strasse', 'postfach', 'plz', 'ort', 'land', 'email', 'telefon'],
    ];

    public const AUSWAHL = [
        'mitglieder' => 'Alle aktiven Mitglieder',
        'spender' => 'Spenderinnen und Spender der letzten zwei Jahre',
        'beide' => 'Mitglieder sowie Spenderinnen und Spender',
    ];

    // Without ambiguous characters (0/O, 1/I/L), so a code from a letter is easy to type.
    private const CODE_ZEICHEN = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function felder(Kontakt $k): array
    {
        return [...self::FELDER[$k->typ === 'organisation' ? 'organisation' : 'person'], ...self::FELDER['alle']];
    }

    /** Contacts of a selection, split into reachable, unreachable and those already asked in a running round. */
    public function empfaenger(string $auswahl): array
    {
        $mitglieder = fn ($q) => $q->whereHas('mitgliedschaften', fn ($m) => $m->where('beginn', '<=', today())
            ->where(fn ($e) => $e->whereNull('ende')->orWhere('ende', '>=', today())));
        $spender = fn ($q) => $q->whereIn('id', Spende::gueltig()->where('datum', '>=', today()->subYears(2))->select('kontakt_id'));

        $kontakte = Kontakt::query()
            ->when($auswahl === 'mitglieder', $mitglieder)
            ->when($auswahl === 'spender', $spender)
            ->when($auswahl === 'beide', fn ($q) => $q->where(fn ($w) => $w->where(fn ($a) => $mitglieder($a))->orWhere(fn ($b) => $spender($b))))
            ->get();

        $laufend = SelbstpflegeAnfrage::whereHas('runde', fn ($r) => $r->where('gueltig_bis', '>=', today()))->pluck('kontakt_id')->flip();
        [$schon, $kontakte] = $kontakte->partition(fn (Kontakt $k) => $laufend->has($k->id));
        [$erreichbar, $ohne] = $kontakte->partition(fn (Kontakt $k) => $k->istPerMailErreichbar() || $k->hatPostadresse());

        return ['erreichbar' => $erreichbar->values(), 'ohne' => $ohne->values(), 'laufend' => $schon->count()];
    }

    /**
     * Starts a round and queues one letter or mail per contact.
     *
     * @return array{runde: SelbstpflegeRunde, zahl: array{email: int, post: int, ohne: int}}
     */
    public function starten(Versand $versand, string $titel, string $frist, string $auswahl): array
    {
        $empfaenger = $this->empfaenger($auswahl);

        [$runde, $anfragen] = DB::transaction(function () use ($titel, $frist, $empfaenger) {
            $runde = SelbstpflegeRunde::create([
                'titel' => $titel,
                'frist' => $frist,
                // Late answers are still welcome for a month after the deadline.
                'gueltig_bis' => Carbon::parse($frist)->addDays(30),
                'user_id' => auth()->id(),
            ]);
            $anfragen = $empfaenger['erreichbar']->map(fn (Kontakt $k) => $this->anfrage($runde, $k)->setRelation('kontakt', $k));

            return [$runde, $anfragen];
        });

        $zahl = $versand->vormerken('selbstpflege', $anfragen);
        $zahl['ohne'] += $empfaenger['ohne']->count();
        Protokoll::schreibe('Selbstpflege-Runde gestartet', $runde, ['titel' => $titel, 'anzahl' => $anfragen->count()]);

        return ['runde' => $runde, 'zahl' => $zahl];
    }

    private function anfrage(SelbstpflegeRunde $runde, Kontakt $k): SelbstpflegeAnfrage
    {
        $token = Str::random(40);
        do {
            $code = collect(range(1, 8))->map(fn () => self::CODE_ZEICHEN[random_int(0, strlen(self::CODE_ZEICHEN) - 1)])->implode('');
        } while (SelbstpflegeAnfrage::withoutGlobalScopes()->where('code_hash', SelbstpflegeAnfrage::hash($code))->exists());

        return SelbstpflegeAnfrage::create([
            'runde_id' => $runde->id,
            'kontakt_id' => $k->id,
            'token' => $token,
            'token_hash' => SelbstpflegeAnfrage::hash($token),
            'code' => $code,
            'code_hash' => SelbstpflegeAnfrage::hash($code),
        ]);
    }

    /** Finds a request by link or letter code across all organisations and switches to its organisation. */
    public function finde(string $wert, string $art = 'token'): ?SelbstpflegeAnfrage
    {
        $wert = $art === 'code' ? preg_replace('/[^A-Za-z0-9]/', '', $wert) : $wert;
        $a = SelbstpflegeAnfrage::withoutGlobalScopes()->where($art.'_hash', SelbstpflegeAnfrage::hash($wert))->first();
        if ($a) {
            Organisation::setzeAktuelle($a->organisation);
        }

        return $a;
    }

    /** Stores what the member sent: only real differences, as [old, new] per field. */
    public function einreichen(SelbstpflegeAnfrage $a, array $werte, ?string $nachricht): void
    {
        $k = $a->kontakt;
        $aenderungen = [];
        foreach (self::felder($k) as $feld) {
            $alt = (string) ($k->{$feld} ?? '');
            $neu = trim((string) ($werte[$feld] ?? ''));
            if ($feld === 'email') {
                $neu = mb_strtolower($neu);
            }
            if ($feld === 'telefon') {
                $neu = (string) Telefon::normalisiere($neu);
            }
            if ($neu !== $alt) {
                $aenderungen[$feld] = [$alt, $neu];
            }
        }

        $a->update([
            'aenderungen' => $aenderungen ?: null,
            'nachricht' => filled($nachricht) ? $nachricht : null,
            'status' => $aenderungen || filled($nachricht) ? 'eingereicht' : 'bestaetigt',
            'eingereicht_am' => now(),
        ]);
    }

    /**
     * Fields whose value changed in the CRM since the member sent the suggestion.
     *
     * @return list<string>
     */
    public function konflikte(SelbstpflegeAnfrage $a): array
    {
        return collect($a->aenderungen ?? [])
            ->filter(fn ($w, $feld) => (string) ($a->kontakt->{$feld} ?? '') !== $w[0] && (string) ($a->kontakt->{$feld} ?? '') !== $w[1])
            ->keys()->all();
    }

    /** Applies the chosen fields (all if null) to the contact. */
    public function uebernehmen(SelbstpflegeAnfrage $a, ?array $felder = null): void
    {
        DB::transaction(function () use ($a, $felder) {
            $werte = collect($a->aenderungen ?? [])
                ->when($felder !== null, fn ($c) => $c->only($felder))
                ->map(fn ($w) => $w[1] === '' ? null : $w[1])->all();
            $k = $a->kontakt;
            if (array_key_exists('email', $werte)) {
                // A new address has not bounced yet.
                $werte['email_ungueltig'] = false;
            }
            if (array_intersect(array_keys($werte), ['strasse', 'postfach', 'plz', 'ort', 'land'])) {
                $werte['adresse_ungueltig'] = false;
            }
            $k->update($werte);
            if (array_key_exists('email', $werte)) {
                app(Versand::class)->nachEmailKorrektur($k);
            }
            $a->update(['status' => 'uebernommen', 'erledigt_am' => now(), 'erledigt_von' => auth()->id()]);
            Protokoll::schreibe('Selbstpflege übernommen', $k, ['felder' => array_keys($werte)]);
        });
    }

    public function ablehnen(SelbstpflegeAnfrage $a): void
    {
        $a->update(['status' => 'abgelehnt', 'erledigt_am' => now(), 'erledigt_von' => auth()->id()]);
        Protokoll::schreibe('Selbstpflege abgelehnt', $a->kontakt);
    }

    public function brief(SelbstpflegeAnfrage $a, ?Organisation $o = null): array
    {
        $o ??= Organisation::aktuelle();
        $k = $a->kontakt;
        $sprache = StandardVorlagen::sprache($k->sprache);
        $werte = [
            ...StandardVorlagen::organisationWerte($o),
            ...StandardVorlagen::kontaktWerte($k),
            'link' => $a->link(),
            'code' => trim(chunk_split($a->code, 4, ' ')),
            'frist' => $a->runde->frist->format('d.m.Y'),
        ];
        $vorlage = Vorlage::fuer('selbstpflege', $sprache, $k->anredeformFuer($o));
        $qr = (new PngWriter)->write(new QrCode(data: $a->link(), size: 300, margin: 0))->getDataUri();
        $absaetze = Vorlage::absaetze(Vorlage::fuelle($vorlage->text, $werte));
        // On paper the long link is replaced by a QR code and a short code; the mail keeps the link.
        $stelle = array_search($a->link(), $absaetze, true);
        $papier = $absaetze;
        if ($stelle !== false) {
            array_splice($papier, $stelle, 1);
        }

        return [
            'empfaenger' => $k->hatPostadresse() ? $k->adresszeilen($o->land) : [$k->anzeigename()],
            'betreff' => Vorlage::fuelle($vorlage->betreff, $werte),
            'art' => 'selbstpflege',
            'absaetze' => $papier,
            'mail_absaetze' => $absaetze,
            'mail_zusatz' => Vorlage::fuelle($vorlage->mailZusatz(), $werte),
            'zusatz_nach' => $stelle === false ? null : $stelle,
            'zusatz' => view('pdf.selbstpflege', ['qr' => $qr, 'code' => $werte['code'], 'sprache' => $sprache, 'adresse' => preg_replace('#^https?://#', '', url('/pruefen'))])->render(),
            'sprache' => $sprache,
        ];
    }

    /** @return Collection<int, array> per round: counts by status */
    public function runden(): Collection
    {
        return SelbstpflegeRunde::withCount([
            'anfragen',
            'anfragen as offen_count' => fn ($q) => $q->where('status', 'offen'),
            'anfragen as geoeffnet_count' => fn ($q) => $q->whereNotNull('geoeffnet_am'),
            'anfragen as bestaetigt_count' => fn ($q) => $q->where('status', 'bestaetigt'),
            'anfragen as eingereicht_count' => fn ($q) => $q->where('status', 'eingereicht'),
            'anfragen as erledigt_count' => fn ($q) => $q->whereIn('status', ['uebernommen', 'abgelehnt']),
        ])->latest()->get()->map(fn (SelbstpflegeRunde $r) => [
            'id' => $r->id,
            'titel' => $r->titel,
            'frist' => $r->frist->format('Y-m-d'),
            'gueltig_bis' => $r->gueltig_bis->format('Y-m-d'),
            'laeuft' => $r->laeuft(),
            'anzahl' => $r->anfragen_count,
            'geoeffnet' => $r->geoeffnet_count,
            'offen' => $r->offen_count,
            'bestaetigt' => $r->bestaetigt_count,
            'eingereicht' => $r->eingereicht_count,
            'erledigt' => $r->erledigt_count,
            'beispiel' => $r->anfragen()->value('id'),
        ]);
    }
}
