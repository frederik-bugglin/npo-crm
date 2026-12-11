import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Aenderung = { feld: string; name: string; alt: string; neu: string; aktuell: string | null };

type Pruefung = {
    id: number;
    version: string;
    kontakt_id: number;
    name: string;
    eingereicht: string;
    nachricht: string | null;
    aenderungen: Aenderung[];
};

type Runde = {
    id: number;
    titel: string;
    frist: string;
    gueltig_bis: string;
    laeuft: boolean;
    anzahl: number;
    geoeffnet: number;
    offen: number;
    bestaetigt: number;
    eingereicht: number;
    erledigt: number;
    beispiel: number | null;
};

type Props = {
    pruefen: Pruefung[];
    runden: Runde[];
    auswahl: string;
    auswahlen: Record<string, string>;
    empfaenger: { erreichbar: number; ohne: number; email: number; laufend: number };
    vorschlag: { titel: string; frist: string };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Angaben prüfen', href: '/selbstpflege' }];

function Karte({ p }: { p: Pruefung }) {
    // Fields that were changed in the CRM meanwhile start unticked, so nothing newer is overwritten by accident.
    const [gewaehlt, setGewaehlt] = useState<string[]>(p.aenderungen.filter((a) => a.aktuell === null).map((a) => a.feld));
    const umschalten = (feld: string, an: boolean) => setGewaehlt((g) => (an ? [...g, feld] : g.filter((f) => f !== feld)));

    return (
        <li className="min-w-0 rounded-lg border p-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <Link href={`/kontakte/${p.kontakt_id}/edit`} className="font-semibold hover:underline">
                    {p.name}
                </Link>
                <span className="text-muted-foreground text-sm">eingereicht am {datum(p.eingereicht)}</span>
            </div>
            {p.nachricht && <p className="bg-muted mt-2 rounded-md p-2 text-sm whitespace-pre-line">«{p.nachricht}»</p>}
            {p.aenderungen.length > 0 && (
                <ul className="mt-3 grid gap-3">
                    {p.aenderungen.map((a) => (
                        <li key={a.feld} className="grid gap-1">
                            <Ankreuzfeld
                                id={`a${p.id}_${a.feld}`}
                                label={a.name}
                                wert={gewaehlt.includes(a.feld)}
                                setze={(an) => umschalten(a.feld, an)}
                            />
                            <p className="pl-7 text-sm break-words">
                                <span className="text-muted-foreground line-through">{a.alt || 'leer'}</span>
                                <span aria-hidden="true"> → </span>
                                <span className="sr-only"> neu: </span>
                                <strong>{a.neu || 'leer'}</strong>
                            </p>
                            {a.aktuell !== null && (
                                <p className="pl-7 text-sm">
                                    <strong className="font-semibold">Achtung:</strong> Inzwischen im CRM geändert auf «{a.aktuell || 'leer'}».
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <div className="mt-3 flex flex-wrap items-center gap-3 border-t pt-3">
                <Button
                    size="sm"
                    disabled={p.aenderungen.length > 0 && gewaehlt.length === 0}
                    onClick={() =>
                        router.post(`/selbstpflege/${p.id}/uebernehmen`, { felder: gewaehlt, version: p.version }, { preserveScroll: true })
                    }
                >
                    {p.aenderungen.length === 0 ? 'Erledigt' : gewaehlt.length === p.aenderungen.length ? 'Übernehmen' : 'Auswahl übernehmen'}
                </Button>
                <button
                    type="button"
                    className="text-muted-foreground text-sm underline"
                    onClick={() => router.post(`/selbstpflege/${p.id}/ablehnen`, {}, { preserveScroll: true })}
                >
                    Ablehnen
                </button>
            </div>
        </li>
    );
}

export default function Selbstpflege({ pruefen, runden, auswahl, auswahlen, empfaenger, vorschlag }: Props) {
    const { data, setData, post, processing, errors } = useForm({ titel: vorschlag.titel, frist: vorschlag.frist, auswahl });
    const starten = (e: FormEvent) => {
        e.preventDefault();
        post('/selbstpflege/starten', { preserveScroll: true });
    };
    const post_ = empfaenger.erreichbar - empfaenger.email;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Angaben prüfen" />
            <div className="grid max-w-5xl grid-cols-1 gap-8 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Angaben prüfen lassen</h1>
                    <p className="text-muted-foreground text-sm">
                        Mitglieder prüfen ihre Adresse über einen persönlichen Link, ohne Konto. Was sie ändern, ist ein Vorschlag: Er gilt erst, wenn
                        du ihn übernimmst.
                    </p>
                </div>
                <Meldung />

                <section aria-labelledby="pruefen-titel" className="grid gap-3">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <h2 id="pruefen-titel" className="titel-abschnitt">
                            Zu prüfen <span className="text-muted-foreground tabular-nums">({pruefen.length})</span>
                        </h2>
                        {pruefen.length > 1 && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        '/selbstpflege/alle-uebernehmen',
                                        { versionen: Object.fromEntries(pruefen.map((p) => [p.id, p.version])) },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Alle eindeutigen übernehmen
                            </Button>
                        )}
                    </div>
                    {pruefen.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Keine Änderungen offen.</p>
                    ) : (
                        <ul className="grid grid-cols-1 gap-2">
                            {pruefen.map((p) => (
                                <Karte key={p.id} p={p} />
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="start-titel" className="grid gap-3 rounded-lg border p-4">
                    <h2 id="start-titel" className="titel-abschnitt">
                        Neue Runde starten
                    </h2>
                    <form onSubmit={starten} noValidate className="grid gap-4">
                        <FehlerUebersicht fehler={errors} />
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Auswahl
                                id="auswahl"
                                label="Wer bekommt eine Anfrage?"
                                optionen={auswahlen}
                                wert={data.auswahl}
                                setze={(w) => {
                                    setData('auswahl', w);
                                    router.get(
                                        '/selbstpflege',
                                        { auswahl: w },
                                        { preserveState: true, preserveScroll: true, only: ['empfaenger', 'auswahl'] },
                                    );
                                }}
                                className="col-span-full"
                            />
                            <Textfeld id="titel" label="Titel" pflicht wert={data.titel} setze={(w) => setData('titel', w)} fehler={errors.titel} />
                            <Textfeld
                                id="frist"
                                label="Antwort bis"
                                typ="date"
                                pflicht
                                wert={data.frist}
                                setze={(w) => setData('frist', w)}
                                fehler={errors.frist}
                                hinweis="Der Link funktioniert danach noch 30 Tage."
                            />
                        </div>
                        <p className="text-sm">
                            <strong className="tabular-nums">{empfaenger.erreichbar}</strong> Anfragen: {empfaenger.email} per E-Mail, {post_} per
                            Brief mit QR-Code.
                            {empfaenger.ohne > 0 && ` ${empfaenger.ohne} ohne Adresse und E-Mail werden übersprungen.`}
                            {empfaenger.laufend > 0 && ` ${empfaenger.laufend} haben bereits eine laufende Anfrage und bekommen keine zweite.`}
                        </p>
                        <div>
                            <Button type="submit" disabled={processing || empfaenger.erreichbar === 0}>
                                Runde starten
                            </Button>
                        </div>
                    </form>
                </section>

                {runden.length > 0 && (
                    <section aria-labelledby="runden-titel" className="grid gap-3">
                        <h2 id="runden-titel" className="titel-abschnitt">
                            Runden
                        </h2>
                        <ul className="grid grid-cols-1 gap-2">
                            {runden.map((r) => (
                                <li key={r.id} className="min-w-0 rounded-lg border p-3">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <span className="font-semibold">{r.titel}</span>
                                        <span className="text-muted-foreground text-sm">
                                            {r.laeuft ? `Antwort bis ${datum(r.frist)}` : `abgeschlossen am ${datum(r.gueltig_bis)}`}
                                        </span>
                                    </div>
                                    <dl className="mt-2 grid grid-cols-2 gap-2 text-sm sm:grid-cols-5">
                                        {[
                                            ['Anfragen', r.anzahl],
                                            ['Geöffnet', r.geoeffnet],
                                            ['Alles stimmt', r.bestaetigt],
                                            ['Zu prüfen', r.eingereicht],
                                            ['Erledigt', r.erledigt],
                                        ].map(([t, n]) => (
                                            <div key={t}>
                                                <dt className="text-muted-foreground">{t}</dt>
                                                <dd className="font-semibold tabular-nums">{n}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                    {r.beispiel && (
                                        <a
                                            href={`/selbstpflege/${r.beispiel}/vorschau`}
                                            target="_blank"
                                            rel="noopener"
                                            className="mt-2 inline-block text-sm underline"
                                        >
                                            Beispielbrief ansehen
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
