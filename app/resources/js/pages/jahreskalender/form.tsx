import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = {
    schritt: { id: number | null; titel: string; beschreibung: string; monat: string; aktiv: boolean; eigener: boolean };
    monate: Record<string, string>;
};

export default function Schritt({ schritt, monate }: Props) {
    const neu = !schritt.id;
    const titel = neu ? 'Eigener Schritt' : schritt.titel;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Jahreskalender', href: '/jahreskalender' },
        { title: neu ? 'Neu' : titel, href: '#' },
    ];
    const { data, setData, post, put, processing, errors } = useForm({
        titel: schritt.titel,
        beschreibung: schritt.beschreibung,
        monat: schritt.monat,
        aktiv: schritt.aktiv,
    });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post('/jahreskalender');
        else put(`/jahreskalender/${schritt.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-xl flex-col gap-6 p-4">
                <h1 className="text-xl font-semibold">{titel}</h1>
                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-4">
                    <Textfeld id="titel" label="Titel *" wert={data.titel} setze={(w) => setData('titel', w)} fehler={errors.titel} />
                    <Auswahl id="monat" label="Monat" optionen={monate} wert={data.monat} setze={(w) => setData('monat', w)} fehler={errors.monat} />
                    <Textbereich
                        id="beschreibung"
                        label="Beschreibung"
                        wert={data.beschreibung}
                        setze={(w) => setData('beschreibung', w)}
                        fehler={errors.beschreibung}
                        hinweis="Was ist in diesem Schritt zu tun? Erscheint auf der Übersicht."
                    />
                    <Ankreuzfeld id="aktiv" label="Auf der Übersicht zeigen" wert={data.aktiv} setze={(w) => setData('aktiv', w)} />
                    <div>
                        <Button type="submit" disabled={processing}>
                            Speichern
                        </Button>
                    </div>
                </form>
                {schritt.eigener && <Loeschbereich art="Schritt" bezeichnung={`«${schritt.titel}»`} url={`/jahreskalender/${schritt.id}`} />}
            </div>
        </AppLayout>
    );
}
