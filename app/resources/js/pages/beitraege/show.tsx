import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerBeitrag, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, kassenAuswahl, waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode } from 'react';

type Props = {
    rechnung: {
        id: number;
        jahr: number;
        kontakt: { id: number; name: string };
        mitgliedschaft: string | null;
        betrag: string;
        offen: string;
        offen_rappen: number;
        status: string;
        status_text: string;
        rechnungsdatum: string;
        faellig: string;
        mahnstufe: number;
        gemahnt_am: string | null;
        zaehlt_als_spende: boolean;
        zahlungen: { id: number; datum: string; betrag: string; herkunft: string; bankbuchung_id: number | null }[];
    };
    heute: string;
    kassen: Record<string, string>;
};

function Zeile({ titel, children }: { titel: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5 sm:grid-cols-[10rem_1fr] sm:gap-4">
            <dt className="text-muted-foreground text-sm">{titel}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

export default function Rechnung({ rechnung: r, heute, kassen }: Props) {
    const titel = `Beitrag ${r.jahr}: ${r.kontakt.name}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Beiträge', href: `/beitraege?jahr=${r.jahr}` },
        { title: titel, href: '#' },
    ];
    const bar = useForm({ betrag: r.offen, datum: heute, kasse: '' });
    const verbuchen = (e: FormEvent) => {
        e.preventDefault();
        bar.post(`/beitraege/${r.id}/barzahlung`, { preserveScroll: true });
    };
    const offen = r.offen_rappen > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                        <Statusfigur figur={figurFuerBeitrag(r.status)} className="text-foreground" />
                        {r.status_text}
                        {r.mahnstufe > 0 && r.gemahnt_am ? ` · ${r.mahnstufe}. Erinnerung vom ${datum(r.gemahnt_am)}` : ''}
                    </p>
                </div>
                <Meldung />
                <dl className="grid gap-3 rounded-lg border p-4">
                    <Zeile titel="Kontakt">
                        <Link href={`/kontakte/${r.kontakt.id}/edit`} className="underline">
                            {r.kontakt.name}
                        </Link>
                    </Zeile>
                    {r.mitgliedschaft && <Zeile titel="Mitgliedschaft">{r.mitgliedschaft}</Zeile>}
                    <Zeile titel="Beitrag">
                        {waehrung()} <span className="tabular-nums">{r.betrag}</span>
                        {r.zaehlt_als_spende && <span className="text-muted-foreground text-sm"> · zählt als Spende</span>}
                    </Zeile>
                    <Zeile titel="Offen">
                        {waehrung()} <span className="tabular-nums">{r.offen}</span>
                    </Zeile>
                    <Zeile titel="Rechnungsdatum">{datum(r.rechnungsdatum)}</Zeile>
                    <Zeile titel="Zahlbar bis">{datum(r.faellig)}</Zeile>
                </dl>

                {offen && (
                    <div>
                        <Button variant="outline" asChild>
                            <a href={`/beitraege/${r.id}/pdf`} target="_blank" rel="noopener">
                                {r.mahnstufe > 0 ? 'Erinnerung als PDF' : 'Rechnung als PDF'}
                            </a>
                        </Button>
                    </div>
                )}

                {r.zahlungen.length > 0 && (
                    <section aria-labelledby="zahlungen" className="grid gap-2">
                        <h2 id="zahlungen" className="titel-abschnitt">
                            Zahlungen
                        </h2>
                        <ul className="grid gap-2">
                            {r.zahlungen.map((z) => (
                                <li key={z.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                                    <span>
                                        {datum(z.datum)}, {waehrung()} <span className="tabular-nums">{z.betrag}</span>
                                        <span className="text-muted-foreground text-sm"> · {z.herkunft}</span>
                                    </span>
                                    {z.bankbuchung_id && (
                                        <Link href={`/zahlungen/${z.bankbuchung_id}`} className="text-sm underline">
                                            Zahlung ansehen
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {offen && (
                    <section aria-labelledby="bar" className="grid gap-3 border-t pt-4">
                        <h2 id="bar" className="titel-abschnitt">
                            Barzahlung erfassen
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Überweisungen kommen über den Kontoauszug. Hier nur Bargeld, z.B. an der Versammlung.
                        </p>
                        <FehlerUebersicht fehler={bar.errors} />
                        <form onSubmit={verbuchen} noValidate className="grid gap-4 sm:grid-cols-2">
                            <Textfeld
                                id="betrag"
                                label={`Betrag (${waehrung()})`}
                                inputMode="decimal"
                                wert={bar.data.betrag}
                                setze={(w) => bar.setData('betrag', w)}
                                fehler={bar.errors.betrag}
                                pflicht
                            />
                            <Textfeld
                                id="datum"
                                label="Datum"
                                typ="date"
                                wert={bar.data.datum}
                                setze={(w) => bar.setData('datum', w)}
                                fehler={bar.errors.datum}
                                pflicht
                            />
                            {Object.keys(kassen).length > 1 && (
                                <Auswahl
                                    id="kasse"
                                    label="Kasse"
                                    {...kassenAuswahl(kassen)}
                                    wert={bar.data.kasse}
                                    setze={(w) => bar.setData('kasse', w)}
                                    fehler={bar.errors.kasse}
                                />
                            )}
                            <div className="col-span-full">
                                <Button type="submit" disabled={bar.processing}>
                                    Verbuchen
                                </Button>
                            </div>
                        </form>
                    </section>
                )}

                <section aria-labelledby="erlass" className="grid gap-2 border-t pt-4">
                    <h2 id="erlass" className="titel-abschnitt">
                        {r.status === 'erlassen' ? 'Erlass aufheben' : 'Beitrag erlassen'}
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        {r.status === 'erlassen'
                            ? 'Der Beitrag wird wieder als offen geführt und kann gemahnt werden.'
                            : 'Zum Beispiel bei Härtefällen oder Ehrenmitgliedern. Ein erlassener Beitrag wird nicht gemahnt.'}
                    </p>
                    <div>
                        {r.status === 'erlassen' ? (
                            <Button variant="outline" onClick={() => router.post(`/beitraege/${r.id}/oeffnen`, {}, { preserveScroll: true })}>
                                Wieder öffnen
                            </Button>
                        ) : (
                            offen && (
                                <Button variant="outline" onClick={() => router.post(`/beitraege/${r.id}/erlassen`, {}, { preserveScroll: true })}>
                                    Erlassen
                                </Button>
                            )
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
