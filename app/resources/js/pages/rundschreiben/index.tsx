import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

type Eintrag = { id: number; betreff: string; an: string; versendet: boolean; anzahl: number; datum: string };

type Props = { eintraege: Seite<Eintrag>; filter: ListenZustand };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Versand', href: '/versand' },
    { title: 'Rundschreiben', href: '/rundschreiben' },
];

export default function Rundschreiben({ eintraege, filter }: Props) {
    const spalten: Spalte<Eintrag>[] = [
        { key: 'betreff', titel: 'Betreff', karte: 'titel', inhalt: (r) => r.betreff },
        {
            key: 'status',
            titel: 'Status',
            karte: 'marke',
            inhalt: (r) => (
                <span className="inline-flex items-center gap-2">
                    <Statusfigur figur={r.versendet ? 'voll' : 'leer'} />
                    {r.versendet ? 'Versendet' : 'Entwurf'}
                </span>
            ),
        },
        { key: 'an', titel: 'An', karte: 'detail', inhalt: (r) => r.an },
        { key: 'anzahl', titel: 'Personen', zahl: true, karte: 'detail', inhalt: (r) => (r.versendet ? r.anzahl : '–') },
        { key: 'datum', titel: 'Datum', sortierung: 'datum', karte: 'detail', inhalt: (r) => datum(r.datum) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rundschreiben" />
            <Datenliste
                titel="Rundschreiben"
                einheit="Rundschreiben"
                basisUrl="/rundschreiben"
                neuHref="/rundschreiben/neu"
                neuText="Neues Rundschreiben"
                suchHinweis="Betreff"
                leerText="Schreib allen Mitgliedern oder einer Kategorie, z.B. die Einladung zur Vereinsversammlung. Wer E-Mail hat, bekommt eine E-Mail, alle anderen einen Brief."
                spalten={spalten}
                filter={[{ key: 'status', titel: 'Status', optionen: { entwurf: 'Entwurf', versendet: 'Versendet' } }]}
                eintraege={eintraege}
                zustand={filter}
                schluessel={(r) => r.id}
                href={(r) => `/rundschreiben/${r.id}`}
            />
        </AppLayout>
    );
}
