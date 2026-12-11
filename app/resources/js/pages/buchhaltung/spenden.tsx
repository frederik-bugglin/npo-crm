import { Datenliste, type ListenZustand, type Seite, type Spalte } from '@/components/bausteine/datenliste';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Spende = {
    id: number;
    datum: string;
    kontakt_id: number | null;
    name: string;
    betrag: string;
    art: string;
    zweck: string | null;
    kostenstelle: string;
    kostenstelle_name: string | null;
    aus_zweck: string | null;
    storniert: boolean;
};

type Props = {
    spenden: Seite<Spende>;
    summe: string;
    filter: ListenZustand;
    optionen: {
        jahre: Record<string, string>;
        kostenstellen: Record<string, string>;
        zuweisbar: Record<string, string>;
        zahlungsarten: Record<string, string>;
    };
    darfZuweisen: boolean;
    mitKontaktLink: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Spenden', href: '/buchhaltung/spenden' },
];

function Kostenstelle({ s, optionen }: { s: Spende; optionen: Record<string, string> }) {
    // An inactive cost centre stays selectable for the donation that already has it.
    const liste = s.kostenstelle && !optionen[s.kostenstelle] ? { ...optionen, [s.kostenstelle]: s.kostenstelle_name ?? '' } : optionen;

    return (
        <select
            aria-label={`Kostenstelle der Spende vom ${datum(s.datum)}, ${s.name}`}
            value={s.kostenstelle}
            onChange={(e) => router.put(`/spenden/${s.id}/kostenstelle`, { kostenstelle: e.target.value }, { preserveScroll: true })}
            className="feld h-9 min-w-40"
        >
            <option value="">{s.aus_zweck ? `Aus dem Zweck: ${s.aus_zweck}` : 'Keine'}</option>
            {Object.entries(liste).map(([id, name]) => (
                <option key={id} value={id}>
                    {name}
                </option>
            ))}
        </select>
    );
}

export default function Spenden({ spenden, summe, filter, optionen, darfZuweisen, mitKontaktLink }: Props) {
    const spalten: Spalte<Spende>[] = [
        { key: 'datum', titel: 'Datum', sortierung: 'datum', karte: 'detail', inhalt: (s) => datum(s.datum) },
        {
            key: 'name',
            titel: 'Spenderin/Spender',
            karte: 'titel',
            inhalt: (s) =>
                mitKontaktLink && s.kontakt_id ? (
                    <Link href={`/kontakte/${s.kontakt_id}/edit`} className="underline-offset-4 hover:underline">
                        {s.name}
                    </Link>
                ) : (
                    s.name
                ),
        },
        {
            key: 'betrag',
            titel: `Betrag (${waehrung()})`,
            zahl: true,
            sortierung: 'zahl',
            karte: 'marke',
            inhalt: (s) => (
                <span className={s.storniert ? 'tabular-nums line-through' : 'tabular-nums'}>
                    {s.betrag}
                    {s.storniert && <span className="sr-only"> (rückgebucht)</span>}
                </span>
            ),
        },
        { key: 'art', titel: 'Zahlungsart', karte: 'detail', inhalt: (s) => (s.storniert ? `${s.art}, rückgebucht` : s.art) },
        { key: 'zweck', titel: 'Zweck', karte: 'detail', inhalt: (s) => s.zweck ?? '' },
        {
            key: 'kostenstelle',
            titel: 'Kostenstelle',
            karte: 'unten',
            inhalt: (s) =>
                darfZuweisen ? (
                    <Kostenstelle s={s} optionen={optionen.zuweisbar} />
                ) : (
                    (s.kostenstelle_name ?? (s.aus_zweck ? `${s.aus_zweck} (aus dem Zweck)` : ''))
                ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Spenden" />
            <Datenliste
                titel="Spenden"
                einheit="Spenden"
                basisUrl="/buchhaltung/spenden"
                suchHinweis="Name oder Zweck"
                spalten={spalten}
                filter={[
                    { key: 'jahr', titel: 'Jahr', optionen: optionen.jahre },
                    { key: 'kostenstelle', titel: 'Kostenstelle', optionen: optionen.kostenstellen },
                    { key: 'zahlungsart', titel: 'Zahlungsart', optionen: optionen.zahlungsarten },
                ]}
                eintraege={spenden}
                zustand={filter}
                schluessel={(s) => s.id}
            />
            <p className="px-4 pb-6 text-sm">
                Summe der Auswahl ohne Rückbuchungen: {waehrung()} <span className="font-semibold tabular-nums">{summe}</span>
            </p>
        </AppLayout>
    );
}
