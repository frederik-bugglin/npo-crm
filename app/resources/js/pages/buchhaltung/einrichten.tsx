import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Buchhaltung', href: '/buchhaltung' }];

export default function BuchhaltungEinrichten({ monate, jahr }: { monate: Record<string, string>; jahr: number }) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const { data, setData, post, processing, errors } = useForm({ jahr: String(jahr), monat: '1' });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/buchhaltung/einrichten');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buchhaltung einrichten" />
            <div className="flex max-w-xl flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Buchhaltung einrichten</h1>
                <p className="text-muted-foreground">
                    Die Buchhaltung startet mit einem Kontenplan für Vereine und Stiftungen, den du anpassen kannst. Danach erfasst du die
                    Anfangsbestände, zum Beispiel das Guthaben auf der Bank.
                </p>
                {darf ? (
                    <form onSubmit={absenden} noValidate className="grid gap-4">
                        <FehlerUebersicht fehler={errors} />
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Auswahl
                                id="monat"
                                label="Geschäftsjahr beginnt im"
                                optionen={monate}
                                wert={data.monat}
                                setze={(w) => setData('monat', w)}
                                fehler={errors.monat}
                                hinweis="Meist Januar. Lässt sich später nicht mehr ändern."
                            />
                            <Textfeld
                                id="jahr"
                                label="Erstes Geschäftsjahr"
                                wert={data.jahr}
                                setze={(w) => setData('jahr', w)}
                                fehler={errors.jahr}
                                inputMode="numeric"
                                pflicht
                                hinweis="Das Jahr, in dem die erste Buchung liegt."
                            />
                        </div>
                        <div>
                            <Button type="submit" disabled={processing}>
                                Buchhaltung einrichten
                            </Button>
                        </div>
                    </form>
                ) : (
                    <p className="rounded-md border p-3 text-sm">
                        Die Buchhaltung ist noch nicht eingerichtet. Das kann die Kasse oder die Administration tun.
                    </p>
                )}
            </div>
        </AppLayout>
    );
}
