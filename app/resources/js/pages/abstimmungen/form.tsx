import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Gruppe, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type Frage = { text: string; erlaeuterung: string };
type Abstimmung = {
    id?: number;
    titel: string;
    datum: string;
    zeit: string;
    fragen: Frage[];
    status: 'entwurf' | 'offen' | 'beendet';
    frist_text?: string;
};
type Ergebnis = { text: string; ja: number; nein: number; enthaltung: number; angenommen: boolean };

export default function AbstimmungFormular({
    sitzung,
    abstimmung,
    stimmberechtigt = 0,
    beteiligung,
    ergebnis,
}: {
    sitzung: { id: number; titel: string; wann: string };
    abstimmung: Abstimmung;
    stimmberechtigt?: number;
    beteiligung?: { abgestimmt: number; berechtigt: number } | null;
    ergebnis?: Ergebnis[] | null;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const neu = !abstimmung.id;
    const entwurf = abstimmung.status === 'entwurf';
    const { data, setData, post, put, processing, errors, isDirty, recentlySuccessful } = useForm({
        titel: abstimmung.titel,
        datum: abstimmung.datum,
        zeit: abstimmung.zeit,
        fragen: abstimmung.fragen,
    });
    const fehler = errors as Record<string, string | undefined>;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sitzungen', href: '/sitzungen' },
        { title: sitzung.titel, href: `/sitzungen/${sitzung.id}` },
        { title: neu ? 'Neue Online-Abstimmung' : abstimmung.titel, href: '#' },
    ];
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post(`/sitzungen/${sitzung.id}/abstimmungen`);
        else put(`/abstimmungen/${abstimmung.id}`, { preserveScroll: true });
    };
    const frage = (i: number, feld: keyof Frage, wert: string) =>
        setData(
            'fragen',
            data.fragen.map((f, j) => (j === i ? { ...f, [feld]: wert } : f)),
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={neu ? 'Neue Online-Abstimmung' : abstimmung.titel} />
            <div className="flex max-w-3xl flex-col gap-8 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{neu ? 'Neue Online-Abstimmung' : abstimmung.titel}</h1>
                    <p className="text-muted-foreground text-sm">
                        Zur Sitzung «{sitzung.titel}», {sitzung.wann}
                    </p>
                </div>
                <Meldung />

                {!entwurf && beteiligung && (
                    <section aria-labelledby="stand-titel" className="grid gap-2 rounded-md border p-3">
                        <h2 id="stand-titel" className="titel-abschnitt">
                            {abstimmung.status === 'offen' ? 'Läuft' : 'Beendet'}
                        </h2>
                        <p className="text-sm">
                            {beteiligung.abgestimmt} von {beteiligung.berechtigt} haben abgestimmt.
                            {abstimmung.status === 'offen' &&
                                ` Frist: ${abstimmung.frist_text}. Das Resultat erscheint, wenn die Abstimmung beendet ist.`}
                        </p>
                        {abstimmung.status === 'offen' && darf && (
                            <div>
                                <Bestaetigen
                                    knopf="Jetzt beenden"
                                    titel="Abstimmung beenden?"
                                    text="Danach kann niemand mehr abstimmen, auch wenn die Frist noch läuft. Das Resultat wird sichtbar."
                                    ja="Beenden"
                                    ausfuehren={(fertig) =>
                                        router.post(`/abstimmungen/${abstimmung.id}/beenden`, {}, { preserveScroll: true, onFinish: fertig })
                                    }
                                />
                            </div>
                        )}
                    </section>
                )}

                {ergebnis && (
                    <section aria-labelledby="ergebnis-titel" className="grid gap-3">
                        <h2 id="ergebnis-titel" className="titel-abschnitt">
                            Resultat
                        </h2>
                        <ol className="grid gap-3">
                            {ergebnis.map((e, i) => (
                                <li key={i} className="grid gap-1 border-b pb-3">
                                    <p className="font-semibold">
                                        {i + 1}. {e.text}
                                    </p>
                                    <p className="text-sm tabular-nums">
                                        Ja {e.ja} · Nein {e.nein} · Enthaltung {e.enthaltung}
                                    </p>
                                    <p className="text-sm font-semibold">{e.angenommen ? 'Angenommen' : 'Abgelehnt'}</p>
                                </li>
                            ))}
                        </ol>
                        <p className="text-muted-foreground text-sm">
                            Angenommen heisst: mehr Ja als Nein, Enthaltungen zählen nicht. Verlangen eure Statuten ein anderes Mehr, gilt dieses.
                        </p>
                    </section>
                )}

                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-6">
                    <fieldset disabled={!darf || !entwurf} className="grid gap-6">
                        <Gruppe titel="Abstimmung">
                            <Textfeld
                                id="titel"
                                label="Titel"
                                wert={data.titel}
                                setze={(w) => setData('titel', w)}
                                fehler={errors.titel}
                                pflicht
                                className="col-span-full"
                            />
                            <Textfeld
                                id="datum"
                                label="Abstimmen bis"
                                typ="date"
                                wert={data.datum}
                                setze={(w) => setData('datum', w)}
                                fehler={errors.datum}
                                pflicht
                            />
                            <Textfeld
                                id="zeit"
                                label="Uhrzeit"
                                typ="time"
                                wert={data.zeit}
                                setze={(w) => setData('zeit', w)}
                                fehler={errors.zeit}
                                pflicht
                            />
                            <p className="text-muted-foreground col-span-full text-sm">
                                Spätestens bei Sitzungsbeginn, damit niemand online und vor Ort abstimmt.
                            </p>
                        </Gruppe>
                        <Gruppe titel="Fragen">
                            <p className="text-muted-foreground col-span-full text-sm">
                                Formuliere jede Frage so, dass sie sich mit Ja oder Nein beantworten lässt. Die Erläuterung ist freiwillig.
                            </p>
                            <ol className="col-span-full grid gap-4">
                                {data.fragen.map((f, i) => (
                                    <li key={i} className="grid gap-3 rounded-md border p-3">
                                        <Textfeld
                                            id={`frage-${i}`}
                                            label={`Frage ${i + 1}`}
                                            wert={f.text}
                                            setze={(w) => frage(i, 'text', w)}
                                            fehler={fehler[`fragen.${i}.text`]}
                                        />
                                        <Textbereich
                                            id={`frage-${i}-erlaeuterung`}
                                            label="Erläuterung"
                                            wert={f.erlaeuterung}
                                            setze={(w) => frage(i, 'erlaeuterung', w)}
                                            fehler={fehler[`fragen.${i}.erlaeuterung`]}
                                            zeilen={2}
                                        />
                                        {darf && entwurf && data.fragen.length > 1 && (
                                            <div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-muted-foreground"
                                                    onClick={() =>
                                                        setData(
                                                            'fragen',
                                                            data.fragen.filter((_, j) => j !== i),
                                                        )
                                                    }
                                                >
                                                    Entfernen<span className="sr-only">: Frage {i + 1}</span>
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ol>
                            {darf && entwurf && (
                                <div className="col-span-full">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setData('fragen', [...data.fragen, { text: '', erlaeuterung: '' }])}
                                    >
                                        Frage hinzufügen
                                    </Button>
                                </div>
                            )}
                        </Gruppe>
                    </fieldset>
                    {darf && entwurf && (
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={processing || (!neu && !isDirty)}>
                                Speichern
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={`/sitzungen/${sitzung.id}`}>{isDirty ? 'Abbrechen' : 'Zur Sitzung'}</Link>
                            </Button>
                            <Gespeichert sichtbar={!neu && recentlySuccessful && !isDirty} />
                        </div>
                    )}
                </form>

                {darf && entwurf && !neu && (
                    <section aria-labelledby="starten-titel" className="grid gap-3">
                        <h2 id="starten-titel" className="titel-abschnitt">
                            Starten
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            {stimmberechtigt > 0
                                ? `${stimmberechtigt} Personen mit Stimmrecht auf der Liste der Sitzung bekommen ihren persönlichen Link per E-Mail oder Brief. Danach lassen sich die Fragen nicht mehr ändern.`
                                : 'Auf der Liste der Sitzung ist noch niemand mit Stimmrecht. Füge zuerst Mitglieder hinzu.'}
                        </p>
                        <div>
                            <Bestaetigen
                                variante="default"
                                knopf="Abstimmung starten"
                                deaktiviert={stimmberechtigt === 0 || isDirty}
                                titel="Abstimmung starten?"
                                text={`${stimmberechtigt} Personen bekommen ihren Link. Die Fragen sind danach fest.`}
                                ja="Starten"
                                ausfuehren={(fertig) =>
                                    router.post(`/abstimmungen/${abstimmung.id}/starten`, {}, { preserveScroll: true, onFinish: fertig })
                                }
                            />
                        </div>
                    </section>
                )}
                {darf && entwurf && !neu && <Loeschbereich art="Abstimmung" bezeichnung={abstimmung.titel} url={`/abstimmungen/${abstimmung.id}`} />}
            </div>
        </AppLayout>
    );
}
