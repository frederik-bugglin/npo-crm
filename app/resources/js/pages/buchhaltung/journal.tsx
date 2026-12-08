import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

type Eintrag = { id: number; nummer: number; datum: string; text: string; betrag: string; konten: string; storno: boolean };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Journal', href: '/buchhaltung/journal' },
];

export default function Journal({
    buchungen,
    jahre,
    filter,
    offen,
}: {
    buchungen: Seite<Eintrag>;
    jahre: Record<string, string>;
    filter: ListenZustand;
    offen: boolean;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const spalten: Spalte<Eintrag>[] = [
        { key: 'text', titel: 'Text', karte: 'titel', inhalt: (b) => b.text },
        { key: 'betrag', titel: 'CHF', karte: 'marke', inhalt: (b) => <span className="tabular-nums">{b.betrag}</span> },
        { key: 'datum', titel: 'Datum', sortierung: 'datum', karte: 'detail', inhalt: (b) => <span className="tabular-nums">{b.datum}</span> },
        { key: 'nummer', titel: 'Nr.', karte: 'detail', inhalt: (b) => <span className="tabular-nums">{b.nummer}</span> },
        { key: 'konten', titel: 'Konten', karte: 'detail', inhalt: (b) => <span className="tabular-nums">{b.konten}</span> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Journal" />
            <Datenliste
                titel="Journal"
                einheit="Buchungen"
                basisUrl="/buchhaltung/journal"
                neuHref={darf && offen ? '/buchhaltung/buchen' : undefined}
                neuText="Neue Buchung"
                suchHinweis="Text oder Belegnummer"
                spalten={spalten}
                filter={[{ key: 'jahr', titel: 'Geschäftsjahr', optionen: jahre }]}
                eintraege={buchungen}
                zustand={filter}
                schluessel={(b) => b.id}
                href={(b) => `/buchhaltung/buchungen/${b.id}`}
            />
        </AppLayout>
    );
}
