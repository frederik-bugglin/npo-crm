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
    konto: { id?: number; nummer: string; name: string; art: string; aktiv: boolean; kostenstelle_pflicht: boolean; rolle?: string | null };
    arten: Record<string, string>;
    loeschbar?: boolean;
};

export default function KontoFormular({ konto, arten, loeschbar }: Props) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const neu = !konto.id;
    const titel = neu ? 'Neues Konto' : `${konto.nummer} ${konto.name}`;
    const { data, setData, post, put, processing, errors } = useForm({
        nummer: konto.nummer,
        name: konto.name,
        art: konto.art,
        aktiv: konto.aktiv,
        kostenstelle_pflicht: konto.kostenstelle_pflicht,
    });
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
                <h1 className="text-xl font-semibold">{titel}</h1>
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
                                    hinweis="Vermögen und Schulden gehen ins nächste Jahr über, Einnahmen und Ausgaben beginnen jedes Jahr bei null."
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
