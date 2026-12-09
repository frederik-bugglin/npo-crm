import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Belegfeld, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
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
};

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
                        label="Betrag (CHF)"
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
    const [erfassen, setErfassen] = useState(false);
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
                    Bestand CHF <span className="font-semibold tabular-nums">{bestand}</span>
                    <span className="text-muted-foreground text-sm"> (Anfang des Jahres CHF {eroeffnung})</span>
                </p>
                {auth.darf?.bearbeiten && offen && !erfassen && (
                    <div>
                        <Button onClick={() => setErfassen(true)}>Einnahme, Ausgabe oder Bank erfassen</Button>
                    </div>
                )}
                {erfassen && <Erfassen {...props} schliessen={() => setErfassen(false)} />}
                <div className="w-full max-w-full min-w-0 overflow-x-auto border" role="region" aria-label={`Bewegungen ${kasse.name}`} tabIndex={0}>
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
            </div>
        </AppLayout>
    );
}
