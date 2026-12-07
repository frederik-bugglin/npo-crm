import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

type Kontakt = {
    id: number;
    vorname: string;
    nachname: string;
    email: string | null;
    ort: string | null;
    land: string;
    eintritt: string | null;
    mitgliedschaft: string;
};

type Props = {
    kontakte: Seite<Kontakt>;
    filter: ListenZustand & { mitgliedschaft: string; land: string };
    laender: Record<string, string>;
    mitgliedschaften: Record<string, string>;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kontakte', href: '/kontakte' }];

function datum(iso: string | null) {
    if (!iso) return '';
    const [jahr, monat, tag] = iso.slice(0, 10).split('-');
    return `${tag}.${monat}.${jahr}`;
}

export default function Kontakte({ kontakte, filter, laender, mitgliedschaften }: Props) {
    const darf = usePage<SharedData>().props.auth.darf;
    const spalten: Spalte<Kontakt>[] = [
        { key: 'nachname', titel: 'Name', sortierung: 'text', karte: 'titel', inhalt: (k) => `${k.nachname} ${k.vorname}` },
        {
            key: 'mitgliedschaft',
            titel: 'Mitgliedschaft',
            karte: 'marke',
            inhalt: (k) => <Badge variant="secondary">{mitgliedschaften[k.mitgliedschaft] ?? k.mitgliedschaft}</Badge>,
        },
        { key: 'email', titel: 'E-Mail', karte: 'detail', inhalt: (k) => k.email ?? '' },
        { key: 'ort', titel: 'Ort', sortierung: 'text', karte: 'detail', inhalt: (k) => [k.ort, laender[k.land]].filter(Boolean).join(', ') },
        { key: 'eintritt', titel: 'Eintritt', sortierung: 'datum', karte: 'detail', inhalt: (k) => datum(k.eintritt) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kontakte" />
            <Datenliste
                titel="Kontakte"
                einheit="Kontakte"
                basisUrl="/kontakte"
                neuHref={darf?.bearbeiten ? '/kontakte/create' : undefined}
                neuText="Neuer Kontakt"
                suchHinweis="Name, E-Mail oder Ort"
                spalten={spalten}
                filter={[
                    { key: 'mitgliedschaft', titel: 'Mitgliedschaft', optionen: mitgliedschaften },
                    { key: 'land', titel: 'Land', optionen: laender },
                ]}
                eintraege={kontakte}
                zustand={filter}
                schluessel={(k) => k.id}
                href={(k) => `/kontakte/${k.id}/edit`}
            />
        </AppLayout>
    );
}
