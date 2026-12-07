import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

type Eintrag = { id: number; zeit: string; benutzer: string; aktion: string; objekt: string; felder: string };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Protokoll', href: '/protokoll' }];

export default function ProtokollSeite({ eintraege, filter }: { eintraege: Seite<Eintrag>; filter: ListenZustand }) {
    const spalten: Spalte<Eintrag>[] = [
        { key: 'objekt', titel: 'Datensatz', karte: 'titel', inhalt: (e) => e.objekt },
        { key: 'aktion', titel: 'Aktion', karte: 'marke', inhalt: (e) => e.aktion },
        { key: 'zeit', titel: 'Zeit', sortierung: 'datum', karte: 'detail', inhalt: (e) => e.zeit },
        { key: 'benutzer', titel: 'Wer', karte: 'detail', inhalt: (e) => e.benutzer },
        { key: 'felder', titel: 'Felder', karte: 'detail', inhalt: (e) => e.felder },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Protokoll" />
            <Datenliste
                titel="Protokoll"
                einheit="Einträge"
                basisUrl="/protokoll"
                suchHinweis="Name oder Art des Datensatzes"
                spalten={spalten}
                filter={[{ key: 'aktion', titel: 'Aktion', optionen: { erstellt: 'erstellt', geändert: 'geändert', gelöscht: 'gelöscht' } }]}
                eintraege={eintraege}
                zustand={filter}
                schluessel={(e) => e.id}
            />
        </AppLayout>
    );
}
