import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { betrag } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

type Zeile = { id: number | null; nummer: string; name: string; betrag: number; vorjahr: number | null };
type Gruppe = { art: string; titel: string; konten: Zeile[]; summe: number; vorjahr: number | null };
type Fonds = { id: number; name: string; anfang: number; zugang: number; verwendung: number; ende: number };

type Props = {
    jahr: { id: number; bezeichnung: string; zeitraum: string; abgeschlossen: boolean };
    vorjahr: string | null;
    jahre: Record<string, string>;
    bericht: { gruppen: Gruppe[]; ergebnis: number; ergebnis_vorjahr: number | null };
    fonds: Fonds[];
    hindernis: string | null;
    aufhebbar: boolean;
    ungeklaert: number;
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

export default function Berichte({ jahr, vorjahr, jahre, bericht, fonds, hindernis, aufhebbar, ungeklaert }: Props) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const g = Object.fromEntries(bericht.gruppen.map((x) => [x.art, x]));
    const q = `?jahr=${jahr.id}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Jahresrechnung ${jahr.bezeichnung}`} />
            <div className="flex max-w-4xl min-w-0 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3 border-b pb-3">
                    <div>
                        <h1 className="text-3xl leading-none font-semibold tracking-tight [font-stretch:125%]">Jahresrechnung {jahr.bezeichnung}</h1>
                        <p className="mt-2 text-sm tabular-nums">
                            {jahr.zeitraum}, {jahr.abgeschlossen ? 'abgeschlossen' : 'offen'}
                        </p>
                    </div>
                    <label className="grid gap-1 text-sm font-medium">
                        Geschäftsjahr
                        <select
                            value={String(jahr.id)}
                            onChange={(e) => router.get('/buchhaltung/berichte', { jahr: e.target.value })}
                            className="border-input bg-background focus-visible:ring-ring h-10 border px-2 text-base focus-visible:ring-2 focus-visible:outline-hidden md:text-sm"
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
                        Auf «Ungeklärte Zahlungen» stehen noch CHF {chf(Math.abs(ungeklaert))}. Ordne sie vor dem Abschluss zu, sonst bleiben sie
                        ungeklärt in der Bilanz stehen.{' '}
                        <Link href="/zahlungen" className="underline underline-offset-4">
                            Zur Prüfliste
                        </Link>
                    </p>
                )}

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

                <section aria-labelledby="bilanz" className="grid gap-4">
                    <h2 id="bilanz" className="text-xl leading-none font-semibold [font-stretch:115%]">
                        Bilanz
                    </h2>
                    <div className="grid gap-6 md:grid-cols-2">
                        <Tabelle gruppe={g.aktiv} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                        <Tabelle gruppe={g.passiv} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                    </div>
                </section>

                <section aria-labelledby="erfolg" className="grid gap-4">
                    <h2 id="erfolg" className="text-xl leading-none font-semibold [font-stretch:115%]">
                        Erfolgsrechnung
                    </h2>
                    <div className="grid gap-6 md:grid-cols-2">
                        <Tabelle gruppe={g.ertrag} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                        <Tabelle gruppe={g.aufwand} jahr={jahr.bezeichnung} vorjahr={vorjahr} />
                    </div>
                    <p className="bg-foreground text-background flex flex-wrap justify-between gap-2 px-3 py-2 font-semibold tabular-nums">
                        <span>{bericht.ergebnis >= 0 ? 'Überschuss' : 'Fehlbetrag'}</span>
                        <span>
                            CHF {chf(bericht.ergebnis)}
                            {vorjahr && bericht.ergebnis_vorjahr !== null && (
                                <span className="font-normal"> (Vorjahr {chf(bericht.ergebnis_vorjahr)})</span>
                            )}
                        </span>
                    </p>
                </section>

                {fonds.length > 0 && (
                    <section aria-labelledby="fonds" className="grid gap-3">
                        <h2 id="fonds" className="text-xl leading-none font-semibold [font-stretch:115%]">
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
                                                <Link href={`/buchhaltung/kostenstellen/${f.id}`} className="underline-offset-4 hover:underline">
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

                {darf && (
                    <section aria-labelledby="abschluss" className="grid gap-2 border-t pt-4">
                        <h2 id="abschluss" className="font-semibold">
                            Abschluss
                        </h2>
                        {jahr.abgeschlossen ? (
                            <>
                                <p className="text-sm">
                                    Das Jahr ist abgeschlossen. Buchungen sind gesperrt, das Folgejahr hat die Schlussbestände übernommen.
                                </p>
                                {aufhebbar && (
                                    <div>
                                        <Button
                                            variant="outline"
                                            onClick={() => router.delete(`/buchhaltung/jahre/${jahr.id}/abschluss`, { preserveScroll: true })}
                                        >
                                            Abschluss aufheben
                                        </Button>
                                    </div>
                                )}
                            </>
                        ) : hindernis ? (
                            <p className="text-sm">{hindernis}</p>
                        ) : (
                            <>
                                <p className="text-sm">
                                    Der Abschluss sperrt das Jahr für Buchungen. Das Folgejahr beginnt mit den Beständen von Vermögen und Schulden,
                                    das Ergebnis geht ins Organisationskapital. Solange das Folgejahr offen ist, lässt sich der Abschluss aufheben.
                                </p>
                                <div>
                                    <Button onClick={() => router.post(`/buchhaltung/jahre/${jahr.id}/abschluss`, {}, { preserveScroll: true })}>
                                        Jahr {jahr.bezeichnung} abschliessen
                                    </Button>
                                </div>
                            </>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
