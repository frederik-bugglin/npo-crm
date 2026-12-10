import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Dateifeld } from '@/components/bausteine/felder';
import { figurFuerZahlung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Buchung = {
    id: number;
    valuta: string;
    betrag: string;
    gegenpartei: string;
    kontakt: string | null;
    hinweis: string | null;
    mitteilung: string | null;
};

type Props = {
    buchungen: Seite<Buchung>;
    filter: ListenZustand;
    optionen: { status: Record<string, string> };
    anzahlPruefen: number;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Zahlungen', href: '/zahlungen' }];

export default function Zahlungen({ buchungen, filter, optionen, anzahlPruefen }: Props) {
    const upload = useForm({ datei: null as File | null });
    // A new key empties the file input after a successful import.
    const [feldSchluessel, setFeldSchluessel] = useState(0);
    const hochladen = (e: FormEvent) => {
        e.preventDefault();
        upload.post('/zahlungen/import', {
            forceFormData: true,
            onSuccess: () => {
                upload.reset();
                setFeldSchluessel((k) => k + 1);
            },
        });
    };

    const spalten: Spalte<Buchung>[] = [
        { key: 'gegenpartei', titel: 'Von / an', karte: 'titel', inhalt: (b) => b.gegenpartei },
        { key: 'betrag', titel: waehrung(), zahl: true, karte: 'marke', inhalt: (b) => <span className="tabular-nums">{b.betrag}</span> },
        { key: 'valuta', titel: 'Valuta', sortierung: 'datum', karte: 'detail', inhalt: (b) => datum(b.valuta) },
        { key: 'kontakt', titel: 'Kontakt', karte: 'detail', inhalt: (b) => b.kontakt ?? '' },
        {
            key: 'hinweis',
            titel: filter.status === 'vorgeschlagen' ? 'Grund' : 'Mitteilung',
            karte: 'detail',
            inhalt: (b) => b.hinweis ?? b.mitteilung ?? '',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Zahlungen" />
            <div className="grid gap-4 p-4 pb-0">
                <h1 className="titel-seite">Zahlungen</h1>
                <form onSubmit={hochladen} noValidate className="grid max-w-xl gap-3 rounded-lg border p-4">
                    <FehlerUebersicht fehler={upload.errors} />
                    <Dateifeld
                        key={feldSchluessel}
                        id="datei"
                        label="Kontoauszug einlesen"
                        accept=".xml,application/xml,text/xml"
                        setze={(d) => upload.setData('datei', d)}
                        fehler={upload.errors.datei}
                        hinweis="camt.053 oder camt.054 aus dem E-Banking. Schon eingelesene Buchungen werden übersprungen."
                    />
                    <div>
                        <Button type="submit" disabled={upload.processing || !upload.data.datei}>
                            Einlesen
                        </Button>
                    </div>
                </form>
                <nav aria-label="Status" className="flex flex-wrap gap-2">
                    {Object.entries(optionen.status).map(([schluessel, text]) => (
                        <Link
                            key={schluessel}
                            href={`/zahlungen?status=${schluessel}`}
                            aria-current={filter.status === schluessel ? 'page' : undefined}
                            className={cn(
                                'inline-flex items-center gap-2 rounded-none border px-3 py-1 text-sm',
                                filter.status === schluessel ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                            )}
                        >
                            <Statusfigur figur={figurFuerZahlung(schluessel)} />
                            {text}
                            {schluessel === 'vorgeschlagen' && anzahlPruefen > 0 && (
                                <span className="font-semibold tabular-nums">{anzahlPruefen}</span>
                            )}
                        </Link>
                    ))}
                </nav>
            </div>
            <Datenliste
                titel={optionen.status[String(filter.status)]}
                einheit="Buchungen"
                basisUrl="/zahlungen"
                suchHinweis="Name, Mitteilung oder Referenz"
                spalten={spalten}
                eintraege={buchungen}
                zustand={filter}
                schluessel={(b) => b.id}
                href={(b) => `/zahlungen/${b.id}`}
                titelEbene={2}
            />
        </AppLayout>
    );
}
