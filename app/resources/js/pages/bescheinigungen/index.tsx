import { Auswahl } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { PdfTeile } from '@/components/bausteine/pdf-teile';
import { figurFuerBescheinigung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Zeile = {
    kontakt_id: number;
    name: string;
    betrag: string;
    anzahl: number;
    status: string;
    status_text: string;
    hinweise: string[];
    bescheinigung: { id: number; nummer: string; version: number; betrag: string } | null;
};

type Zahlen = {
    neu: number;
    ausgestellt: number;
    geaendert: number;
    unter_minimum: number;
    ohne_zuwendung: number;
    widerrufen: number;
    offene_pruefungen: number;
    total: string;
    unversendet: number;
    gueltig: number;
};

type Props = { jahr: number; jahre: Record<string, string>; zeilen: Zeile[]; zahlen: Zahlen; minimum: string };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Bescheinigungen', href: '/bescheinigungen' }];

const statusFilter: Record<string, string> = {
    neu: 'Wird ausgestellt',
    geaendert: 'Geändert seit Ausstellung',
    ausgestellt: 'Ausgestellt',
    unter_minimum: 'Unter dem Mindestbetrag',
    ohne_zuwendung: 'Keine gültigen Zuwendungen mehr',
    widerrufen: 'Widerrufen',
    hinweise: 'Mit Hinweis',
};

export default function Bescheinigungen({ jahr, jahre, zeilen, zahlen, minimum }: Props) {
    const [filter, setFilter] = useState('');
    const sichtbar = zeilen.filter((z) => !filter || (filter === 'hinweise' ? z.hinweise.length > 0 : z.status === filter));
    const post = (url: string) => router.post(url, { jahr }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Bescheinigungen" />
            <div className="grid max-w-5xl grid-cols-1 gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <h1 className="titel-seite">Spendenbescheinigungen</h1>
                    <div className="w-32">
                        <Auswahl
                            id="jahr"
                            label="Jahr"
                            optionen={jahre}
                            wert={String(jahr)}
                            setze={(j) => router.get('/bescheinigungen', { jahr: j }, { preserveState: false })}
                        />
                    </div>
                </div>
                <Meldung />

                <section aria-labelledby="stand-titel" className="grid gap-3 rounded-lg border p-4">
                    <h2 id="stand-titel" className="titel-abschnitt">
                        Stand {jahr}
                    </h2>
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div>
                            <dt className="text-muted-foreground text-sm">Neu auszustellen</dt>
                            <dd className="text-lg font-semibold tabular-nums">{zahlen.neu}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground text-sm">Ausgestellt</dt>
                            <dd className="text-lg font-semibold tabular-nums">{zahlen.gueltig}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground text-sm">Geändert</dt>
                            <dd className="text-lg font-semibold tabular-nums">{zahlen.geaendert}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground text-sm">Total {waehrung()}</dt>
                            <dd className="text-lg font-semibold tabular-nums">{zahlen.total}</dd>
                        </div>
                    </dl>

                    {(zahlen.offene_pruefungen > 0 || zahlen.ohne_zuwendung > 0 || zahlen.widerrufen > 0 || zahlen.unter_minimum > 0) && (
                        <ul className="grid gap-1 text-sm">
                            {zahlen.offene_pruefungen > 0 && (
                                <li>
                                    {zahlen.offene_pruefungen} Zahlungen aus {jahr} sind noch nicht zugeordnet und könnten Spenden sein.{' '}
                                    <Link href="/zahlungen?status=vorgeschlagen" className="underline">
                                        Zur Prüfliste
                                    </Link>
                                </li>
                            )}
                            {zahlen.ohne_zuwendung > 0 && (
                                <li>
                                    {zahlen.ohne_zuwendung} ausgestellte Bescheinigungen haben keine gültigen Zuwendungen mehr, z.B. nach einer
                                    Rückbuchung. Widerrufe sie, damit sie nicht mehr verschickt oder gedruckt werden.
                                </li>
                            )}
                            {zahlen.widerrufen > 0 && (
                                <li>
                                    {zahlen.widerrufen} Bescheinigungen sind widerrufen. Informiere die Betroffenen persönlich, dass die frühere
                                    Bescheinigung nicht mehr gilt.
                                </li>
                            )}
                            {zahlen.unter_minimum > 0 && (
                                <li>
                                    {zahlen.unter_minimum} Personen liegen unter dem Mindestbetrag von {waehrung()} {minimum} und erhalten keine
                                    Bescheinigung.
                                </li>
                            )}
                        </ul>
                    )}

                    <div className="flex flex-wrap gap-2">
                        {zahlen.neu > 0 && (
                            <Button onClick={() => post('/bescheinigungen/erstellen')}>{zahlen.neu} Bescheinigungen ausstellen</Button>
                        )}
                        {zahlen.geaendert > 0 && (
                            <Button variant={zahlen.neu > 0 ? 'outline' : 'default'} onClick={() => post('/bescheinigungen/korrigieren')}>
                                {zahlen.geaendert} korrigierte Fassungen ausstellen
                            </Button>
                        )}
                        {zahlen.ohne_zuwendung > 0 && (
                            <Button variant="outline" onClick={() => post('/bescheinigungen/widerrufen')}>
                                {zahlen.ohne_zuwendung} Bescheinigungen widerrufen
                            </Button>
                        )}
                        {zahlen.unversendet > 0 && (
                            <Button
                                variant={zahlen.neu > 0 || zahlen.geaendert > 0 ? 'outline' : 'default'}
                                onClick={() => post('/bescheinigungen/versenden')}
                            >
                                {zahlen.unversendet} Bescheinigungen versenden
                            </Button>
                        )}
                        {zahlen.gueltig > 0 && (
                            <PdfTeile
                                href={`/bescheinigungen/pdf?jahr=${jahr}`}
                                anzahl={zahlen.gueltig}
                                label="Alle als PDF"
                                className="self-center text-sm underline"
                            />
                        )}
                    </div>
                </section>

                <section aria-labelledby="liste-titel" className="grid gap-3">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <h2 id="liste-titel" className="titel-abschnitt">
                            Spenderinnen und Spender
                        </h2>
                        <div className="w-full sm:w-64">
                            <Auswahl id="status" label="Anzeigen" optionen={statusFilter} leer="Alle" wert={filter} setze={setFilter} />
                        </div>
                    </div>
                    {sichtbar.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            {zeilen.length === 0 ? `Für ${jahr} sind keine Zuwendungen erfasst.` : 'Keine Einträge für diese Auswahl.'}
                        </p>
                    ) : (
                        <ul className="grid grid-cols-1 gap-2">
                            {sichtbar.map((z) => (
                                <li key={z.kontakt_id} className="min-w-0 rounded-lg border p-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <Link href={`/kontakte/${z.kontakt_id}/edit`} className="font-medium hover:underline">
                                                {z.name}
                                            </Link>
                                            <p className="text-muted-foreground text-sm">
                                                <span className="tabular-nums">
                                                    {waehrung()} {z.betrag}
                                                </span>{' '}
                                                aus {z.anzahl} {z.anzahl === 1 ? 'Zuwendung' : 'Zuwendungen'}
                                                {z.bescheinigung && (
                                                    <>
                                                        {' · '}Nr. {z.bescheinigung.nummer}
                                                        {z.bescheinigung.version > 1 ? `, Fassung ${z.bescheinigung.version}` : ''}
                                                        {z.status === 'geaendert'
                                                            ? ` (ausgestellt über ${waehrung()} ${z.bescheinigung.betrag})`
                                                            : ''}
                                                    </>
                                                )}
                                            </p>
                                        </div>
                                        <span className="inline-flex items-center gap-2 text-sm">
                                            <Statusfigur figur={figurFuerBescheinigung(z.status)} />
                                            {z.status_text}
                                        </span>
                                    </div>
                                    {(z.hinweise.length > 0 || z.bescheinigung) && (
                                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                            <span className="text-muted-foreground">{z.hinweise.join(' · ')}</span>
                                            {z.bescheinigung && (
                                                <a
                                                    href={`/bescheinigungen/${z.bescheinigung.id}/pdf`}
                                                    target="_blank"
                                                    rel="noopener"
                                                    className="underline"
                                                >
                                                    PDF
                                                </a>
                                            )}
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
