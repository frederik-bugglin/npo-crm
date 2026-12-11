import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerZahlung, Statusfigur } from '@/components/bausteine/statusfigur';
import { type KontaktAngaben, type KontaktOptionen, type Passend, ZahlungsKontakt } from '@/components/bausteine/zahlungs-kontakt';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { betrag, datum, liesBetrag, waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode, useEffect, useRef, useState } from 'react';

type Buchung = {
    id: number;
    status: string;
    status_text: string;
    gutschrift: boolean;
    rueckbuchung: boolean;
    betrag: string;
    waehrung: string;
    valuta: string;
    gegenpartei: string | null;
    adresse: string | null;
    iban: string | null;
    referenz: string | null;
    mitteilung: string | null;
    hinweis: string | null;
    kontakt: { id: number; name: string } | null;
    kostenstelle: string;
    kostenstelle_name: string | null;
    aufgehoben_durch: { id: number; text: string } | null;
    ergebnis: string[];
};

type Props = {
    buchung: Buchung;
    vorschlag: { beitrag: string; beitragsrechnung_id: number | null; spende: string; guthaben: string };
    kostenstellen: Record<string, string>;
    passende: Passend[];
    neuerKontakt: KontaktAngaben | null;
    kontaktOptionen: KontaktOptionen;
    kandidaten: { id: number; text: string }[];
    auszahlungen: Auszahlung[];
};

type Auszahlung = { gruppe: string; text: string; brutto: string; netto: string | null };

type Offen = { id: number; text: string; offen: string };

function Zeile({ titel, children }: { titel: string; children: ReactNode }) {
    if (!children) return null;
    return (
        <div className="grid gap-0.5 sm:grid-cols-[10rem_1fr] sm:gap-4">
            <dt className="text-muted-foreground text-sm">{titel}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

export default function Buchung(props: Props) {
    const { buchung, kandidaten, auszahlungen } = props;
    const offenFuerEntscheid = buchung.status === 'vorgeschlagen';

    // The contact may have been edited in another window: show its current name on return.
    useEffect(() => {
        const neuLaden = () => router.reload({ only: ['buchung'] });
        window.addEventListener('focus', neuLaden);
        return () => window.removeEventListener('focus', neuLaden);
    }, []);

    // A newly created contact rebuilds the form, and the button that had the focus is gone with it.
    const kontaktId = buchung.kontakt?.id ?? null;
    const vorher = useRef(kontaktId);
    useEffect(() => {
        if (vorher.current === null && kontaktId !== null) document.getElementById('zuordnen')?.focus();
        vorher.current = kontaktId;
    }, [kontaktId]);

    const titel = `${buchung.gutschrift ? 'Gutschrift' : 'Belastung'} ${waehrung()} ${buchung.betrag}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Zahlungen', href: `/zahlungen?status=${buchung.status}` },
        { title: titel, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm">
                        <Statusfigur figur={figurFuerZahlung(buchung.status)} className="text-foreground" />
                        {buchung.status_text}
                        {buchung.hinweis ? ` · ${buchung.hinweis}` : ''}
                    </p>
                </div>
                <Meldung />

                <dl className="grid gap-3 rounded-lg border p-4">
                    <Zeile titel="Valuta">{datum(buchung.valuta)}</Zeile>
                    <Zeile titel={buchung.gutschrift ? 'Von' : 'An'}>{buchung.gegenpartei}</Zeile>
                    <Zeile titel="Adresse">{buchung.adresse}</Zeile>
                    <Zeile titel="IBAN">{buchung.iban}</Zeile>
                    <Zeile titel="Referenz">{buchung.referenz}</Zeile>
                    <Zeile titel="Mitteilung">{buchung.mitteilung}</Zeile>
                    {buchung.waehrung !== waehrung() && <Zeile titel="Währung">{buchung.waehrung}</Zeile>}
                    {buchung.kontakt && !offenFuerEntscheid && (
                        <Zeile titel="Kontakt">
                            <Link href={`/kontakte/${buchung.kontakt.id}/edit`} className="underline">
                                {buchung.kontakt.name}
                            </Link>
                        </Zeile>
                    )}
                    {buchung.ergebnis.length > 0 && <Zeile titel="Verbucht als">{buchung.ergebnis.join(', ')}</Zeile>}
                    {!offenFuerEntscheid && <Zeile titel="Kostenstelle">{buchung.kostenstelle_name}</Zeile>}
                    {buchung.aufgehoben_durch && (
                        <Zeile titel="Rückgebucht">
                            <Link href={`/zahlungen/${buchung.aufgehoben_durch.id}`} className="underline">
                                {buchung.aufgehoben_durch.text}
                            </Link>
                        </Zeile>
                    )}
                </dl>

                {offenFuerEntscheid && buchung.gutschrift && <Zuordnen key={`${buchung.id}-${buchung.kontakt?.id ?? 0}`} {...props} />}
                {offenFuerEntscheid && !buchung.gutschrift && <Rueckbuchen buchung={buchung} kandidaten={kandidaten} />}
                {offenFuerEntscheid && buchung.gutschrift && auszahlungen.length > 0 && (
                    <Sammelgutschrift buchung={buchung} auszahlungen={auszahlungen} />
                )}

                {offenFuerEntscheid && (
                    <section className="grid gap-2 border-t pt-4" aria-labelledby="ohne">
                        <h2 id="ohne" className="titel-abschnitt">
                            Nichts zuordnen
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Für Zahlungen, die weder Beitrag noch Spende sind, z.B. Anlassgebühren, Verkäufe oder Rückerstattungen an Lieferanten.
                        </p>
                        <div>
                            <Button variant="outline" onClick={() => router.post(`/zahlungen/${buchung.id}/ignorieren`)}>
                                {buchung.gutschrift ? 'Keine Spende, ablegen' : 'Ablegen'}
                            </Button>
                        </div>
                    </section>
                )}

                {['automatisch', 'bestaetigt', 'ignoriert'].includes(buchung.status) && !buchung.aufgehoben_durch && buchung.gutschrift && (
                    <section className="grid gap-2 border-t pt-4" aria-labelledby="aendern">
                        <h2 id="aendern" className="titel-abschnitt">
                            Zuordnung ändern
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Hebt Spende, Beitragszahlung und Guthaben aus dieser Zahlung auf und legt sie wieder in die Prüfliste.
                        </p>
                        <div>
                            <Button variant="outline" onClick={() => router.post(`/zahlungen/${buchung.id}/aufheben`, {}, { preserveScroll: true })}>
                                Zurück in die Prüfliste
                            </Button>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}

function Zuordnen({ buchung, vorschlag, kostenstellen, passende, neuerKontakt, kontaktOptionen, auszahlungen }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        kontakt_id: buchung.kontakt?.id ?? (null as number | null),
        beitrag: vorschlag.beitrag,
        beitragsrechnung_id: vorschlag.beitragsrechnung_id ? String(vorschlag.beitragsrechnung_id) : '',
        spende: vorschlag.spende,
        guthaben: vorschlag.guthaben,
        zweck: '',
        kostenstelle_id: buchung.kostenstelle,
    });
    const [offene, setOffene] = useState<Offen[]>([]);
    const [kontakt, setKontakt] = useState(buchung.kontakt);
    const [hinweis, setHinweis] = useState('');
    const vonHand = useRef(false);
    // Open the proposals right away, except where no contact is needed: another currency, or a provider's payout.
    const ohneKontakt = buchung.waehrung !== waehrung() || auszahlungen.some((a) => a.netto === buchung.betrag);

    const waehle = (neu: { id: number; name: string }) => {
        vonHand.current = true;
        setKontakt(neu);
        setData('kontakt_id', neu.id);
    };

    // For a contact picked by hand an open fee comes first; the rest stays a donation.
    const teileAuf = (rechnungen: Offen[]) => {
        const summe = liesBetrag(buchung.betrag) ?? 0;
        const offen = rechnungen.length ? (liesBetrag(rechnungen[0].offen) ?? 0) : 0;
        const beitrag = Math.min(summe, offen);
        const text = (rappen: number) => (rappen > 0 ? betrag(rappen / 100) : '');
        setData((alt) => ({
            ...alt,
            beitrag: text(beitrag),
            beitragsrechnung_id: beitrag > 0 ? String(rechnungen[0].id) : '',
            spende: text(summe - beitrag),
            guthaben: '',
        }));
        setHinweis(beitrag > 0 ? `${rechnungen[0].text}: als Beitrag eingesetzt.` : '');
    };

    useEffect(() => {
        if (!data.kontakt_id) {
            setOffene([]);
            return;
        }
        fetch(`/kontakte/${data.kontakt_id}/offene-beitraege`, { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((rechnungen: Offen[]) => {
                setOffene(rechnungen);
                if (vonHand.current) teileAuf(rechnungen);
                vonHand.current = false;
            })
            .catch(() => setOffene([]));
    }, [data.kontakt_id]); // eslint-disable-line react-hooks/exhaustive-deps

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/zahlungen/${buchung.id}/bestaetigen`);
    };

    return (
        <section className="grid gap-4" aria-labelledby="zuordnen">
            <h2 id="zuordnen" tabIndex={-1} className="titel-abschnitt">
                Zuordnen
            </h2>
            <FehlerUebersicht fehler={errors} />
            <form onSubmit={absenden} noValidate className="grid gap-4">
                <div className="grid gap-2">
                    <p className="text-sm">
                        {kontakt ? (
                            <>
                                Kontakt: <strong>{kontakt.name}</strong>{' '}
                                <a href={`/kontakte/${kontakt.id}/edit`} target="_blank" rel="noreferrer" className="underline">
                                    bearbeiten<span className="sr-only"> (öffnet ein neues Fenster)</span>
                                </a>
                            </>
                        ) : (
                            'Noch kein Kontakt gewählt.'
                        )}
                    </p>
                    <div>
                        <ZahlungsKontakt
                            buchung={buchung}
                            passende={passende}
                            angaben={neuerKontakt}
                            optionen={kontaktOptionen}
                            gewaehlt={kontakt !== null}
                            sofort={!buchung.kontakt && !ohneKontakt}
                            waehle={waehle}
                        />
                    </div>
                    <InputError id="kontakt_id-fehler" message={errors.kontakt_id} />
                </div>

                <fieldset className="grid gap-4 sm:grid-cols-3">
                    <legend className="titel-gruppe mb-2">
                        Aufteilen (zusammen {waehrung()} {buchung.betrag})
                    </legend>
                    <Textfeld
                        id="beitrag"
                        label="Beitrag"
                        inputMode="decimal"
                        wert={data.beitrag}
                        setze={(w) => setData('beitrag', w)}
                        fehler={errors.beitrag}
                    />
                    <Textfeld
                        id="spende"
                        label="Spende"
                        inputMode="decimal"
                        wert={data.spende}
                        setze={(w) => setData('spende', w)}
                        fehler={errors.spende}
                    />
                    <Textfeld
                        id="guthaben"
                        label="Guthaben"
                        inputMode="decimal"
                        wert={data.guthaben}
                        setze={(w) => setData('guthaben', w)}
                        fehler={errors.guthaben}
                        hinweis="Vorauszahlung, wird mit dem nächsten Beitrag verrechnet."
                    />
                </fieldset>
                <p role="status" className="text-sm empty:hidden">
                    {hinweis}
                </p>
                {data.beitrag !== '' && data.beitrag !== '0' && (
                    <Auswahl
                        id="beitragsrechnung_id"
                        label="Für Beitragsrechnung"
                        optionen={Object.fromEntries(offene.map((o) => [String(o.id), o.text]))}
                        leer={offene.length ? 'Bitte wählen' : 'Keine offene Rechnung'}
                        wert={data.beitragsrechnung_id}
                        setze={(w) => setData('beitragsrechnung_id', w)}
                        fehler={errors.beitragsrechnung_id}
                    />
                )}
                {data.spende !== '' && data.spende !== '0' && (
                    <Textfeld
                        id="zweck"
                        label="Zweck der Spende (optional)"
                        wert={data.zweck}
                        setze={(w) => setData('zweck', w)}
                        hinweis="z.B. Ferienlager. Nennt der Zweck eine Kostenstelle, wird die Spende dort verbucht."
                    />
                )}
                <Auswahl
                    id="kostenstelle_id"
                    label="Kostenstelle"
                    optionen={kostenstellen}
                    leer="Keine"
                    wert={data.kostenstelle_id}
                    setze={(w) => setData('kostenstelle_id', w)}
                    fehler={errors.kostenstelle_id}
                />
                <div>
                    <Button type="submit" disabled={processing}>
                        Bestätigen
                    </Button>
                </div>
            </form>
        </section>
    );
}

function Rueckbuchen({ buchung, kandidaten }: { buchung: Buchung; kandidaten: Props['kandidaten'] }) {
    const { data, setData, post, processing, errors } = useForm({ original_id: '' });
    return (
        <section className="grid gap-4" aria-labelledby="rueck">
            <h2 id="rueck" className="titel-abschnitt">
                Rückbuchung zuordnen
            </h2>
            <p className="text-muted-foreground text-sm">
                Wähle die ursprüngliche Gutschrift. Eine Spende daraus zählt dann nicht mehr, ein bezahlter Beitrag ist wieder offen.
            </p>
            <FehlerUebersicht fehler={errors} />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(`/zahlungen/${buchung.id}/rueckbuchen`);
                }}
                noValidate
                className="grid gap-4"
            >
                <Auswahl
                    id="original_id"
                    label="Ursprüngliche Gutschrift"
                    optionen={Object.fromEntries(kandidaten.map((k) => [String(k.id), k.text]))}
                    leer={kandidaten.length ? 'Bitte wählen' : 'Keine passende Gutschrift gefunden'}
                    wert={data.original_id}
                    setze={(w) => setData('original_id', w)}
                    fehler={errors.original_id}
                />
                <div>
                    <Button type="submit" disabled={processing || !data.original_id}>
                        Rückbuchung verbuchen
                    </Button>
                </div>
            </form>
        </section>
    );
}

/** A provider's payout of online donations: matched as a whole, the donations are already booked. */
function Sammelgutschrift({ buchung, auszahlungen }: { buchung: Buchung; auszahlungen: Auszahlung[] }) {
    const { data, setData, post, processing, errors } = useForm({ gruppe: '' });
    return (
        <section className="grid gap-4 border-t pt-4" aria-labelledby="sammel">
            <h2 id="sammel" className="titel-abschnitt">
                Sammelgutschrift eines Zahlungsanbieters
            </h2>
            <p className="text-muted-foreground text-sm">
                Ist diese Gutschrift die Auszahlung von Online-Spenden? Dann wähle die Auszahlung. Die Spenden sind schon verbucht, die Differenz zum
                Spendentotal gilt als Gebühr.
            </p>
            <FehlerUebersicht fehler={errors} />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(`/zahlungen/${buchung.id}/sammelgutschrift`);
                }}
                noValidate
                className="grid gap-4"
            >
                <Auswahl
                    id="gruppe"
                    label="Auszahlung"
                    optionen={Object.fromEntries(
                        auszahlungen.map((a) => [
                            a.gruppe,
                            `${a.text}: ${waehrung()} ${a.brutto}${a.netto ? `, netto ${waehrung()} ${a.netto}` : ''}`,
                        ]),
                    )}
                    leer="Bitte wählen"
                    wert={data.gruppe}
                    setze={(w) => setData('gruppe', w)}
                    fehler={errors.gruppe}
                />
                <div>
                    <Button type="submit" variant="outline" disabled={processing || !data.gruppe}>
                        Als Sammelgutschrift zuordnen
                    </Button>
                </div>
            </form>
        </section>
    );
}
