import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { KontaktAuswahl } from '@/components/bausteine/kontakt-auswahl';
import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerOnlineSpende, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ReactNode } from 'react';

type Spende = {
    id: number;
    status: string;
    status_text: string;
    anbieter: string;
    transaktions_id: string;
    datum: string;
    betrag: string;
    waehrung: string;
    gebuehr: string | null;
    zahlart: string | null;
    zweck: string | null;
    spender: string;
    email: string | null;
    adresse: string | null;
    hinweis: string | null;
    kontakt: { id: number; name: string } | null;
    bankbuchung: { id: number; text: string } | null;
    kann_anlegen: boolean;
};

function Zeile({ titel, children }: { titel: string; children: ReactNode }) {
    if (!children) return null;
    return (
        <div className="grid gap-0.5 sm:grid-cols-[10rem_1fr] sm:gap-4">
            <dt className="text-muted-foreground text-sm">{titel}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

export default function OnlineSpende({ spende }: { spende: Spende }) {
    const offen = spende.status === 'vorgeschlagen';
    const titel = `Online-Spende ${waehrung()} ${spende.betrag}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Online-Spenden', href: `/online-spenden?status=${spende.status}` },
        { title: titel, href: '#' },
    ];
    const { data, setData, post, processing, errors } = useForm({ kontakt_id: spende.kontakt?.id ?? (null as number | null) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm">
                        <Statusfigur figur={figurFuerOnlineSpende(spende.status)} className="text-foreground" />
                        {spende.status_text}
                        {spende.hinweis ? ` · ${spende.hinweis}` : ''}
                    </p>
                </div>
                <Meldung />

                <dl className="grid gap-3 rounded-lg border p-4">
                    <Zeile titel="Spender">{spende.spender}</Zeile>
                    <Zeile titel="E-Mail">{spende.email}</Zeile>
                    <Zeile titel="Adresse">{spende.adresse}</Zeile>
                    <Zeile titel="Datum">{datum(spende.datum)}</Zeile>
                    <Zeile titel="Anbieter">{[spende.anbieter, spende.zahlart].filter(Boolean).join(', ')}</Zeile>
                    <Zeile titel="Transaktion">{spende.transaktions_id}</Zeile>
                    {spende.waehrung !== waehrung() && <Zeile titel="Währung">{spende.waehrung}</Zeile>}
                    <Zeile titel="Gebühr">{spende.gebuehr ? `${waehrung()} ${spende.gebuehr}` : null}</Zeile>
                    <Zeile titel="Zweck">{spende.zweck}</Zeile>
                    {spende.kontakt && !offen && (
                        <Zeile titel="Kontakt">
                            <Link href={`/kontakte/${spende.kontakt.id}/edit`} className="underline">
                                {spende.kontakt.name}
                            </Link>
                        </Zeile>
                    )}
                    {spende.bankbuchung && (
                        <Zeile titel="Ausbezahlt mit">
                            <Link href={`/zahlungen/${spende.bankbuchung.id}`} className="underline">
                                {spende.bankbuchung.text}
                            </Link>
                        </Zeile>
                    )}
                </dl>

                {offen && (
                    <section className="grid gap-4" aria-labelledby="zuordnen">
                        <h2 id="zuordnen" className="titel-abschnitt">
                            Zuordnen
                        </h2>
                        <FehlerUebersicht fehler={errors} />
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                post(`/online-spenden/${spende.id}/bestaetigen`);
                            }}
                            noValidate
                            className="grid gap-4"
                        >
                            {spende.kontakt && (
                                <p className="text-sm">
                                    Vorschlag: <strong>{spende.kontakt.name}</strong>
                                </p>
                            )}
                            <KontaktAuswahl
                                label={spende.kontakt ? 'Anderen Kontakt wählen' : 'Kontakt suchen'}
                                gewaehlt={data.kontakt_id}
                                setze={(id) => setData('kontakt_id', id ?? spende.kontakt?.id ?? null)}
                                fehler={errors.kontakt_id}
                            />
                            <div>
                                <Button type="submit" disabled={processing || !data.kontakt_id}>
                                    Bestätigen
                                </Button>
                            </div>
                        </form>
                        {spende.kann_anlegen && (
                            <p className="text-sm">
                                Noch nicht erfasst?{' '}
                                <button type="button" className="underline" onClick={() => router.post(`/online-spenden/${spende.id}/kontakt`)}>
                                    «{spende.spender}» mit den Angaben des Anbieters als neuen Kontakt anlegen
                                </button>
                            </p>
                        )}
                    </section>
                )}

                {offen && (
                    <section className="grid gap-2 border-t pt-4" aria-labelledby="ohne">
                        <h2 id="ohne" className="titel-abschnitt">
                            Keine Spende
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Zum Beispiel ein Ticketverkauf oder eine Testzahlung über das Spendenformular.
                        </p>
                        <div>
                            <Button variant="outline" onClick={() => router.post(`/online-spenden/${spende.id}/ignorieren`)}>
                                Ablegen
                            </Button>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
