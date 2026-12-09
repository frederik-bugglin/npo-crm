import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type Kostenstelle = { id?: number; nummer: string; name: string; art: string; beginn: string; ende: string; aktiv: boolean; funktion: string };
type Auswertung = { jahr: string; jahre: Record<string, string>; einnahmen: string; ausgaben: string; ergebnis: string } | null;

export default function KostenstelleFormular({
    kostenstelle,
    arten,
    funktionen,
    loeschbar,
    auswertung,
}: {
    kostenstelle: Kostenstelle;
    arten: Record<string, string>;
    funktionen: Record<string, string>;
    loeschbar?: boolean;
    auswertung?: Auswertung;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const neu = !kostenstelle.id;
    const titel = neu ? 'Neue Kostenstelle' : [kostenstelle.nummer, kostenstelle.name].filter(Boolean).join(' ');
    const { data, setData, post, put, processing, errors } = useForm({ ...kostenstelle });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Buchhaltung', href: '/buchhaltung' },
        { title: 'Kostenstellen', href: '/buchhaltung/kostenstellen' },
        { title: neu ? 'Neu' : kostenstelle.name, href: '#' },
    ];
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post('/buchhaltung/kostenstellen');
        else put(`/buchhaltung/kostenstellen/${kostenstelle.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-xl flex-col gap-4 p-4">
                <h1 className="titel-seite">{titel}</h1>
                <Meldung />

                {auswertung && (
                    <section aria-labelledby="ergebnis-titel" className="grid gap-3 rounded-md border p-3">
                        <div className="flex flex-wrap items-end justify-between gap-2">
                            <h2 id="ergebnis-titel" className="titel-abschnitt">
                                Ergebnis
                            </h2>
                            <label className="grid gap-1.5 text-xs font-semibold tracking-wide uppercase">
                                Geschäftsjahr
                                <select
                                    value={auswertung.jahr}
                                    onChange={(e) => router.get(`/buchhaltung/kostenstellen/${kostenstelle.id}`, { jahr: e.target.value })}
                                    className="feld w-auto pr-6"
                                >
                                    {Object.entries(auswertung.jahre).map(([id, name]) => (
                                        <option key={id} value={id}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
                            <dt>Einnahmen</dt>
                            <dd className="text-right tabular-nums">{auswertung.einnahmen}</dd>
                            <dt>Ausgaben</dt>
                            <dd className="text-right tabular-nums">{auswertung.ausgaben}</dd>
                            <dt className="border-t pt-1 font-medium">Ergebnis {waehrung()}</dt>
                            <dd className="border-t pt-1 text-right font-medium tabular-nums">{auswertung.ergebnis}</dd>
                        </dl>
                        <Link
                            href={`/buchhaltung/journal?jahr=${auswertung.jahr}&kostenstelle=${kostenstelle.id}`}
                            className="text-sm underline underline-offset-4"
                        >
                            Buchungen dieser Kostenstelle
                        </Link>
                    </section>
                )}

                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-4">
                    <fieldset disabled={!darf} className="grid gap-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-[8rem_1fr]">
                            <Textfeld
                                id="nummer"
                                label="Nummer"
                                wert={data.nummer}
                                setze={(w) => setData('nummer', w)}
                                fehler={errors.nummer}
                                hinweis="Freiwillig"
                            />
                            <Textfeld id="name" label="Bezeichnung" wert={data.name} setze={(w) => setData('name', w)} fehler={errors.name} pflicht />
                        </div>
                        <Auswahl
                            id="art"
                            label="Art"
                            optionen={arten}
                            wert={data.art}
                            setze={(w) => setData('art', w)}
                            fehler={errors.art}
                            hinweis={
                                data.art === 'fonds'
                                    ? 'Für Spenden mit festem Zweck. Einnahmen und Ausgaben des Fonds zeigt die Jahresrechnung separat.'
                                    : undefined
                            }
                        />
                        <Auswahl
                            id="funktion"
                            label="Funktion der Ausgaben"
                            optionen={funktionen}
                            leer="Wie beim Konto"
                            wert={data.funktion}
                            setze={(w) => setData('funktion', w)}
                            fehler={errors.funktion}
                            hinweis="Für die Jahresrechnung nach Swiss GAAP FER 21. Ein Projekt zählt meist ganz zur Leistungserbringung."
                        />
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Textfeld
                                id="beginn"
                                label="Beginn"
                                typ="date"
                                wert={data.beginn}
                                setze={(w) => setData('beginn', w)}
                                fehler={errors.beginn}
                            />
                            <Textfeld id="ende" label="Ende" typ="date" wert={data.ende} setze={(w) => setData('ende', w)} fehler={errors.ende} />
                        </div>
                        <p className="text-muted-foreground -mt-2 text-sm">
                            Leer lassen, wenn die Kostenstelle keine feste Laufzeit hat. Ausserhalb der Laufzeit lässt sich nicht darauf buchen.
                        </p>
                        <Ankreuzfeld
                            id="aktiv"
                            label="Für neue Buchungen verwenden"
                            wert={data.aktiv}
                            setze={(w) => setData('aktiv', w)}
                            hinweis="Abwählen, wenn sie abgeschlossen ist. Bisherige Buchungen bleiben."
                        />
                    </fieldset>
                    <div className="flex flex-wrap gap-2">
                        {darf && (
                            <Button type="submit" disabled={processing}>
                                Speichern
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/buchhaltung/kostenstellen">{darf ? 'Abbrechen' : 'Zurück'}</Link>
                        </Button>
                    </div>
                </form>
                {darf && !neu && loeschbar && (
                    <Loeschbereich art="Kostenstelle" bezeichnung={titel} url={`/buchhaltung/kostenstellen/${kostenstelle.id}`} />
                )}
            </div>
        </AppLayout>
    );
}
