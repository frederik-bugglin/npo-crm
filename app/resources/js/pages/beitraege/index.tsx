import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { PdfTeile } from '@/components/bausteine/pdf-teile';
import { figurFuerBeitrag, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Rechnung = {
    id: number;
    name: string;
    mitgliedschaft: string | null;
    betrag: string;
    offen: string;
    status: string;
    status_text: string;
    faellig: string;
    mahnstufe: number;
};

type Props = {
    rechnungen: Seite<Rechnung>;
    filter: ListenZustand;
    optionen: { status: Record<string, string>; jahre: Record<string, string> };
    summen: { anzahl: number; total: string; offen: string; anzahl_offen: number };
    mahnbar: number;
    gemahnt_heute: number;
    unversendet: number;
    kannZahlteil: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Beiträge', href: '/beitraege' }];

export default function Beitraege({ rechnungen, filter, optionen, summen, mahnbar, gemahnt_heute, unversendet, kannZahlteil }: Props) {
    const heute = new Date().toISOString().slice(0, 10);
    const spalten: Spalte<Rechnung>[] = [
        { key: 'name', titel: 'Name', sortierung: 'text', karte: 'titel', inhalt: (r) => r.name },
        {
            key: 'status',
            titel: 'Status',
            karte: 'marke',
            inhalt: (r) => (
                <span className="inline-flex items-center gap-2">
                    <Statusfigur figur={figurFuerBeitrag(r.status)} />
                    {r.status_text}
                    {r.mahnstufe > 0 ? `, ${r.mahnstufe}. Erinnerung` : ''}
                </span>
            ),
        },
        { key: 'mitgliedschaft', titel: 'Mitgliedschaft', karte: 'detail', inhalt: (r) => r.mitgliedschaft ?? '' },
        {
            key: 'betrag',
            titel: `Beitrag ${waehrung()}`,
            zahl: true,
            karte: 'detail',
            inhalt: (r) => <span className="tabular-nums">{r.betrag}</span>,
        },
        { key: 'offen', titel: `Offen ${waehrung()}`, zahl: true, karte: 'detail', inhalt: (r) => <span className="tabular-nums">{r.offen}</span> },
        { key: 'faellig', titel: 'Zahlbar bis', karte: 'detail', inhalt: (r) => datum(r.faellig) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Beiträge" />
            <div className="grid gap-4 p-4 pb-0">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="titel-seite">Beiträge</h1>
                    <Button asChild>
                        <Link href="/beitraege/lauf">Beitragslauf starten</Link>
                    </Button>
                </div>
                {!kannZahlteil && (
                    <p className="rounded-md border p-3 text-sm">
                        Für Einzahlungsscheine fehlen Konto oder Adresse eures Vereins.{' '}
                        <Link href="/organisation" className="underline">
                            Unter «Organisation» ergänzen
                        </Link>
                    </p>
                )}
                {summen.anzahl > 0 && (
                    <section aria-labelledby="jahr-titel" className="grid gap-3 rounded-lg border p-4">
                        <h2 id="jahr-titel" className="titel-abschnitt">
                            Beitragsjahr {filter.jahr}
                        </h2>
                        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <div>
                                <dt className="text-muted-foreground text-sm">Rechnungen</dt>
                                <dd className="text-lg font-semibold tabular-nums">{summen.anzahl}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground text-sm">Total {waehrung()}</dt>
                                <dd className="text-lg font-semibold tabular-nums">{summen.total}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground text-sm">
                                    Offen {waehrung()} ({summen.anzahl_offen})
                                </dt>
                                <dd className="text-lg font-semibold tabular-nums">{summen.offen}</dd>
                            </div>
                        </dl>
                        <div className="flex flex-wrap gap-2">
                            {kannZahlteil && unversendet > 0 && (
                                <Button onClick={() => router.post('/beitraege/versenden', { jahr: filter.jahr }, { preserveScroll: true })}>
                                    {unversendet} Rechnungen versenden
                                </Button>
                            )}
                            {kannZahlteil && summen.anzahl_offen > 0 && (
                                <PdfTeile
                                    href={`/beitraege/pdf?jahr=${filter.jahr}`}
                                    anzahl={summen.anzahl_offen}
                                    label="Offene Rechnungen als PDF"
                                    className="self-center text-sm underline"
                                />
                            )}
                        </div>
                    </section>
                )}
                <section aria-labelledby="mahnen-titel" className="grid gap-2 rounded-lg border p-4">
                    <h2 id="mahnen-titel" className="titel-abschnitt">
                        Zahlungserinnerungen
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        {mahnbar > 0
                            ? `${mahnbar} ${mahnbar === 1 ? 'Rechnung ist' : 'Rechnungen sind'} überfällig und seit mindestens 30 Tagen nicht erinnert.`
                            : 'Zurzeit ist keine Rechnung überfällig.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {mahnbar > 0 && kannZahlteil && (
                            <Button variant="outline" onClick={() => router.post('/beitraege/mahnen', {}, { preserveScroll: true })}>
                                {mahnbar} Erinnerungen versenden
                            </Button>
                        )}
                        {kannZahlteil && gemahnt_heute > 0 && (
                            <PdfTeile
                                href={`/beitraege/mahnungen-pdf?datum=${heute}`}
                                anzahl={gemahnt_heute}
                                label="Erinnerungen von heute als PDF"
                                className="self-center text-sm underline"
                            />
                        )}
                    </div>
                </section>
            </div>
            <Datenliste
                titel="Rechnungen"
                titelEbene={2}
                einheit="Rechnungen"
                basisUrl="/beitraege"
                suchHinweis="Name oder Ort"
                spalten={spalten}
                filter={[
                    { key: 'jahr', titel: 'Jahr', optionen: optionen.jahre },
                    { key: 'status', titel: 'Status', optionen: optionen.status },
                ]}
                eintraege={rechnungen}
                zustand={filter}
                schluessel={(r) => r.id}
                href={(r) => `/beitraege/${r.id}`}
            />
        </AppLayout>
    );
}
