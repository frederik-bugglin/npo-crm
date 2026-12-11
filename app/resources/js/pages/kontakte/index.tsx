import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

type Kontakt = {
    id: number;
    name: string;
    typ: 'person' | 'organisation';
    email: string | null;
    plz: string | null;
    ort: string | null;
    land: string;
    mitgliedschaft: string | null;
    seit: string | null;
    letzte_zahlung: { datum: string; betrag: string } | null;
    kategorien: string[];
    erfasst: string | null;
    geaendert: string | null;
};

type Props = {
    kontakte: Seite<Kontakt>;
    naechster: { titel: string; monat: string; faellig: boolean } | null;
    filter: ListenZustand;
    optionen: {
        typen: Record<string, string>;
        laender: Record<string, string>;
        mitgliedschaften: Record<string, string>;
        kategorien: Record<string, string>;
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kontakte', href: '/kontakte' }];

// Break e-mail addresses after the @ rather than in the middle of a word.
function mail(adresse: string | null) {
    if (!adresse) return '';
    const [lokal, domain] = adresse.split('@');
    return domain ? (
        <>
            {lokal}@<wbr />
            {domain}
        </>
    ) : (
        adresse
    );
}

export default function Kontakte({ kontakte, naechster, filter, optionen }: Props) {
    const darf = usePage<SharedData>().props.auth.darf;

    const spalten: Spalte<Kontakt>[] = [
        { key: 'name', titel: 'Name', sortierung: 'text', karte: 'titel', inhalt: (k) => k.name },
        { key: 'mitgliedschaft', titel: 'Mitgliedschaft', karte: 'detail', inhalt: (k) => k.mitgliedschaft ?? '' },
        ...(Object.keys(optionen.kategorien).length > 0
            ? [
                  {
                      key: 'kategorien',
                      titel: 'Kategorien',
                      karte: 'detail' as const,
                      inhalt: (k: Kontakt) =>
                          k.kategorien.length > 0 ? (
                              <span className="flex flex-wrap gap-x-2 gap-y-1">
                                  {k.kategorien.map((n) => (
                                      <Badge key={n} variant="secondary">
                                          {n}
                                      </Badge>
                                  ))}
                              </span>
                          ) : (
                              ''
                          ),
                  },
              ]
            : []),
        { key: 'email', titel: 'E-Mail', karte: 'detail', inhalt: (k) => mail(k.email) },
        {
            key: 'ort',
            titel: 'Ort',
            sortierung: 'text',
            karte: 'detail',
            inhalt: (k) => [[k.plz, k.ort].filter(Boolean).join(' '), k.land !== 'CH' ? optionen.laender[k.land] : null].filter(Boolean).join(', '),
        },
        { key: 'seit', titel: 'Mitglied seit', karte: 'detail', inhalt: (k) => datum(k.seit) },
        { key: 'erfasst', titel: 'Erfasst', sortierung: 'datum', karte: 'aus', inhalt: (k) => datum(k.erfasst) },
        { key: 'geaendert', titel: 'Geändert', sortierung: 'datum', karte: 'aus', inhalt: (k) => datum(k.geaendert) },
        {
            key: 'letzte_zahlung',
            titel: 'Letzte Zahlung',
            karte: 'detail',
            inhalt: (k) => (k.letzte_zahlung ? `${datum(k.letzte_zahlung.datum)} · ${waehrung()} ${k.letzte_zahlung.betrag}` : ''),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kontakte" />
            {naechster && (
                <Link
                    href="/jahreskalender"
                    className="bg-foreground text-background focus-visible:outline-foreground px-rand grid gap-0.5 py-3 focus-visible:outline-2 focus-visible:-outline-offset-4"
                >
                    <span className="font-semibold underline-offset-4 hover:underline">{naechster.titel}</span>
                    <span className="text-sm tabular-nums">
                        {naechster.faellig ? 'Jetzt fällig' : 'Als Nächstes'} im Vereinsjahr, {naechster.monat}
                    </span>
                </Link>
            )}
            <Datenliste
                titel="Kontakte"
                einheit="Kontakte"
                basisUrl="/kontakte"
                neuHref={darf?.bearbeiten ? '/kontakte/create' : undefined}
                neuText="Neuer Kontakt"
                kopfAktionen={
                    darf?.bearbeiten && (
                        <Button variant="outline" asChild>
                            <Link href="/adresslisten">Adresslisten</Link>
                        </Button>
                    )
                }
                suchHinweis="Name, E-Mail, Ort"
                spalten={spalten}
                filter={[
                    { key: 'mitgliedschaft', titel: 'Mitgliedschaft', optionen: optionen.mitgliedschaften },
                    { key: 'typ', titel: 'Art', optionen: optionen.typen },
                    { key: 'land', titel: 'Land', optionen: optionen.laender },
                    ...(Object.keys(optionen.kategorien).length > 0 ? [{ key: 'kategorie', titel: 'Kategorie', optionen: optionen.kategorien }] : []),
                ]}
                eintraege={kontakte}
                zustand={filter}
                schluessel={(k) => k.id}
                href={(k) => `/kontakte/${k.id}/edit`}
                leerText={
                    darf?.verwalten
                        ? 'Die Mitgliederliste aus der bisherigen Software oder aus Excel importieren, oder den ersten Kontakt von Hand erfassen.'
                        : darf?.bearbeiten
                          ? 'Den ersten Kontakt von Hand erfassen.'
                          : undefined
                }
                leerAktionen={
                    darf?.verwalten ? (
                        <Button asChild>
                            <Link href="/umzug">Mitgliederliste importieren</Link>
                        </Button>
                    ) : undefined
                }
            />
            {darf?.bearbeiten && (
                <p className="px-rand pb-6 text-sm">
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
