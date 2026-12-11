import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { figurFuerSendung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Sendung = { id: number; name: string; art: string; kanal: string; status: string; status_text: string; datum: string; fehler: string | null };

type Props = {
    sendungen: Seite<Sendung>;
    filter: ListenZustand;
    optionen: { status: Record<string, string>; arten: Record<string, string> };
    zahlen: { mail: number; druck: number; fehler: number; dank_offen: number };
    druck_stapel: number[][];
    limit: number;
    kontingent: number;
    cron_aktiv: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Versand', href: '/versand' }];

export default function Versand({ sendungen, filter, optionen, zahlen, druck_stapel, limit, kontingent, cron_aktiv }: Props) {
    const spalten: Spalte<Sendung>[] = [
        { key: 'name', titel: 'Empfänger', karte: 'titel', inhalt: (s) => s.name },
        {
            key: 'status',
            titel: 'Status',
            karte: 'marke',
            inhalt: (s) => (
                <span className="inline-flex items-center gap-2">
                    <Statusfigur
                        figur={figurFuerSendung(s.status)}
                        className={s.status === 'fehler' || s.status === 'ruecklaeufer' ? 'text-destructive' : undefined}
                    />
                    {s.status_text}
                </span>
            ),
        },
        { key: 'art', titel: 'Art', karte: 'detail', inhalt: (s) => s.art },
        { key: 'kanal', titel: 'Weg', karte: 'detail', inhalt: (s) => s.kanal },
        { key: 'datum', titel: 'Datum', sortierung: 'datum', karte: 'detail', inhalt: (s) => datum(s.datum) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Versand" />
            <div className="grid gap-4 p-4 pb-0">
                <h1 className="titel-seite">Versand</h1>
                <div className="grid gap-4 md:grid-cols-2">
                    <section aria-labelledby="mail-titel" className="grid content-start gap-2 rounded-lg border p-4">
                        <h2 id="mail-titel" className="titel-abschnitt">
                            E-Mail
                        </h2>
                        <p className="text-sm">
                            <strong className="tabular-nums">{zahlen.mail}</strong> warten auf den Versand.
                            {zahlen.fehler > 0 && (
                                <>
                                    {' '}
                                    <strong className="tabular-nums">{zahlen.fehler}</strong> fehlgeschlagen.
                                </>
                            )}
                        </p>
                        <p className="text-muted-foreground text-sm">
                            {cron_aktiv
                                ? `Wartende Mails gehen automatisch raus, höchstens ${limit} pro Stunde (noch ${kontingent} in dieser Stunde).`
                                : `Der automatische Versand ist nicht eingerichtet. Sende mit dem Knopf, höchstens ${limit} pro Stunde.`}
                        </p>
                        {zahlen.mail > 0 && (
                            <div>
                                <Button onClick={() => router.post('/versand/senden', {}, { preserveScroll: true })}>Jetzt senden</Button>
                            </div>
                        )}
                    </section>
                    <section aria-labelledby="post-titel" className="grid content-start gap-2 rounded-lg border p-4">
                        <h2 id="post-titel" className="titel-abschnitt">
                            Post
                        </h2>
                        <p className="text-sm">
                            <strong className="tabular-nums">{zahlen.druck}</strong> Briefe für Kontakte ohne E-Mail warten auf den Druck.
                        </p>
                        {zahlen.druck > 0 && (
                            <>
                                <p className="text-muted-foreground text-sm">
                                    Erst drucken, dann als gedruckt markieren. Briefe, die inzwischen nicht mehr nötig sind, z.B. weil bezahlt wurde,
                                    lässt das PDF weg.
                                    {druck_stapel.length > 1 && ` Gedruckt wird in Stapeln zu ${druck_stapel[0].length} Briefen.`}
                                </p>
                                <ul className="grid gap-2">
                                    {druck_stapel.map((ids, i) => (
                                        <li key={ids[0]} className="flex flex-wrap items-center gap-2">
                                            <Button variant="outline" asChild>
                                                <a
                                                    href={`/versand/druck-pdf?${ids.map((id) => `ids[]=${id}`).join('&')}`}
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    {druck_stapel.length > 1
                                                        ? `Stapel ${i + 1}: ${ids.length} Briefe als PDF`
                                                        : `${ids.length} Briefe als PDF`}
                                                </a>
                                            </Button>
                                            <Button
                                                variant="outline"
                                                onClick={() => router.post('/versand/gedruckt', { ids }, { preserveScroll: true })}
                                            >
                                                {druck_stapel.length > 1 ? `Stapel ${i + 1} als gedruckt markieren` : 'Als gedruckt markieren'}
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </section>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    <section aria-labelledby="rund-titel" className="grid content-start gap-2 rounded-lg border p-4">
                        <h2 id="rund-titel" className="titel-abschnitt">
                            Rundschreiben
                        </h2>
                        <p className="text-sm">Eine Einladung oder Mitteilung an alle Mitglieder oder eine Kategorie.</p>
                        <div>
                            <Button variant="outline" asChild>
                                <Link href="/rundschreiben">Zu den Rundschreiben</Link>
                            </Button>
                        </div>
                    </section>
                    <section aria-labelledby="dank-titel" className="grid content-start gap-2 rounded-lg border p-4">
                        <h2 id="dank-titel" className="titel-abschnitt">
                            Dankesbriefe
                        </h2>
                        <p className="text-sm">
                            {zahlen.dank_offen > 0 ? (
                                <>
                                    <strong className="tabular-nums">{zahlen.dank_offen}</strong> Spenden sind noch nicht verdankt.
                                </>
                            ) : (
                                'Alle Spenden sind verdankt.'
                            )}
                        </p>
                        {zahlen.dank_offen > 0 && (
                            <div>
                                <Button variant="outline" asChild>
                                    <Link href="/verdankungen">Zu den Verdankungen</Link>
                                </Button>
                            </div>
                        )}
                    </section>
                </div>
            </div>
            <Datenliste
                titel="Sendungen"
                titelEbene={2}
                einheit="Sendungen"
                basisUrl="/versand"
                suchHinweis="Name, E-Mail oder Ort"
                leerText="Rechnungen, Verdankungen und Rundschreiben erscheinen hier, sobald sie per E-Mail oder Brief verschickt werden."
                spalten={spalten}
                filter={[
                    { key: 'status', titel: 'Status', optionen: optionen.status },
                    { key: 'art', titel: 'Art', optionen: optionen.arten },
                ]}
                eintraege={sendungen}
                zustand={filter}
                schluessel={(s) => s.id}
                href={(s) => `/versand/${s.id}`}
            />
        </AppLayout>
    );
}
