import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

type Kontakt = {
    id: number;
    name: string;
    typ: 'person' | 'organisation';
    email: string | null;
    ort: string | null;
    land: string;
    mitgliedschaft: string | null;
    seit: string | null;
};

type Props = {
    kontakte: Seite<Kontakt>;
    filter: ListenZustand;
    optionen: { typen: Record<string, string>; laender: Record<string, string>; mitgliedschaften: Record<string, string> };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kontakte', href: '/kontakte' }];

export default function Kontakte({ kontakte, filter, optionen }: Props) {
    const darf = usePage<SharedData>().props.auth.darf;

    const spalten: Spalte<Kontakt>[] = [
        { key: 'name', titel: 'Name', sortierung: 'text', karte: 'titel', inhalt: (k) => k.name },
        {
            key: 'mitgliedschaft',
            titel: 'Mitgliedschaft',
            karte: 'marke',
            inhalt: (k) => (k.mitgliedschaft ? <Badge variant="secondary">{k.mitgliedschaft}</Badge> : null),
        },
        { key: 'email', titel: 'E-Mail', karte: 'detail', inhalt: (k) => k.email ?? '' },
        {
            key: 'ort',
            titel: 'Ort',
            sortierung: 'text',
            karte: 'detail',
            inhalt: (k) => [k.ort, k.land !== 'CH' ? optionen.laender[k.land] : null].filter(Boolean).join(', '),
        },
        { key: 'seit', titel: 'Mitglied seit', karte: 'detail', inhalt: (k) => datum(k.seit) },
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
                    { key: 'mitgliedschaft', titel: 'Mitgliedschaft', optionen: optionen.mitgliedschaften },
                    { key: 'typ', titel: 'Art', optionen: optionen.typen },
                    { key: 'land', titel: 'Land', optionen: optionen.laender },
                ]}
                eintraege={kontakte}
                zustand={filter}
                schluessel={(k) => k.id}
                href={(k) => `/kontakte/${k.id}/edit`}
            />
            {darf?.bearbeiten && (
                <p className="text-muted-foreground px-4 pb-6 text-sm">
                    <Link href="/kontakte/create?typ=organisation" className="underline">
                        Organisation erfassen
                    </Link>
                    {' · '}
                    <Link href="/dubletten" className="underline">
                        Doppelte Kontakte finden
                    </Link>
                </p>
            )}
        </AppLayout>
    );
}
