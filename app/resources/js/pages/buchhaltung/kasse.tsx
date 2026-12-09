import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Belegfeld, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { betrag, datum, waehrung } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PaperclipIcon } from '@phosphor-icons/react';
import { FormEvent, useState } from 'react';

type Bewegung = {
    buchung_id: number;
    nummer: number;
    datum: string;
    text: string;
    gegenkonto: string | null;
    ein: string;
    aus: string;
    bestand: string;
    belege: number;
};

type Props = {
    kasse: { id: number; name: string; verantwortlich: string | null; konto: string; konto_id: number };
    jahr: string;
    jahre: Record<string, string>;
    offen: boolean;
    eroeffnung: string;
    bestand: string;
    bewegungen: Bewegung[];
    arten: Record<string, string>;
    ertrag: Record<string, string>;
    aufwand: Record<string, string>;
    kostenstellen: Record<string, string>;
    pflichtKonten: string[];
    heute: string;
    sollHeute: number;
    abgeschlossenBis: string | null;
    stueckelung: number[];
    stuerze: { id: number; datum: string; ist: string; differenz: string | null; begruendung: string | null }[];
    abschluesse: { id: number; bis: string; bestand: string }[];
    vorschlagBis: string;
};

// 2000 => «200», 50 => «0.50» (or «0,50»): notes and whole units without decimals, smaller coins with.
const wertText = (rappen: number) => (rappen >= 100 ? String(rappen / 100) : betrag(rappen / 100));

function Kassensturz({ kasse, sollHeute, stueckelung, schliessen }: Props & { schliessen: () => void }) {
    const { data, setData, post, processing, errors } = useForm({
        stueck: Object.fromEntries(stueckelung.map((w) => [String(w), ''])) as Record<string, string>,
        begruendung: '',
    });
    const ist = stueckelung.reduce((summe, w) => summe + w * (parseInt(data.stueck[String(w)] || '0', 10) || 0), 0);
    const differenz = ist - sollHeute;
    const feld = (w: number) => (
        <Textfeld
            key={w}
            id={`stueck-${w}`}
            label={`${waehrung()} ${wertText(w)}`}
            inputMode="numeric"
            wert={data.stueck[String(w)]}
            setze={(v) => setData('stueck', { ...data.stueck, [String(w)]: v.replace(/[^0-9]/g, '') })}
            fehler={errors[`stueck.${w}` as keyof typeof errors]}
        />
    );
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/buchhaltung/kassen/${kasse.id}/kassensturz`, { preserveScroll: true, onSuccess: schliessen });
    };

    return (
        <section aria-labelledby="sturz" className="bg-card grid gap-4 border p-3">
            <div className="grid gap-1">
                <h2 id="sturz" className="titel-abschnitt">
                    Kassensturz
                </h2>
                <p className="text-muted-foreground text-sm">Bargeld zählen und pro Note und Münze die Anzahl eintragen. Gezählt wird für heute.</p>
            </div>
            <FehlerUebersicht fehler={errors} />
            <form onSubmit={absenden} noValidate className="grid gap-4">
                <fieldset id="stueck" className="grid gap-2">
                    <legend className="titel-gruppe mb-1.5">Noten</legend>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">{stueckelung.filter((w) => w >= 1000).map(feld)}</div>
                </fieldset>
                <fieldset className="grid gap-2">
                    <legend className="titel-gruppe mb-1.5">Münzen</legend>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{stueckelung.filter((w) => w < 1000).map(feld)}</div>
                </fieldset>
                <dl className="grid max-w-sm grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t pt-3 text-sm">
                    <dt>Gezählt</dt>
                    <dd className="text-right tabular-nums">{betrag(ist / 100)}</dd>
                    <dt>Laut Kassenbuch</dt>
                    <dd className="text-right tabular-nums">{betrag(sollHeute / 100)}</dd>
                    <dt className="font-medium">Differenz</dt>
                    {/* Only the outcome is announced, not every subtotal on each keystroke. */}
                    <dd className="text-right font-medium tabular-nums" aria-live="polite">
                        {differenz === 0
                            ? 'keine, die Kasse stimmt'
                            : `${waehrung()} ${betrag(Math.abs(differenz) / 100)} ${differenz > 0 ? 'zu viel in der Kasse' : 'fehlen'}`}
                    </dd>
                </dl>
                {differenz !== 0 && (
                    <Textfeld
                        id="begruendung"
                        label="Begründung der Differenz"
                        pflicht
                        hinweis="Die Differenz wird auf das Konto Kassendifferenzen gebucht."
                        wert={data.begruendung}
                        setze={(w) => setData('begruendung', w)}
                        fehler={errors.begruendung}
                    />
                )}
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing}>
                        Kassensturz speichern
                    </Button>
                    <Button type="button" variant="ghost" onClick={schliessen}>
                        Abbrechen
                    </Button>
                </div>
            </form>
        </section>
    );
}

function Abschluesse({ kasse, abschluesse, stuerze, vorschlagBis, darf }: Props & { darf: boolean }) {
    const { data, setData, post, processing, errors } = useForm({ bis: vorschlagBis });

    const abschliessen = (fertig: () => void) => post(`/buchhaltung/kassen/${kasse.id}/abschluss`, { preserveScroll: true, onFinish: fertig });
    const letzter = abschluesse[0];

    return (
        <section aria-labelledby="abschluss" className="grid gap-4 border-t pt-4">
            <h2 id="abschluss" className="titel-abschnitt">
                Kassensturz und Abschluss
            </h2>
            <div className="grid gap-6 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <h3 className="titel-gruppe">Letzte Kassenstürze</h3>
                    {stuerze.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Noch keiner.</p>
                    ) : (
                        <ul className="grid gap-1 text-sm">
                            {stuerze.map((s) => (
                                <li key={s.id}>
                                    {datum(s.datum)}: {waehrung()} <span className="tabular-nums">{s.ist}</span>,{' '}
                                    {s.differenz ? `${s.differenz} (${s.begruendung})` : 'stimmt'}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                <div className="grid content-start gap-2">
                    <h3 className="titel-gruppe">Abgeschlossene Perioden</h3>
                    {abschluesse.length === 0 ? (
                        <p className="text-muted-foreground text-sm">
                            Noch keine. Nach dem Abschluss lässt sich bis zu diesem Datum nichts mehr ändern.
                        </p>
                    ) : (
                        <ul className="grid gap-1 text-sm">
                            {abschluesse.map((a) => (
                                <li key={a.id}>
                                    bis {datum(a.bis)}: Bestand {waehrung()} <span className="tabular-nums">{a.bestand}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
            {darf && (
                <form onSubmit={(e) => e.preventDefault()} noValidate className="grid max-w-md gap-3">
                    <Textfeld
                        id="bis"
                        label="Abschliessen per"
                        typ="date"
                        pflicht
                        hinweis="Monatsende oder Ende des Geschäftsjahres. Am besten nach einem Kassensturz."
                        wert={data.bis}
                        setze={(w) => setData('bis', w)}
                        fehler={errors.bis}
                    />
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <Bestaetigen
                            knopf="Periode abschliessen…"
                            deaktiviert={processing || !data.bis}
                            titel={`${kasse.name} per ${datum(data.bis)} abschliessen?`}
                            text="Der Bestand an diesem Tag wird festgehalten. Bis zu diesem Datum lässt sich auf dieser Kasse danach nichts mehr buchen oder stornieren. Den letzten Abschluss kannst du wieder aufheben."
                            ja="Abschliessen"
                            ausfuehren={abschliessen}
                        />
                        {letzter && (
                            <Bestaetigen
                                knopf="Letzten Abschluss aufheben…"
                                variante="ghost"
                                titel={`Abschluss per ${datum(letzter.bis)} aufheben?`}
                                text="Die Periode ist danach wieder offen und lässt sich ändern. Frühere Abschlüsse bleiben."
                                ja="Aufheben"
                                ausfuehren={(fertig) =>
                                    router.delete(`/buchhaltung/kassen/${kasse.id}/abschluss`, { preserveScroll: true, onFinish: fertig })
                                }
                            />
                        )}
                    </div>
                </form>
            )}
        </section>
    );
}

function Erfassen({ kasse, arten, ertrag, aufwand, kostenstellen, pflichtKonten, heute, schliessen }: Props & { schliessen: () => void }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        art: 'einnahme',
        datum: heute,
        text: '',
        betrag: '',
        konto: '',
        kostenstelle: '',
        belege: [] as File[],
    });
    const mitKonto = data.art === 'einnahme' || data.art === 'ausgabe';
    const konten = data.art === 'einnahme' ? ertrag : aufwand;
    const pflicht = pflichtKonten.includes(data.konto);
    const belegFehler = Object.entries(errors).find(([k]) => k.startsWith('belege'))?.[1];
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/buchhaltung/kassen/${kasse.id}/buchungen`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                schliessen();
            },
        });
    };

    return (
        <section aria-labelledby="erfassen" className="bg-card grid gap-4 border p-3">
            <h2 id="erfassen" className="titel-abschnitt">
                Erfassen
            </h2>
            <FehlerUebersicht fehler={errors} />
            <form onSubmit={absenden} noValidate className="grid gap-4">
                <fieldset className="grid gap-2">
                    <legend className="mb-1.5 text-xs font-semibold tracking-wide uppercase">Art</legend>
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(arten).map(([art, name]) => (
                            <label
                                key={art}
                                className={cn(
                                    'focus-within:ring-ring cursor-pointer rounded-none border px-3 py-1 text-sm focus-within:ring-2',
                                    data.art === art ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="art"
                                    value={art}
                                    checked={data.art === art}
                                    onChange={() => setData((d) => ({ ...d, art, konto: '', kostenstelle: '' }))}
                                    className="sr-only"
                                />
                                {name}
                            </label>
                        ))}
                    </div>
                </fieldset>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Textfeld
                        id="datum"
                        label="Datum"
                        typ="date"
                        pflicht
                        wert={data.datum}
                        setze={(w) => setData('datum', w)}
                        fehler={errors.datum}
                    />
                    <Textfeld
                        id="betrag"
                        label={`Betrag (${waehrung()})`}
                        inputMode="decimal"
                        pflicht
                        wert={data.betrag}
                        setze={(w) => setData('betrag', w)}
                        fehler={errors.betrag}
                    />
                </div>
                <Textfeld
                    id="text"
                    label="Text"
                    pflicht
                    hinweis={mitKonto ? 'Wofür, z.B. «Kaffee und Kuchen Herbstfest». Keine Namen von Personen.' : undefined}
                    wert={data.text}
                    setze={(w) => setData('text', w)}
                    fehler={errors.text}
                />
                {mitKonto && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Auswahl
                            id="konto"
                            label={data.art === 'einnahme' ? 'Einnahme auf' : 'Ausgabe für'}
                            pflicht
                            optionen={konten}
                            leer="Bitte wählen"
                            wert={data.konto}
                            setze={(w) => setData('konto', w)}
                            fehler={errors.konto}
                        />
                        {Object.keys(kostenstellen).length > 0 && (
                            <Auswahl
                                id="kostenstelle"
                                label="Kostenstelle"
                                pflicht={pflicht}
                                optionen={kostenstellen}
                                leer={pflicht ? 'Bitte wählen' : 'Keine'}
                                wert={data.kostenstelle}
                                setze={(w) => setData('kostenstelle', w)}
                                fehler={errors.kostenstelle}
                            />
                        )}
                    </div>
                )}
                <Belegfeld
                    id="belege"
                    label="Beleg"
                    dateien={data.belege}
                    setze={(w) => setData('belege', w)}
                    fehler={belegFehler}
                    hinweis={
                        data.art === 'ausgabe'
                            ? 'Quittung als Foto oder PDF, bis 10 MB pro Datei.'
                            : 'Freiwillig: PDF oder Foto, bis 10 MB pro Datei.'
                    }
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing}>
                        Buchen
                    </Button>
                    <Button type="button" variant="ghost" onClick={schliessen}>
                        Abbrechen
                    </Button>
                </div>
            </form>
        </section>
    );
}

export default function Kasse(props: Props) {
    const { kasse, jahr, jahre, offen, eroeffnung, bestand, bewegungen } = props;
    const { auth } = usePage<SharedData>().props;
    const [offenesFormular, setOffenesFormular] = useState<'erfassen' | 'sturz' | null>(null);
    const darf = !!auth.darf?.bearbeiten;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Buchhaltung', href: '/buchhaltung' },
        { title: 'Kassenbuch', href: '/buchhaltung/kassen' },
        { title: kasse.name, href: `/buchhaltung/kassen/${kasse.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={kasse.name} />
            <div className="grid max-w-4xl grid-cols-[minmax(0,1fr)] gap-5 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="grid gap-1">
                        <h1 className="titel-seite">{kasse.name}</h1>
                        <p className="text-muted-foreground text-sm">
                            {[`Konto ${kasse.konto}`, kasse.verantwortlich ? `verantwortlich: ${kasse.verantwortlich}` : null]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    <label className="grid gap-1.5 text-xs font-semibold tracking-wide uppercase">
                        Geschäftsjahr
                        <select
                            value={jahr}
                            onChange={(e) => router.get(`/buchhaltung/kassen/${kasse.id}`, { jahr: e.target.value })}
                            className="feld w-auto pr-6"
                        >
                            {Object.entries(jahre).map(([id, name]) => (
                                <option key={id} value={id}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <Meldung />
                <p className="text-lg">
                    Bestand {waehrung()} <span className="font-semibold tabular-nums">{bestand}</span>
                    <span className="text-muted-foreground text-sm">
                        {' '}
                        (Anfang des Jahres {waehrung()} {eroeffnung})
                    </span>
                </p>
                {props.abgeschlossenBis && <p className="text-muted-foreground -mt-3 text-sm">Abgeschlossen bis {datum(props.abgeschlossenBis)}.</p>}
                {!offen && (
                    <p className="text-muted-foreground -mt-3 text-sm">
                        Dieses Geschäftsjahr ist abgeschlossen, darum lässt sich hier nichts mehr erfassen.
                    </p>
                )}
                {darf && offen && offenesFormular === null && (
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => setOffenesFormular('erfassen')}>Buchung erfassen</Button>
                        <Button variant="outline" onClick={() => setOffenesFormular('sturz')}>
                            Kassensturz
                        </Button>
                    </div>
                )}
                {offenesFormular === 'erfassen' && <Erfassen {...props} schliessen={() => setOffenesFormular(null)} />}
                {offenesFormular === 'sturz' && <Kassensturz {...props} schliessen={() => setOffenesFormular(null)} />}
                {/* Below sm one card per movement instead of a table that scrolls sideways. */}
                <ul className="flex flex-col gap-2 sm:hidden" aria-label={`Bewegungen ${kasse.name}`}>
                    {bewegungen.length === 0 && (
                        <li className="bg-card border px-3 py-6 text-center text-sm">Noch keine Bewegungen in diesem Jahr.</li>
                    )}
                    {bewegungen.map((b) => (
                        <li key={`${b.buchung_id}-${b.nummer}`} className="bg-card border p-3 text-sm">
                            <Link href={`/buchhaltung/buchungen/${b.buchung_id}`} className="font-medium underline-offset-4 hover:underline">
                                {b.text}
                            </Link>
                            <p className="text-muted-foreground text-xs tabular-nums">
                                {datum(b.datum)} · Nr. {b.nummer}
                                {b.gegenkonto ? ` · ${b.gegenkonto}` : ''}
                                {b.belege > 0 && (
                                    <>
                                        {' · '}
                                        <PaperclipIcon className="inline size-3.5 align-[-2px]" aria-hidden="true" />
                                        {` ${b.belege} ${b.belege === 1 ? 'Beleg' : 'Belege'}`}
                                    </>
                                )}
                            </p>
                            <dl className="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 tabular-nums">
                                {b.ein && (
                                    <>
                                        <dt className="text-xs leading-5 tracking-wider uppercase">Ein</dt>
                                        <dd className="text-right">{b.ein}</dd>
                                    </>
                                )}
                                {b.aus && (
                                    <>
                                        <dt className="text-xs leading-5 tracking-wider uppercase">Aus</dt>
                                        <dd className="text-right">{b.aus}</dd>
                                    </>
                                )}
                                <dt className="text-xs leading-5 tracking-wider uppercase">Bestand</dt>
                                <dd className="text-right">{b.bestand}</dd>
                            </dl>
                        </li>
                    ))}
                </ul>
                <div
                    className="hidden w-full max-w-full min-w-0 overflow-x-auto border sm:block"
                    role="region"
                    aria-label={`Bewegungen ${kasse.name}`}
                    tabIndex={0}
                >
                    <table className="w-full min-w-[38rem] text-sm">
                        <thead className="border-b text-xs tracking-wider uppercase">
                            <tr className="text-left">
                                <th scope="col" className="px-3 py-2 font-medium">
                                    Datum
                                </th>
                                <th scope="col" className="px-3 py-2 font-medium">
                                    Text
                                </th>
                                <th scope="col" className="px-3 py-2 text-right font-medium">
                                    Ein
                                </th>
                                <th scope="col" className="px-3 py-2 text-right font-medium">
                                    Aus
                                </th>
                                <th scope="col" className="px-3 py-2 text-right font-medium">
                                    Bestand
                                </th>
                            </tr>
                        </thead>
                        <tbody className="bg-card">
                            {bewegungen.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="px-3 py-6 text-center">
                                        Noch keine Bewegungen in diesem Jahr.
                                    </td>
                                </tr>
                            )}
                            {bewegungen.map((b) => (
                                <tr key={`${b.buchung_id}-${b.nummer}`} className="border-b last:border-0">
                                    <td className="px-3 py-2 whitespace-nowrap">{datum(b.datum)}</td>
                                    <td className="px-3 py-2">
                                        <Link href={`/buchhaltung/buchungen/${b.buchung_id}`} className="underline-offset-4 hover:underline">
                                            {b.text}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">
                                            Nr. {b.nummer}
                                            {b.gegenkonto ? ` · ${b.gegenkonto}` : ''}
                                            {b.belege > 0 && (
                                                <>
                                                    {' · '}
                                                    <PaperclipIcon className="inline size-3.5 align-[-2px]" aria-hidden="true" />
                                                    {` ${b.belege} ${b.belege === 1 ? 'Beleg' : 'Belege'}`}
                                                </>
                                            )}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">{b.ein}</td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">{b.aus}</td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">{b.bestand}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Abschluesse {...props} darf={darf} />
            </div>
        </AppLayout>
    );
}
