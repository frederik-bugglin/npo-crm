import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Dateifeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = { arten: Record<string, string> };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Daten importieren', href: '/umzug' }];

export default function UmzugIndex({ arten }: Props) {
    const { data, setData, post, processing, errors } = useForm({ art: 'kontakte', datei: null as File | null });

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/umzug', { forceFormData: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Daten importieren" />
            <div className="grid max-w-3xl grid-cols-1 gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">Daten importieren</h1>
                    <p className="text-muted-foreground">
                        Exportiere deine Mitglieder aus der bisherigen Software oder einer Excel-Tabelle als CSV-Datei. Du ordnest danach die Spalten
                        zu und siehst vor dem Import, was neu angelegt wird.
                    </p>
                </div>
                <Meldung />
                <form onSubmit={absenden} noValidate className="grid gap-4 rounded-lg border p-4">
                    <FehlerUebersicht fehler={errors} />
                    <Auswahl
                        id="art"
                        label="Was importierst du?"
                        wert={data.art}
                        setze={(w) => setData('art', w)}
                        optionen={arten}
                        fehler={errors.art}
                    />
                    <Dateifeld
                        id="datei"
                        label="CSV-Datei"
                        pflicht
                        accept=".csv,text/csv"
                        setze={(d) => setData('datei', d)}
                        fehler={errors.datei}
                        hinweis="Höchstens 5000 Zeilen und 5 MB. In Excel: «Speichern unter» und «CSV UTF-8» wählen."
                    />
                    <div>
                        <Button type="submit" disabled={processing || !data.datei}>
                            Weiter zur Prüfung
                        </Button>
                    </div>
                </form>
                <section className="grid gap-2" aria-labelledby="hilfe-titel">
                    <h2 id="hilfe-titel" className="font-semibold">
                        Woher kommt die Datei?
                    </h2>
                    <ul className="text-muted-foreground grid list-disc gap-1 pl-5">
                        <li>Aus Webling oder ClubDesk: die Mitgliederliste als CSV oder Excel exportieren, Excel danach als CSV speichern.</li>
                        <li>
                            Aus einer eigenen Tabelle: Spaltennamen frei, die Zuordnung machst du im nächsten Schritt. Oder du startest mit der{' '}
                            <a href="/umzug/vorlage/kontakte" className="text-foreground underline">
                                Vorlage für Kontakte
                            </a>{' '}
                            oder der{' '}
                            <a href="/umzug/vorlage/spenden" className="text-foreground underline">
                                Vorlage für Spenden
                            </a>
                            .
                        </li>
                        <li>Spenden früherer Jahre importierst du nach den Kontakten. Sie werden über E-Mail oder Name und PLZ zugeordnet.</li>
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
