import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Textfeld } from '@/components/bausteine/felder';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = {
    typ: { id?: number; name: string; beitrag: string; zaehlt_als_spende: boolean; stimmrecht: boolean; aktiv: boolean };
    verwendet?: boolean;
};

export default function MitgliedschaftstypFormular({ typ, verwendet }: Props) {
    const neu = !typ.id;
    const titel = neu ? 'Neue Mitgliedschaftsart' : typ.name;
    const { data, setData, post, put, processing, errors } = useForm({
        name: typ.name,
        beitrag: typ.beitrag,
        zaehlt_als_spende: typ.zaehlt_als_spende,
        stimmrecht: typ.stimmrecht,
        aktiv: typ.aktiv,
    });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Mitgliedschaftsarten', href: '/mitgliedschaftstypen' },
        { title: neu ? 'Neu' : typ.name, href: '#' },
    ];
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post('/mitgliedschaftstypen');
        else put(`/mitgliedschaftstypen/${typ.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-xl flex-col gap-4 p-4">
                <h1 className="titel-seite">{titel}</h1>
                <Meldung />
                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-4">
                    <Textfeld
                        id="name"
                        label="Bezeichnung"
                        wert={data.name}
                        setze={(w) => setData('name', w)}
                        fehler={errors.name}
                        pflicht
                        hinweis="z.B. Aktivmitglied"
                    />
                    <Textfeld
                        id="beitrag"
                        label={`Jahresbeitrag (${waehrung()})`}
                        wert={data.beitrag}
                        setze={(w) => setData('beitrag', w)}
                        fehler={errors.beitrag}
                        pflicht
                        inputMode="decimal"
                        hinweis="0 für beitragsfreie Mitgliedschaften."
                    />
                    <Ankreuzfeld
                        id="zaehlt_als_spende"
                        label="Beitrag zählt als Spende"
                        wert={data.zaehlt_als_spende}
                        setze={(w) => setData('zaehlt_als_spende', w)}
                        hinweis="Zum Beispiel bei Gönnerbeiträgen ohne Gegenleistung. Der Beitrag erscheint dann auf der Spendenbescheinigung."
                    />
                    <Ankreuzfeld
                        id="stimmrecht"
                        label="Stimmrecht an der Mitgliederversammlung"
                        wert={data.stimmrecht}
                        setze={(w) => setData('stimmrecht', w)}
                        hinweis="Abwählen z.B. für Gönnerinnen und Gönner ohne Stimmrecht laut Statuten."
                    />
                    <Ankreuzfeld
                        id="aktiv"
                        label="Für neue Mitgliedschaften wählbar"
                        wert={data.aktiv}
                        setze={(w) => setData('aktiv', w)}
                        hinweis="Abwählen, um eine Art auslaufen zu lassen. Bestehende Mitgliedschaften bleiben."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            Speichern
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/mitgliedschaftstypen">Abbrechen</Link>
                        </Button>
                    </div>
                </form>
                {!neu && !verwendet && <Loeschbereich art="Mitgliedschaftsart" bezeichnung={typ.name} url={`/mitgliedschaftstypen/${typ.id}`} />}
            </div>
        </AppLayout>
    );
}
