<?php

namespace App\Http\Controllers;

use App\Models\Beitragsrechnung;
use App\Models\Organisation;
use App\Models\Sendung;
use App\Services\Dokument;
use App\Services\Verdankungen\Verdankungen;
use App\Services\Versand\Versand;
use App\Support\PdfTeile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class VersandController extends Controller
{
    public function __construct(private Versand $versand) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $art = array_key_exists((string) $request->query('art'), Sendung::ARTEN) ? $request->query('art') : '';
        $proSeite = in_array((int) $request->query('pro_seite'), [10, 25, 50], true) ? (int) $request->query('pro_seite') : 25;
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $sendungen = Sendung::query()
            ->when($status === 'druck', fn ($q) => $q->postOffen())
            ->when($status === 'mail', fn ($q) => $q->zuSenden())
            ->when(in_array($status, ['gesendet', 'fehler', 'gedruckt', 'ruecklaeufer', 'hinfaellig'], true), fn ($q) => $q->where('status', $status))
            ->when($art, fn ($q) => $q->where('art', $art))
            ->when(filled($request->query('q')), fn ($q) => $q->whereHas('kontakt', fn ($k) => $k->suche($request->query('q'))))
            ->with('kontakt')
            ->orderBy('id', $dir)
            ->paginate($proSeite)
            ->withQueryString()
            ->through(fn (Sendung $s) => [
                'id' => $s->id,
                'name' => $s->kontakt->listenname(),
                'art' => Sendung::ARTEN[$s->art],
                'kanal' => $s->kanal === 'email' ? 'E-Mail' : 'Post',
                'status' => $s->status,
                'status_text' => $s->statusText(),
                'datum' => ($s->gesendet_am ?? $s->created_at)->format('Y-m-d'),
                'fehler' => $s->fehler,
            ]);

        $o = Organisation::aktuelle();
        $letzterLauf = Cache::get('versand:letzter_lauf');

        return Inertia::render('versand/index', [
            'sendungen' => $sendungen,
            'filter' => ['q' => $request->query('q', ''), 'status' => $status, 'art' => $art, 'sort' => 'datum', 'dir' => $dir, 'pro_seite' => $proSeite],
            'optionen' => [
                'status' => ['mail' => 'Mail wartet', 'druck' => 'Druck offen', 'gesendet' => 'Gesendet', 'gedruckt' => 'Gedruckt', 'fehler' => 'Fehlgeschlagen', 'ruecklaeufer' => 'Unzustellbar', 'hinfaellig' => 'Nicht mehr nötig'],
                'arten' => Sendung::ARTEN,
            ],
            'zahlen' => [
                'mail' => Sendung::zuSenden()->count(),
                'druck' => Sendung::postOffen()->count(),
                'fehler' => Sendung::where('status', 'fehler')->count(),
                'dank_offen' => app(Verdankungen::class)->offeneSpenden()->count(),
            ],
            // Printing goes in batches; each batch PDF holds exactly the letters it later marks as printed.
            // A household's envelope never splits across two batches.
            'druck_stapel' => PdfTeile::stapel(Versand::couverts($this->druckReihenfolge())->map(fn (Collection $c) => $c->pluck('id')->all())),
            'limit' => $o->mail_limit_stunde,
            'kontingent' => $this->versand->kontingent($o),
            // Without a recent cron run, mails only go out through the button.
            'cron_aktiv' => $letzterLauf && Carbon::parse($letzterLauf)->gt(now()->subMinutes(10)),
        ]);
    }

    public function show(Sendung $sendung): Response
    {
        $sendung->load('kontakt');

        return Inertia::render('versand/show', [
            'sendung' => [
                'id' => $sendung->id,
                'art' => Sendung::ARTEN[$sendung->art],
                'kanal' => $sendung->kanal,
                'status' => $sendung->status,
                'status_text' => $sendung->statusText(),
                'email' => $sendung->email,
                'versuche' => $sendung->versuche,
                'fehler' => $sendung->fehler,
                'erstellt' => $sendung->created_at->format('Y-m-d'),
                'gesendet_am' => $sendung->gesendet_am?->format('Y-m-d H:i'),
                'kontakt' => ['id' => $sendung->kontakt_id, 'name' => $sendung->kontakt->anzeigename()],
                'beleg' => match ($sendung->art) {
                    'beitragsrechnung', 'mahnung' => "/beitraege/{$sendung->bezug_id}",
                    'rundschreiben' => "/rundschreiben/{$sendung->bezug_id}",
                    default => "/kontakte/{$sendung->kontakt_id}/edit",
                },
            ],
        ]);
    }

    public function vorschau(Sendung $sendung): HttpResponse
    {
        abort_unless($sendung->bezug && ($sendung->art !== 'dankesbrief' || $sendung->bezug->spenden()->exists()), 404);

        return response(app(Dokument::class)->brief(Organisation::aktuelle(), $this->versand->brief($sendung)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="sendung-'.$sendung->id.'.pdf"',
        ]);
    }

    /** Sends a first batch right away, so the treasurer sees feedback without waiting for the cron job. */
    public function senden(): RedirectResponse
    {
        $vorher = Sendung::zuSenden()->count();
        $gesendet = $this->versand->abarbeiten(20);
        $rest = Sendung::zuSenden()->count();

        if ($gesendet === 0 && $vorher > 0 && $this->versand->kontingent(Organisation::aktuelle()) === 0) {
            return back()->with('fehler', 'Das Limit von '.Organisation::aktuelle()->mail_limit_stunde.' Mails pro Stunde ist erreicht. Der Rest geht in der nächsten Stunde raus.');
        }

        return back()->with($gesendet > 0 ? 'status' : 'fehler', $gesendet > 0
            ? "{$gesendet} E-Mails gesendet".($rest ? ", {$rest} warten noch." : '.')
            : 'Es wurde keine E-Mail gesendet. Details stehen bei den fehlgeschlagenen Sendungen.');
    }

    public function druckPdf(Request $request): HttpResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:'.PdfTeile::groesse()], 'ids.*' => ['integer']])['ids'];
        $pdf = $this->versand->postPdf($this->druckReihenfolge()->whereIn('id', $ids)->values());
        if ($pdf === null) {
            return back()->with('fehler', 'Es gibt keine Briefe zum Drucken.');
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="briefe-'.today()->format('Y-m-d').'.pdf"']);
    }

    /** @return Collection<int, Sendung> letters waiting for print, by name, letters for one envelope next to each other */
    private function druckReihenfolge(): Collection
    {
        $nachName = Sendung::postOffen()->with(['kontakt', 'bezug'])->orderBy('id')->get()->sortBy(fn ($s) => $s->kontakt->listenname())->values();

        return Versand::couverts($nachName)->flatten(1)->values();
    }

    public function gedruckt(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $sendungen = Sendung::postOffen()->whereIn('id', $ids)->with('bezug')->get();
        $this->versand->alsGedrucktMarkieren($sendungen);

        return back()->with('status', "{$sendungen->count()} Briefe als gedruckt markiert.");
    }

    public function erneut(Sendung $sendung): RedirectResponse
    {
        $this->versand->erneut($sendung);

        return back()->with('status', 'Die E-Mail wird erneut versucht.');
    }

    public function perPost(Sendung $sendung): RedirectResponse
    {
        $this->versand->perPost($sendung);

        return back()->with('status', 'Der Brief kommt in den nächsten Druck.');
    }

    public function ruecklaeufer(Sendung $sendung): RedirectResponse
    {
        abort_unless($sendung->kanal === 'email' && $sendung->status === 'gesendet', 422);
        $this->versand->ruecklaeufer($sendung);

        return back()->with('status', 'Als unzustellbar erfasst. Die E-Mail-Adresse ist markiert, der Brief kommt in den nächsten Druck.');
    }

    /** Invoices of a year that have not been sent yet. */
    public function beitraegeVersenden(Request $request): RedirectResponse
    {
        $jahr = (int) $request->validate(['jahr' => ['required', 'integer']])['jahr'];
        $zahl = $this->versand->vormerken('beitragsrechnung', Beitragsrechnung::offen()->where('jahr', $jahr)->with('kontakt')->get());

        return back()->with('status', $this->zusammenfassung($zahl, 'Beitragsrechnungen'));
    }

    public static function zusammenfassung(array $zahl, string $was): string
    {
        $total = $zahl['email'] + $zahl['post'];
        if ($total === 0) {
            return "Keine neuen {$was} zu versenden.".($zahl['ohne'] ? " {$zahl['ohne']} ohne Adresse übersprungen." : '');
        }

        return "{$total} {$was} vorbereitet: {$zahl['email']} per E-Mail, {$zahl['post']} per Post."
            .($zahl['post'] ? ' Die Briefe druckst du unter «Versand».' : '')
            .($zahl['ohne'] ? " {$zahl['ohne']} ohne Adresse übersprungen." : '');
    }
}
