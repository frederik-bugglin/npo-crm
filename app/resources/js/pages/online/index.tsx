import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Dateifeld } from '@/components/bausteine/felder';
import { figurFuerOnlineSpende, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Spende = { id: number; datum: string; betrag: string; spender: string; anbieter: string; kontakt: string | null; hinweis: string | null };
type Auszahlung = { gruppe: string; text: string; brutto: string; netto: string | null };

type Props = {
    spenden: Seite<Spende>;
    filter: ListenZustand;
    optionen: { status: Record<string, string>; anbieter: Record<string, string> };
    anzahlPruefen: number;
    anzahlNeu: number;
    auszahlungen: Auszahlung[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Online-Spenden', href: '/online-spenden' }];

export default function OnlineSpenden({ spenden, filter, optionen, anzahlPruefen, anzahlNeu, auszahlungen }: Props) {
    const upload = useForm({ anbieter: '', datei: null as File | null });
    // A new key empties the file input after a successful import.
    const [feldSchluessel, setFeldSchluessel] = useState(0);
    const hochladen = (e: FormEvent) => {
        e.preventDefault();
        upload.post('/online-spenden/import', {
            forceFormData: true,
            onSuccess: () => {
                upload.setData('datei', null);
                setFeldSchluessel((k) => k + 1);
            },
        });
    };

    const spalten: Spalte<Spende>[] = [
        { key: 'spender', titel: 'Spender', karte: 'titel', inhalt: (s) => s.spender },
        { key: 'betrag', titel: waehrung(), zahl: true, karte: 'marke', inhalt: (s) => <span className="tabular-nums">{s.betrag}</span> },
        { key: 'datum', titel: 'Datum', sortierung: 'datum', karte: 'detail', inhalt: (s) => datum(s.datum) },
        { key: 'anbieter', titel: 'Anbieter', karte: 'detail', inhalt: (s) => s.anbieter },
        {
            key: 'kontakt',
            titel: filter.status === 'vorgeschlagen' ? 'Grund' : 'Kontakt',
            karte: 'detail',
            inhalt: (s) => (filter.status === 'vorgeschlagen' ? (s.hinweis ?? '') : (s.kontakt ?? '')),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Online-Spenden" />
            <div className="grid gap-4 p-4 pb-0">
                <h1 className="titel-seite">Online-Spenden</h1>
                <form onSubmit={hochladen} noValidate className="grid max-w-xl gap-3 rounded-lg border p-4">
                    <FehlerUebersicht fehler={upload.errors} />
                    <Auswahl
                        id="anbieter"
                        label="Anbieter"
                        optionen={optionen.anbieter}
                        leer="Bitte wählen"
                        wert={upload.data.anbieter}
                        setze={(w) => upload.setData('anbieter', w)}
                        fehler={upload.errors.anbieter}
                    />
                    <Dateifeld
                        key={feldSchluessel}
                        id="datei"
                        label="Export einlesen"
                        accept=".csv,text/csv"
                        setze={(d) => upload.setData('datei', d)}
                        fehler={upload.errors.datei}
                        hinweis="CSV-Export der Transaktionen, z.B. eines Monats. TWINT läuft über den jeweiligen Anbieter. Schon eingelesene Spenden werden übersprungen, erstattete storniert."
                    />
                    <div>
                        <Button type="submit" disabled={upload.processing || !upload.data.datei || !upload.data.anbieter}>
                            Einlesen
                        </Button>
                    </div>
                </form>

                {auszahlungen.length > 0 && (
                    <section aria-labelledby="auszahlungen-titel" className="grid gap-2 rounded-lg border p-4">
                        <h2 id="auszahlungen-titel" className="titel-abschnitt">
                            Auszahlungen ohne Gutschrift
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Diese Auszahlungen haben noch keine passende Gutschrift auf dem Konto. Sobald der Kontoauszug eingelesen ist, werden sie
                            erkannt, sonst ordnest du sie in der Prüfliste der Zahlungen zu.
                        </p>
                        <ul className="grid gap-1 text-sm">
                            {auszahlungen.map((a) => (
                                <li key={a.gruppe}>
                                    {a.text}: {waehrung()} <span className="tabular-nums">{a.brutto}</span>
                                    {a.netto && (
                                        <>
                                            , erwartet netto {waehrung()} <span className="tabular-nums">{a.netto}</span>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <nav aria-label="Status" className="flex flex-wrap gap-2">
                    {Object.entries(optionen.status).map(([schluessel, text]) => (
                        <Link
                            key={schluessel}
                            href={`/online-spenden?status=${schluessel}`}
                            aria-current={filter.status === schluessel ? 'page' : undefined}
                            className={cn(
                                'inline-flex items-center gap-2 rounded-none border px-3 py-1 text-sm',
                                filter.status === schluessel ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                            )}
                        >
                            <Statusfigur figur={figurFuerOnlineSpende(schluessel)} />
                            {text}
                            {schluessel === 'vorgeschlagen' && anzahlPruefen > 0 && (
                                <span className="font-semibold tabular-nums">{anzahlPruefen}</span>
                            )}
                        </Link>
                    ))}
                </nav>
                {filter.status === 'vorgeschlagen' && anzahlNeu > 0 && (
                    <div className="flex flex-wrap items-center gap-3 rounded-lg border p-4 text-sm">
                        <p className="min-w-0 flex-1">
                            {anzahlNeu === 1
                                ? '1 Spende stammt von einer Person, die noch nicht im CRM ist und zu niemandem passt.'
                                : `${anzahlNeu} Spenden stammen von Personen, die noch nicht im CRM sind und zu niemandem passen.`}
                        </p>
                        <Button variant="outline" onClick={() => router.post('/online-spenden/neue-anlegen')}>
                            Als neue Kontakte anlegen
                        </Button>
                    </div>
                )}
            </div>
            <Datenliste
                titel={optionen.status[String(filter.status)]}
                einheit="Spenden"
                basisUrl="/online-spenden"
                suchHinweis="Name, E-Mail oder Transaktions-ID"
                spalten={spalten}
                eintraege={spenden}
                zustand={filter}
                schluessel={(s) => s.id}
                href={(s) => `/online-spenden/${s.id}`}
                titelEbene={2}
            />
        </AppLayout>
    );
}
