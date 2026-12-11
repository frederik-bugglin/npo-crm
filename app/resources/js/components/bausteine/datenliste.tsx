import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Link, router } from '@inertiajs/react';
import {
    ArrowDownIcon as ArrowDown,
    ArrowUpIcon as ArrowUp,
    ArrowsDownUpIcon as ArrowUpDown,
    CaretRightIcon as ChevronRight,
    MagnifyingGlassIcon as Search,
    SlidersHorizontalIcon as SlidersHorizontal,
} from '@phosphor-icons/react';
import { FormEvent, ReactNode, useEffect, useState } from 'react';
import { Meldung } from './meldung';

// One column definition drives both layouts: the table (from md up) and the card (below md).
export type Spalte<T> = {
    key: string;
    titel: string;
    inhalt: (eintrag: T) => ReactNode;
    // Sortable columns get a clickable header and appear in the mobile sort select.
    sortierung?: 'text' | 'datum' | 'zahl';
    // Amounts stand right-aligned in the table, so decimal points line up.
    zahl?: boolean;
    // Where the value appears on the card: as card title, as badge next to it, as a labelled detail,
    // full width at the bottom, or not at all.
    karte?: 'titel' | 'marke' | 'detail' | 'unten' | 'aus';
};

export type Filter = { key: string; titel: string; optionen: Record<string, string> };

export type Seite<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type ListenZustand = { q: string; sort: string; dir: 'asc' | 'desc'; pro_seite: number } & Record<string, string | number>;

type Props<T> = {
    titel: string;
    // Plural noun for counts and empty states, e.g. "Kontakte".
    einheit: string;
    basisUrl: string;
    neuHref?: string;
    neuText?: string;
    // Further actions beside the title, left of neuHref.
    kopfAktionen?: ReactNode;
    suchHinweis: string;
    spalten: Spalte<T>[];
    filter?: Filter[];
    eintraege: Seite<T>;
    zustand: ListenZustand;
    schluessel: (eintrag: T) => string | number;
    // Every row and card opens this target; it is the main action of the list. Without it the list is read-only.
    href?: (eintrag: T) => string;
    // 2 when the page already has its own h1 above the list.
    titelEbene?: 1 | 2;
    // Shown while the list is still empty (no search, no filter): what to do first.
    leerText?: string;
    // Further first actions next to neuHref in the empty list, e.g. an import link.
    leerAktionen?: ReactNode;
};

// Radix Select cannot hold an empty value, so "all" stands for "no filter".
const ALLE = 'alle';

function seitenText(label: string) {
    if (label.includes('Previous') || label.includes('&laquo;')) return 'Zurück';
    if (label.includes('Next') || label.includes('&raquo;')) return 'Weiter';
    return label;
}

function richtungText(sortierung: 'text' | 'datum' | 'zahl', dir: 'asc' | 'desc') {
    if (sortierung === 'datum') return dir === 'asc' ? 'älteste zuerst' : 'neueste zuerst';
    if (sortierung === 'zahl') return dir === 'asc' ? 'kleinste zuerst' : 'grösste zuerst';
    return dir === 'asc' ? 'A–Z' : 'Z–A';
}

function Auswahl({
    id,
    titel,
    wert,
    optionen,
    onChange,
    className,
}: {
    id: string;
    titel: string;
    wert: string;
    optionen: Record<string, string>;
    onChange: (wert: string) => void;
    className?: string;
}) {
    return (
        <div className="grid gap-1">
            <Label id={`${id}-label`}>{titel}</Label>
            <Select value={wert} onValueChange={onChange}>
                <SelectTrigger className={className} aria-labelledby={`${id}-label`}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {Object.entries(optionen).map(([w, text]) => (
                        <SelectItem key={w} value={w}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

export function Datenliste<T>({
    titel,
    einheit,
    basisUrl,
    neuHref,
    neuText = 'Neu',
    kopfAktionen,
    suchHinweis,
    spalten,
    filter = [],
    eintraege,
    zustand,
    schluessel,
    href,
    titelEbene = 1,
    leerText,
    leerAktionen,
}: Props<T>) {
    const [q, setQ] = useState(zustand.q);
    const [filterOffen, setFilterOffen] = useState(false);
    const laedt = useLaden(basisUrl);

    const sortierbar = spalten.filter((s) => s.sortierung);
    const aktiveFilter = filter.filter((f) => zustand[f.key]).length;
    const titelSpalte = spalten.find((s) => s.karte === 'titel') ?? spalten[0];
    const marken = spalten.filter((s) => s.karte === 'marke');
    const details = spalten.filter((s) => s.karte === 'detail');
    const unten = spalten.filter((s) => s.karte === 'unten');
    const aktiveSpalte = sortierbar.find((s) => s.key === zustand.sort);

    const laden = (aenderung: Partial<ListenZustand>) => {
        const neu = { ...zustand, q, ...aenderung };
        const parameter = Object.fromEntries(Object.entries(neu).filter(([, wert]) => wert !== '' && wert !== ALLE));
        router.get(basisUrl, parameter, { preserveState: true, preserveScroll: true });
    };

    const gesetzteFilter = filter.filter((f) => zustand[f.key] && zustand[f.key] !== ALLE);
    const zuruecksetzen = () => {
        setQ('');
        laden({ q: '', page: 1, ...Object.fromEntries(filter.map((f) => [f.key, ALLE])) });
    };

    const suchen = (event: FormEvent) => {
        event.preventDefault();
        laden({ q });
    };

    const sortOptionen = Object.fromEntries(
        sortierbar.flatMap((s) => (['asc', 'desc'] as const).map((dir) => [`${s.key}-${dir}`, `${s.titel}, ${richtungText(s.sortierung!, dir)}`])),
    );

    return (
        // The list is its own wide page frame; cards turn into a table once the frame (not the window) has room.
        <div className="seite seite-breit flex flex-col gap-4">
            <div className="flex flex-wrap items-end justify-between gap-2 border-b pb-3">
                <div className="flex items-baseline gap-3">
                    {titelEbene === 1 ? <h1 className="titel-seite">{titel}</h1> : <h2 className="titel-abschnitt">{titel}</h2>}
                    <span className="text-muted-foreground text-2xl font-extrabold font-stretch-75% tabular-nums">{eintraege.total}</span>
                </div>
                {(kopfAktionen || neuHref) && (
                    <div className="flex flex-wrap gap-2">
                        {kopfAktionen}
                        {neuHref && (
                            <Button asChild>
                                <Link href={neuHref}>{neuText}</Link>
                            </Button>
                        )}
                    </div>
                )}
            </div>

            <Meldung />

            <search className="flex flex-col gap-3 @3xl:flex-row @3xl:flex-wrap @3xl:items-end">
                <form onSubmit={suchen} className="flex items-end gap-2 @3xl:w-80">
                    <div className="grid min-w-0 flex-1 gap-1">
                        <Label htmlFor="suche">Suche</Label>
                        <Input id="suche" type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={suchHinweis} />
                    </div>
                    <Button type="submit" variant="secondary" aria-label="Suchen" className="@max-3xl:w-10 @max-3xl:px-0">
                        <Search className="@3xl:hidden" aria-hidden="true" />
                        <span className="@max-3xl:hidden">Suchen</span>
                    </Button>
                </form>

                {/* In a narrow frame the filters fold away behind a toggle; in a wide one they are always visible. */}
                <div className="flex items-center justify-between gap-2 @3xl:hidden">
                    <p className="text-sm tabular-nums" aria-live="polite">
                        {eintraege.total} {einheit}
                        {eintraege.total > 0 && `, ${eintraege.from} bis ${eintraege.to}`}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="shrink-0"
                        aria-expanded={filterOffen}
                        aria-controls="listen-filter"
                        onClick={() => setFilterOffen(!filterOffen)}
                    >
                        <SlidersHorizontal className="size-4" aria-hidden="true" />
                        Filter{aktiveFilter > 0 && ` (${aktiveFilter})`}
                        <span className="sr-only"> und Sortierung</span>
                    </Button>
                </div>

                <div id="listen-filter" className={`${filterOffen ? 'grid' : 'hidden'} gap-3 @md:grid-cols-2 @3xl:flex @3xl:items-end`}>
                    {filter.map((f) => (
                        <Auswahl
                            key={f.key}
                            id={`filter-${f.key}`}
                            titel={f.titel}
                            wert={String(zustand[f.key] || ALLE)}
                            optionen={{ [ALLE]: 'Alle', ...f.optionen }}
                            onChange={(wert) => laden({ [f.key]: wert, page: 1 })}
                            className="w-full @3xl:w-48"
                        />
                    ))}
                    {sortierbar.length > 0 && (
                        <div className="@3xl:hidden">
                            <Auswahl
                                id="sortierung"
                                titel="Sortierung"
                                wert={`${zustand.sort}-${zustand.dir}`}
                                optionen={sortOptionen}
                                onChange={(wert) => {
                                    const [sort, dir] = wert.split('-');
                                    laden({ sort, dir: dir as 'asc' | 'desc' });
                                }}
                                className="w-full"
                            />
                        </div>
                    )}
                </div>
            </search>

            <p className="sr-only" role="status">
                {laedt ? `${einheit} werden geladen …` : ''}
            </p>
            {laedt ? (
                <Platzhalter einheit={einheit} />
            ) : eintraege.total === 0 ? (
                <LeereListe
                    einheit={einheit}
                    suche={zustand.q}
                    suchHinweis={suchHinweis}
                    filter={gesetzteFilter.map((f) => `${f.titel} ${f.optionen[String(zustand[f.key])] ?? zustand[f.key]}`)}
                    zuruecksetzen={zuruecksetzen}
                    leerText={leerText}
                    ebene={titelEbene === 1 ? 2 : 3}
                    aktionen={
                        leerAktionen || neuHref ? (
                            <>
                                {leerAktionen}
                                {neuHref && (
                                    <Button asChild variant={leerAktionen ? 'outline' : 'default'}>
                                        <Link href={neuHref}>{neuText}</Link>
                                    </Button>
                                )}
                            </>
                        ) : undefined
                    }
                />
            ) : (
                <>
                    {/* Narrow frame: one card per entry; the whole card opens the entry (stretched link on the title). */}
                    <ul className="raster gap-3 [--raster-spalte:20rem] @3xl:hidden" aria-label={titel}>
                        {eintraege.data.map((e) => (
                            <li
                                key={schluessel(e)}
                                className={`bg-card relative border p-3 ${href ? 'focus-within:bg-foreground focus-within:text-background pr-10 transition-colors duration-150 [&:hover_a]:underline' : ''}`}
                            >
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    {href ? (
                                        <Link
                                            href={href(e)}
                                            className="font-medium after:absolute after:inset-0 after:content-[''] focus:outline-hidden"
                                        >
                                            {titelSpalte.inhalt(e)}
                                        </Link>
                                    ) : (
                                        <span className="font-medium">{titelSpalte.inhalt(e)}</span>
                                    )}
                                    {marken.map((s) => (
                                        <span key={s.key} className={s.zahl ? 'tabular-nums' : undefined}>
                                            {s.inhalt(e)}
                                        </span>
                                    ))}
                                </div>
                                {details.length > 0 && (
                                    <dl className="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm tabular-nums max-[359px]:grid-cols-1 max-[359px]:gap-y-0">
                                        {details.map((s) => {
                                            const wert = s.inhalt(e);
                                            if (wert === '' || wert === null || wert === undefined) return null;
                                            return (
                                                <div key={s.key} className="contents">
                                                    <dt className="beschriftung leading-5">{s.titel}</dt>
                                                    <dd className="min-w-0 [overflow-wrap:anywhere] max-[359px]:mb-1.5">{wert}</dd>
                                                </div>
                                            );
                                        })}
                                    </dl>
                                )}
                                {unten.map((s) => (
                                    <div key={s.key} className="mt-3">
                                        {s.inhalt(e)}
                                    </div>
                                ))}
                                {href && <ChevronRight className="absolute top-3 right-3 size-5" aria-hidden="true" />}
                            </li>
                        ))}
                    </ul>

                    <div className="bg-card hidden overflow-x-auto border @3xl:block">
                        <table className="w-full text-sm tabular-nums">
                            <caption className="sr-only">
                                {titel}, {eintraege.total} Einträge
                                {aktiveSpalte && `, sortiert nach ${aktiveSpalte.titel} ${richtungText(aktiveSpalte.sortierung!, zustand.dir)}`}
                            </caption>
                            <thead className="beschriftung border-b">
                                <tr>
                                    {spalten.map((s) => {
                                        if (!s.sortierung) {
                                            return (
                                                <th
                                                    key={s.key}
                                                    scope="col"
                                                    className={`px-3 py-2 whitespace-nowrap ${s.zahl ? 'text-right' : 'text-left'}`}
                                                >
                                                    {s.titel}
                                                </th>
                                            );
                                        }
                                        const aktiv = zustand.sort === s.key;
                                        const Icon = !aktiv ? ArrowUpDown : zustand.dir === 'asc' ? ArrowUp : ArrowDown;
                                        return (
                                            <th
                                                key={s.key}
                                                scope="col"
                                                aria-sort={aktiv ? (zustand.dir === 'asc' ? 'ascending' : 'descending') : 'none'}
                                                className={`px-3 py-2 whitespace-nowrap ${s.zahl ? 'text-right' : 'text-left'}`}
                                            >
                                                <button
                                                    type="button"
                                                    className="focus-visible:ring-ring beschriftung inline-flex min-h-6 items-center gap-1 focus-visible:ring-2 focus-visible:outline-hidden"
                                                    onClick={() => laden({ sort: s.key, dir: aktiv && zustand.dir === 'asc' ? 'desc' : 'asc' })}
                                                >
                                                    {s.titel}
                                                    <Icon className="size-4" aria-hidden="true" />
                                                </button>
                                            </th>
                                        );
                                    })}
                                </tr>
                            </thead>
                            <tbody>
                                {eintraege.data.map((e) => (
                                    // The title cell's link stretches over the whole row, so any click on the row opens the entry.
                                    <tr
                                        key={schluessel(e)}
                                        className="focus-within:bg-foreground focus-within:text-background relative border-b transition-colors duration-150 last:border-0 [&:hover_a]:underline"
                                    >
                                        {spalten.map((s) => (
                                            <td key={s.key} className={s.zahl ? 'px-3 py-2 text-right whitespace-nowrap' : 'px-3 py-2'}>
                                                {s === titelSpalte && href ? (
                                                    <Link
                                                        href={href(e)}
                                                        className="font-medium underline-offset-4 after:absolute after:inset-0 after:content-[''] hover:underline focus:outline-hidden focus-visible:underline"
                                                    >
                                                        {s.inhalt(e)}
                                                    </Link>
                                                ) : (
                                                    s.inhalt(e)
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            <div className={`flex flex-wrap items-center justify-between gap-3 text-sm ${eintraege.total === 0 && !laedt ? 'hidden' : ''}`}>
                <p className="hidden @3xl:block">
                    {eintraege.from ?? 0} bis {eintraege.to ?? 0} von {eintraege.total}
                </p>
                <Auswahl
                    id="pro-seite"
                    titel="Pro Seite"
                    wert={String(zustand.pro_seite)}
                    optionen={{ '10': '10', '25': '25', '50': '50' }}
                    onChange={(wert) => laden({ pro_seite: Number(wert), page: 1 })}
                    className="w-20"
                />

                {/* Narrow frame: previous / page x of y / next instead of a long row of page numbers. */}
                <nav aria-label="Seiten" className="flex w-full items-center justify-between gap-2 @3xl:hidden">
                    {eintraege.prev_page_url ? (
                        <Button asChild variant="outline" size="sm">
                            <Link href={eintraege.prev_page_url} preserveScroll>
                                Zurück
                            </Link>
                        </Button>
                    ) : (
                        <span />
                    )}
                    <span>
                        Seite {eintraege.current_page} von {eintraege.last_page}
                    </span>
                    {eintraege.next_page_url ? (
                        <Button asChild variant="outline" size="sm">
                            <Link href={eintraege.next_page_url} preserveScroll>
                                Weiter
                            </Link>
                        </Button>
                    ) : (
                        <span />
                    )}
                </nav>

                <nav aria-label="Seiten" className="hidden @3xl:block">
                    <ul className="flex flex-wrap gap-1">
                        {eintraege.links.map((link, i) => (
                            <li key={i}>
                                {link.url ? (
                                    <Button asChild variant={link.active ? 'default' : 'outline'} size="sm">
                                        <Link href={link.url} preserveScroll aria-current={link.active ? 'page' : undefined}>
                                            {seitenText(link.label)}
                                        </Link>
                                    </Button>
                                ) : (
                                    <span className="inline-flex h-9 items-center px-2" aria-hidden="true">
                                        {seitenText(link.label)}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </nav>
            </div>
        </div>
    );
}

// Loading shows after a short wait only, so quick searches do not flash. A visit to the list's own address counts,
// whether it comes from the search, a filter or a page link.
function useLaden(basisUrl: string) {
    const [laedt, setLaedt] = useState(false);
    useEffect(() => {
        let warten: ReturnType<typeof setTimeout> | undefined;
        const ende = router.on('finish', () => {
            clearTimeout(warten);
            setLaedt(false);
        });
        const start = router.on('start', (event) => {
            if (event.detail.visit.url.pathname !== new URL(basisUrl, window.location.origin).pathname) return;
            warten = setTimeout(() => setLaedt(true), 300);
        });
        return () => {
            clearTimeout(warten);
            start();
            ende();
        };
    }, [basisUrl]);
    return laedt;
}

// Fixed placeholders, no animation: the list keeps its shape while the status line says what happens.
function Platzhalter({ einheit }: { einheit: string }) {
    return (
        <div className="bg-card border" aria-hidden="true">
            <p className="text-muted-foreground px-3 pt-3 text-sm">{einheit} werden geladen …</p>
            {[0, 1, 2, 3, 4].map((i) => (
                <div key={i} className="flex gap-6 px-3 py-3">
                    <span className="bg-muted block h-4 w-2/5" />
                    <span className="bg-muted block h-4 w-1/5" />
                    <span className="bg-muted hidden h-4 w-1/5 @3xl:block" />
                </div>
            ))}
        </div>
    );
}

// Empty list. Without search or filter it is the first start: say what to do. Otherwise name the search and the
// filters that found nothing, and offer to clear both.
function LeereListe({
    einheit,
    suche,
    suchHinweis,
    filter,
    zuruecksetzen,
    leerText,
    aktionen,
    ebene,
}: {
    einheit: string;
    suche: string;
    suchHinweis: string;
    filter: string[];
    zuruecksetzen: () => void;
    leerText?: string;
    aktionen?: ReactNode;
    ebene: 2 | 3;
}) {
    const Titel = ebene === 2 ? 'h2' : 'h3';
    const gesucht = suche !== '' || filter.length > 0;
    return (
        <div className="grid justify-items-start gap-3 border-2 p-6">
            <Titel className="titel-abschnitt">
                {!gesucht
                    ? aktionen || leerText
                        ? `Noch keine ${einheit}`
                        : `Keine ${einheit}`
                    : suche
                      ? `Keine ${einheit} zu «${suche}»`
                      : `Keine ${einheit} mit diesem Filter`}
            </Titel>
            {!gesucht ? (
                leerText && <p className="text-muted-foreground max-w-prose">{leerText}</p>
            ) : (
                <p className="text-muted-foreground max-w-prose">
                    {suche && `Gesucht wird in: ${suchHinweis}. `}
                    {filter.length > 0 && `${filter.length === 1 ? 'Aktiver Filter' : 'Aktive Filter'}: ${filter.join(', ')}.`}
                </p>
            )}
            {(gesucht || aktionen) && (
                <div className="flex flex-wrap gap-2">
                    {gesucht ? (
                        <Button type="button" variant="outline" onClick={zuruecksetzen}>
                            {suche && filter.length > 0 ? 'Suche und Filter zurücksetzen' : suche ? 'Suche zurücksetzen' : 'Filter zurücksetzen'}
                        </Button>
                    ) : (
                        aktionen
                    )}
                </div>
            )}
        </div>
    );
}
