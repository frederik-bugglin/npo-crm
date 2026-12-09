import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = {
    konto: {
        id?: number;
        nummer: string;
        name: string;
        art: string;
        aktiv: boolean;
        kostenstelle_pflicht: boolean;
        funktionen: Record<string, number> | null;
        rolle?: string | null;
    };
    arten: Record<string, string>;
    funktionen: Record<string, string>;
    loeschbar?: boolean;
};

export default function KontoFormular({ konto, arten, funktionen, loeschbar }: Props) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const neu = !konto.id;
    const titel = neu ? 'Neues Konto' : `${konto.nummer} ${konto.name}`;
    const { data, setData, post, put, processing, errors } = useForm({
        nummer: konto.nummer,
        name: konto.name,
        art: konto.art,
        aktiv: konto.aktiv,
        kostenstelle_pflicht: konto.kostenstelle_pflicht,
        funktionen: Object.fromEntries(Object.keys(funktionen).map((f) => [f, konto.funktionen?.[f] ? String(konto.funktionen[f]) : ''])) as Record<
            string,
            string
        >,
    });
    const summe = Object.values(data.funktionen).reduce((s, p) => s + (parseInt(p || '0', 10) || 0), 0);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Buchhaltung', href: '/buchhaltung' },
        { title: 'Kontenplan', href: '/buchhaltung/konten' },
        { title: neu ? 'Neu' : konto.nummer, href: '#' },
    ];
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post('/buchhaltung/konten');
        else put(`/buchhaltung/konten/${konto.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-xl flex-col gap-4 p-4">
                <h1 className="titel-seite">{titel}</h1>
                {!neu && (
                    <p>
                        <Link href={`/buchhaltung/konten/${konto.id}/blatt`} className="text-sm underline underline-offset-4">
                            Buchungen auf diesem Konto
                        </Link>
                    </p>
                )}
                <Meldung />
                {konto.rolle && (
                    <p className="rounded-md border p-3 text-sm">
                        Auf dieses Konto bucht die App selbst ({konto.rolle}). Nummer und Bezeichnung kannst du ändern, die Art nicht.
                    </p>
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
                                inputMode="numeric"
                                pflicht
                            />
                            <Textfeld id="name" label="Bezeichnung" wert={data.name} setze={(w) => setData('name', w)} fehler={errors.name} pflicht />
                        </div>
                        {!konto.rolle && (
                            <>
                                <Auswahl
                                    id="art"
                                    label="Art"
                                    optionen={arten}
                                    wert={data.art}
                                    setze={(w) => setData('art', w)}
                                    fehler={errors.art}
                                    hinweis="Aktiven und Passiven gehen ins nächste Jahr über, Einnahmen und Ausgaben beginnen jedes Jahr bei null."
                                />
                                <Ankreuzfeld
                                    id="aktiv"
                                    label="Für neue Buchungen verwenden"
                                    wert={data.aktiv}
                                    setze={(w) => setData('aktiv', w)}
                                    hinweis="Abwählen, um ein Konto auslaufen zu lassen. Bisherige Buchungen bleiben."
                                />
                            </>
                        )}
                        {['ertrag', 'aufwand'].includes(data.art) && (
                            <Ankreuzfeld
                                id="kostenstelle_pflicht"
                                label="Beim Buchen eine Kostenstelle verlangen"
                                wert={data.kostenstelle_pflicht}
                                setze={(w) => setData('kostenstelle_pflicht', w)}
                                hinweis="Sonst ist die Kostenstelle freiwillig."
                            />
                        )}
                        {data.art === 'aufwand' && (
                            <fieldset id="funktionen" className="grid gap-2" aria-describedby="funktionen-hinweis funktionen-stand">
                                <legend className="titel-gruppe mb-1.5">Aufwand nach Funktion</legend>
                                <p id="funktionen-hinweis" className="text-muted-foreground text-sm">
                                    Für die Jahresrechnung nach Swiss GAAP FER 21: welcher Anteil dieser Ausgaben zur Leistungserbringung (dem Zweck
                                    des Vereins), zur Mittelbeschaffung oder zur Administration gehört. Ein Projekt oder Fonds mit eigener Funktion
                                    geht vor.
                                </p>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    {Object.entries(funktionen).map(([f, name]) => (
                                        <Textfeld
                                            key={f}
                                            id={`funktion-${f}`}
                                            label={`${name} (%)`}
                                            inputMode="numeric"
                                            wert={data.funktionen[f]}
                                            setze={(w) => setData('funktionen', { ...data.funktionen, [f]: w.replace(/[^0-9]/g, '') })}
                                        />
                                    ))}
                                </div>
                                {errors.funktionen ? (
                                    <p id="funktionen-stand" className="text-destructive text-sm">
                                        {errors.funktionen}
                                    </p>
                                ) : (
                                    <p id="funktionen-stand" className="text-muted-foreground text-sm" aria-live="polite">
                                        {summe === 0
                                            ? 'Noch nicht zugeordnet: zählt als Administration.'
                                            : summe === 100
                                              ? 'Zusammen 100 Prozent.'
                                              : `Zusammen ${summe} Prozent, es müssen genau 100 sein.`}
                                    </p>
                                )}
                            </fieldset>
                        )}
                    </fieldset>
                    <div className="flex flex-wrap gap-2">
                        {darf && (
                            <Button type="submit" disabled={processing}>
                                Speichern
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/buchhaltung/konten">{darf ? 'Abbrechen' : 'Zurück'}</Link>
                        </Button>
                    </div>
                </form>
                {darf && !neu && loeschbar && <Loeschbereich art="Konto" bezeichnung={titel} url={`/buchhaltung/konten/${konto.id}`} />}
            </div>
        </AppLayout>
    );
}
