import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { Textbereich } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { betrag, waehrung } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type Zeile = { id: number | null; nummer: string; name: string; betrag: number; vorjahr: number | null };
type Gruppe = { art: string; titel: string; konten: Zeile[]; summe: number; vorjahr: number | null };
type Fonds = { id: number; name: string; anfang: number; zugang: number; verwendung: number; ende: number };
type FerZeile = { key: string; titel: string; betrag: number; ebene: 0 | 1 | 2; vorjahr: number | null };
type Fer21 = {
    bilanz: { aktiven: FerZeile[]; passiven: FerZeile[] };
    betrieb: FerZeile[];
    geldfluss: FerZeile[];
    kapital: { fonds: Fonds[]; organisation: { anfang: number; ergebnis: number; ende: number } };
    ohne_funktion: number;
};

type Props = {
    jahr: { id: number; bezeichnung: string; zeitraum: string; abgeschlossen: boolean };
    vorjahr: string | null;
    jahre: Record<string, string>;
    bericht: { gruppen: Gruppe[]; ergebnis: number; ergebnis_vorjahr: number | null };
    fonds: Fonds[];
    hindernis: string | null;
    aufhebbar: boolean;
    ungeklaert: number;
    form: 'einfach' | 'fer21';
    fer21: Fer21 | null;
    texte: { anhang: string; leistungsbericht: string };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Jahresrechnung', href: '/buchhaltung/berichte' },
];

const chf = (rappen: number | null) => (rappen === null ? '' : betrag(rappen / 100));

function Tabelle({ gruppe, jahr, vorjahr }: { gruppe: Gruppe; jahr: string; vorjahr: string | null }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-72 text-sm tabular-nums">
                <caption className="pb-1 text-left font-semibold">{gruppe.titel}</caption>
                <thead className="border-b text-xs tracking-wider uppercase">
                    <tr>
                        <th scope="col" className="py-1 pr-2 text-left font-medium">
                            Konto
                        </th>
                        <th scope="col" className="py-1 pr-2 text-right font-medium whitespace-nowrap">
                            {jahr}
                        </th>
                        {vorjahr && (
                            <th scope="col" className="py-1 text-right font-medium whitespace-nowrap">
                                {vorjahr}
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody>
                    {gruppe.konten.length === 0 && (
                        <tr>
                            <td colSpan={3} className="py-1">
                                Keine Beträge.
                            </td>
                        </tr>
                    )}
                    {gruppe.konten.map((k) => (
                        <tr key={k.id ?? k.name} className="border-b">
                            <td className="py-1 pr-2">
                                {k.id ? (
                                    <Link href={`/buchhaltung/konten/${k.id}/blatt`} className="underline-offset-4 hover:underline">
                                        {k.nummer} {k.name}
                                    </Link>
                                ) : (
                                    k.name
                                )}
                            </td>
                            <td className="py-1 pr-2 text-right">{chf(k.betrag)}</td>
                            {vorjahr && <td className="py-1 text-right">{chf(k.vorjahr)}</td>}
                        </tr>
                    ))}
                    <tr className="border-b font-semibold">
                        <td className="py-1 pr-2">Total</td>
                        <td className="py-1 pr-2 text-right">{chf(gruppe.summe)}</td>
                        {vorjahr && <td className="py-1 text-right">{chf(gruppe.vorjahr)}</td>}
                    </tr>
                </tbody>
            </table>
        </div>
    );
}

function FerTabelle({ titel, zeilen, jahr, vorjahr }: { titel: string; zeilen: FerZeile[]; jahr: string; vorjahr: string | null }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-72 text-sm tabular-nums">
                <caption className="pb-1 text-left font-semibold">{titel}</caption>
                <thead className="border-b text-xs tracking-wider uppercase">
                    <tr>
                        <th scope="col" className="py-1 pr-2 text-left font-medium">
                            <span className="sr-only">Position</span>
                        </th>
                        <th scope="col" className="py-1 pr-2 text-right font-medium whitespace-nowrap">
                            {jahr}
                        </th>
                        {vorjahr && (
                            <th scope="col" className="py-1 text-right font-medium whitespace-nowrap">
                                {vorjahr}
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody>
                    {zeilen.map((z) => (
                        <tr key={z.key} className={cn('border-b', z.ebene > 0 && 'font-semibold', z.ebene === 2 && 'border-foreground border-b-2')}>
                            <td className={cn('py-1 pr-2', z.ebene === 0 && 'pl-3')}>{z.titel}</td>
                            <td className="py-1 pr-2 text-right">{chf(z.betrag)}</td>
                            {vorjahr && <td className="py-1 text-right">{chf(z.vorjahr)}</td>}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Fer21Ansicht({
    fer,
    jahr,
    vorjahr,
    texte,
    darf,
}: {
    fer: Fer21;
    jahr: Props['jahr'];
    vorjahr: string | null;
    texte: Props['texte'];
    darf: boolean;
}) {
    const { data, setData, put, processing, errors, isDirty } = useForm(texte);
    const speichern = (e: FormEvent) => {
        e.preventDefault();
        put(`/buchhaltung/jahre/${jahr.id}/texte`, { preserveScroll: true });
    };
    const o = fer.kapital.organisation;

    return (
        <>
            <p className="border p-3 text-sm">
                Darstellung nach Swiss GAAP FER 21 für gemeinnützige Organisationen. Die Zuordnung ist eine Annahme der App: Lass die erste
                Jahresrechnung in dieser Form von deiner Treuhand oder Revisionsstelle prüfen.
            </p>
            {fer.ohne_funktion > 0 && (
                <p className="border p-3 text-sm">
                    Ausgaben von {waehrung()} {chf(fer.ohne_funktion)} haben noch keine Funktion und zählen darum als Administration. Lege sie im{' '}
                    <Link href="/buchhaltung/konten" className="underline underline-offset-4">
                        Kontenplan
                    </Link>{' '}
                    pro Aufwandskonto fest.
                </p>
            )}
            <section aria-labelledby="fer-bilanz" className="grid gap-4">
                <h2 id="fer-bilanz" className="titel-abschnitt">
                    Bilanz
                </h2>
                <div className="grid gap-6 md:grid-cols-2">
                    <FerTabelle titel="Aktiven" zeilen={fer.bilanz.aktiven} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                    <FerTabelle titel="Passiven" zeilen={fer.bilanz.passiven} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                </div>
            </section>
            <section aria-labelledby="fer-betrieb" className="grid gap-4">
                <h2 id="fer-betrieb" className="titel-abschnitt">
                    Betriebsrechnung
                </h2>
                <FerTabelle titel="Ertrag und Aufwand nach Funktion" zeilen={fer.betrieb} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
            </section>
            <section aria-labelledby="fer-geld" className="grid gap-4">
                <h2 id="fer-geld" className="titel-abschnitt">
                    Geldflussrechnung
                </h2>
                <FerTabelle titel="Veränderung der flüssigen Mittel" zeilen={fer.geldfluss} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
            </section>
            <section aria-labelledby="fer-kapital" className="grid gap-3">
                <h2 id="fer-kapital" className="titel-abschnitt">
                    Rechnung über die Veränderung des Kapitals
                </h2>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[32rem] text-sm tabular-nums">
                        <thead className="border-b text-xs tracking-wider uppercase">
                            <tr>
                                {['Kapital', 'Anfang', 'Zuweisung', 'Verwendung', 'Ende'].map((t, i) => (
                                    <th key={t} scope="col" className={`py-1 pr-2 font-medium ${i ? 'text-right' : 'text-left'}`}>
                                        {t}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {fer.kapital.fonds.map((f) => (
                                <tr key={f.id} className="border-b">
                                    <td className="py-1 pr-2">{f.name}</td>
                                    <td className="py-1 pr-2 text-right">{chf(f.anfang)}</td>
                                    <td className="py-1 pr-2 text-right">{chf(f.zugang)}</td>
                                    <td className="py-1 pr-2 text-right">{chf(f.verwendung)}</td>
                                    <td className="py-1 pr-2 text-right">{chf(f.ende)}</td>
                                </tr>
                            ))}
                            <tr className="border-b font-semibold">
                                <td className="py-1 pr-2">Organisationskapital</td>
                                <td className="py-1 pr-2 text-right">{chf(o.anfang)}</td>
                                <td className="py-1 pr-2 text-right">{chf(o.ergebnis)}</td>
                                <td className="py-1 pr-2 text-right"></td>
                                <td className="py-1 pr-2 text-right">{chf(o.ende)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section aria-labelledby="fer-texte" className="grid gap-3">
                <h2 id="fer-texte" className="titel-abschnitt">
                    Anhang und Leistungsbericht
                </h2>
                <form onSubmit={speichern} noValidate className="grid gap-4">
                    <fieldset disabled={!darf} className="grid gap-4">
                        <Textbereich
                            id="anhang"
                            label="Anhang"
                            zeilen={6}
                            hinweis="Grundsätze der Rechnungslegung, Erläuterungen zu Positionen, Entschädigungen des Vorstands, Ereignisse nach dem Bilanzstichtag."
                            wert={data.anhang}
                            setze={(w) => setData('anhang', w)}
                            fehler={errors.anhang}
                        />
                        <Textbereich
                            id="leistungsbericht"
                            label="Leistungsbericht"
                            zeilen={6}
                            hinweis="Zweck, Ziele und was im Jahr erreicht wurde, Organe und Mitarbeitende."
                            wert={data.leistungsbericht}
                            setze={(w) => setData('leistungsbericht', w)}
                            fehler={errors.leistungsbericht}
                        />
                    </fieldset>
                    {darf && (
                        <div>
                            <Button type="submit" variant="outline" disabled={processing || !isDirty}>
                                Texte speichern
                            </Button>
                        </div>
                    )}
                </form>
            </section>
        </>
    );
}

export default function Berichte({ jahr, vorjahr, jahre, bericht, fonds, hindernis, aufhebbar, ungeklaert, form, fer21, texte }: Props) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const g = Object.fromEntries(bericht.gruppen.map((x) => [x.art, x]));
    const q = `?jahr=${jahr.id}${form === 'fer21' ? '&form=fer21' : ''}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Jahresrechnung ${jahr.bezeichnung}`} />
            <div className="flex max-w-4xl min-w-0 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3 border-b pb-3">
                    <div>
                        <h1 className="titel-seite">Jahresrechnung {jahr.bezeichnung}</h1>
                        <p className="mt-2 text-sm tabular-nums">
                            {jahr.zeitraum}, {jahr.abgeschlossen ? 'abgeschlossen' : 'offen'}
                        </p>
                    </div>
                    <label className="grid gap-1.5 text-xs font-semibold tracking-wide uppercase">
                        Geschäftsjahr
                        <select
                            value={String(jahr.id)}
                            onChange={(e) => router.get('/buchhaltung/berichte', { jahr: e.target.value, ...(form === 'fer21' ? { form } : {}) })}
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

                {ungeklaert !== 0 && (
                    <p className="border p-3 text-sm">
                        Auf «Ungeklärte Zahlungen» stehen noch {waehrung()} {chf(Math.abs(ungeklaert))}. Ordne sie vor dem Abschluss zu, sonst bleiben
                        sie ungeklärt in der Bilanz stehen.{' '}
                        <Link href="/zahlungen" className="underline underline-offset-4">
                            Zur Prüfliste
                        </Link>
                    </p>
                )}

                <nav aria-label="Darstellung" className="flex flex-wrap items-center gap-2 text-sm">
                    {(
                        [
                            ['einfach', 'Einfach'],
                            ['fer21', 'Swiss GAAP FER 21'],
                        ] as const
                    ).map(([wert, name]) => (
                        <Link
                            key={wert}
                            href={`/buchhaltung/berichte?jahr=${jahr.id}${wert === 'fer21' ? '&form=fer21' : ''}`}
                            aria-current={form === wert ? 'page' : undefined}
                            className={cn('border px-3 py-1', form === wert ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted')}
                        >
                            {name}
                        </Link>
                    ))}
                    <span className="text-muted-foreground">Swiss GAAP FER 21 brauchen ZEWO-zertifizierte und grössere Organisationen.</span>
                </nav>

                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="secondary">
                        <a href={`/buchhaltung/berichte/pdf${q}`}>Jahresrechnung als PDF</a>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={`/buchhaltung/berichte/journal.csv${q}`}>Journal als CSV</a>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={`/buchhaltung/berichte/salden.csv${q}`}>Saldenliste als CSV</a>
                    </Button>
                </div>

                {form === 'fer21' && fer21 && <Fer21Ansicht fer={fer21} jahr={jahr} vorjahr={vorjahr} texte={texte} darf={!!darf} />}

                {form === 'einfach' && (
                    <>
                        <section aria-labelledby="bilanz" className="grid gap-4">
                            <h2 id="bilanz" className="titel-abschnitt">
                                Bilanz
                            </h2>
                            <div className="grid gap-6 md:grid-cols-2">
                                <Tabelle gruppe={g.aktiv} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                                <Tabelle gruppe={g.passiv} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                            </div>
                        </section>

                        <section aria-labelledby="erfolg" className="grid gap-4">
                            <h2 id="erfolg" className="titel-abschnitt">
                                Erfolgsrechnung
                            </h2>
                            <div className="grid gap-6 md:grid-cols-2">
                                <Tabelle gruppe={g.ertrag} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                                <Tabelle gruppe={g.aufwand} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                            </div>
                            <p className="bg-foreground text-background flex flex-wrap justify-between gap-2 px-3 py-2 font-semibold tabular-nums">
                                <span>{bericht.ergebnis >= 0 ? 'Überschuss' : 'Fehlbetrag'}</span>
                                <span>
                                    {waehrung()} {chf(bericht.ergebnis)}
                                    {vorjahr && bericht.ergebnis_vorjahr !== null && (
                                        <span className="font-normal"> (Vorjahr {chf(bericht.ergebnis_vorjahr)})</span>
                                    )}
                                </span>
                            </p>
                        </section>

                        {fonds.length > 0 && (
                            <section aria-labelledby="fonds" className="grid gap-3">
                                <h2 id="fonds" className="titel-abschnitt">
                                    Zweckgebundene Fonds
                                </h2>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[32rem] text-sm tabular-nums">
                                        <thead className="border-b text-xs tracking-wider uppercase">
                                            <tr>
                                                {['Fonds', 'Anfang', 'Zugang', 'Verwendung', 'Ende'].map((t, i) => (
                                                    <th key={t} scope="col" className={`py-1 pr-2 font-medium ${i ? 'text-right' : 'text-left'}`}>
                                                        {t}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {fonds.map((f) => (
                                                <tr key={f.id} className="border-b">
                                                    <td className="py-1 pr-2">
                                                        <Link
                                                            href={`/buchhaltung/kostenstellen/${f.id}`}
                                                            className="underline-offset-4 hover:underline"
                                                        >
                                                            {f.name}
                                                        </Link>
                                                    </td>
                                                    <td className="py-1 pr-2 text-right">{chf(f.anfang)}</td>
                                                    <td className="py-1 pr-2 text-right">{chf(f.zugang)}</td>
                                                    <td className="py-1 pr-2 text-right">{chf(f.verwendung)}</td>
                                                    <td className="py-1 pr-2 text-right font-semibold">{chf(f.ende)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        )}
                    </>
                )}

                {darf && (
                    <section aria-labelledby="abschluss" className="grid gap-2 border-t pt-4">
                        <h2 id="abschluss" className="titel-abschnitt">
                            Abschluss
                        </h2>
                        {jahr.abgeschlossen ? (
                            <>
                                <p className="text-sm">
                                    Das Jahr ist abgeschlossen. Buchungen sind gesperrt, das Folgejahr hat die Schlussbestände übernommen.
                                </p>
                                {aufhebbar && (
                                    <div>
                                        <Bestaetigen
                                            knopf="Abschluss aufheben…"
                                            titel={`Abschluss ${jahr.bezeichnung} aufheben?`}
                                            text="Das Jahr ist danach wieder offen für Buchungen. Die Anfangsbestände des Folgejahres werden beim nächsten Abschluss neu gesetzt."
                                            ja="Aufheben"
                                            ausfuehren={(fertig) =>
                                                router.delete(`/buchhaltung/jahre/${jahr.id}/abschluss`, { preserveScroll: true, onFinish: fertig })
                                            }
                                        />
                                    </div>
                                )}
                            </>
                        ) : hindernis ? (
                            <p className="text-sm">{hindernis}</p>
                        ) : (
                            <>
                                <p className="text-sm">
                                    Der Abschluss sperrt das Jahr für Buchungen. Das Folgejahr beginnt mit den Beständen der Aktiven und Passiven, das
                                    Ergebnis geht ins Organisationskapital. Solange das Folgejahr offen ist, lässt sich der Abschluss aufheben.
                                </p>
                                <div>
                                    <Bestaetigen
                                        knopf={`Jahr ${jahr.bezeichnung} abschliessen…`}
                                        variante="default"
                                        titel={`Jahr ${jahr.bezeichnung} abschliessen?`}
                                        text={`Das Jahr ist danach für Buchungen gesperrt, das Ergebnis von ${waehrung()} ${chf(bericht.ergebnis)} geht ins Organisationskapital. Solange das Folgejahr offen ist, lässt sich der Abschluss aufheben.`}
                                        ja="Abschliessen"
                                        ausfuehren={(fertig) =>
                                            router.post(`/buchhaltung/jahre/${jahr.id}/abschluss`, {}, { preserveScroll: true, onFinish: fertig })
                                        }
                                    />
                                </div>
                            </>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
