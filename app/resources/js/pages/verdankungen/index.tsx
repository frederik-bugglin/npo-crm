import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum, waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Eintrag = {
    kontakt_id: number;
    name: string;
    betrag: string;
    anzahl: number;
    letzte: string;
    zwecke: string[];
    erste: boolean;
    kanal: string | null;
};

type Gruppe = { key: 'brief' | 'persoenlich' | 'klein' | 'unerreichbar'; titel: string; eintraege: Eintrag[] };

type Erledigt = { id: number; kontakt_id: number; name: string; art: string; betrag: string; datum: string; notiz: string | null };

type Props = {
    gruppen: Gruppe[];
    zuletzt: Erledigt[];
    schwellen: { ab: string | null; persoenlich: string | null };
    wartend: number;
    darfEinstellen: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Verdankungen', href: '/verdankungen' }];

const post = (url: string, daten: Record<string, unknown> = {}) => router.post(url, daten as never, { preserveScroll: true });

function Persoenlich({ eintrag, fertig }: { eintrag: Eintrag; fertig: () => void }) {
    const [notiz, setNotiz] = useState('');

    return (
        <form
            className="mt-3 grid gap-3 border-t pt-3"
            onSubmit={(e) => {
                e.preventDefault();
                router.post(`/verdankungen/${eintrag.kontakt_id}/persoenlich`, { notiz }, { preserveScroll: true, onSuccess: fertig });
            }}
        >
            <Textfeld
                id={`notiz_${eintrag.kontakt_id}`}
                label="Notiz (optional)"
                wert={notiz}
                setze={setNotiz}
                hinweis="z.B. «Angerufen am 12.01., freut sich über Einladung zum Konzert»"
            />
            <div className="flex flex-wrap gap-2">
                <Button type="submit">Als persönlich verdankt speichern</Button>
                <Button type="button" variant="ghost" onClick={fertig}>
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}

// Keeps keyboard and screen reader users in place when a form opens or closes.
const fokus = (id: string) => window.setTimeout(() => document.getElementById(id)?.focus());

function Karte({ eintrag, gruppe }: { eintrag: Eintrag; gruppe: Gruppe['key'] }) {
    const [offen, setOffen] = useState(false);

    return (
        <li className="min-w-0 rounded-lg border p-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <Link id={`karte_${eintrag.kontakt_id}`} href={`/kontakte/${eintrag.kontakt_id}/edit`} className="font-semibold hover:underline">
                        {eintrag.name}
                    </Link>
                    <p className="text-muted-foreground text-sm">
                        <span className="tabular-nums">
                            {waehrung()} {eintrag.betrag}
                        </span>
                        {eintrag.anzahl > 1 ? ` aus ${eintrag.anzahl} Spenden, letzte am ${datum(eintrag.letzte)}` : ` am ${datum(eintrag.letzte)}`}
                        {eintrag.zwecke.length > 0 && ` · ${eintrag.zwecke.join(', ')}`}
                    </p>
                </div>
                <div className="flex flex-wrap gap-1">
                    {eintrag.erste && <Badge variant="outline">Erste Spende</Badge>}
                    {eintrag.kanal && <Badge variant="secondary">{eintrag.kanal}</Badge>}
                </div>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                {gruppe !== 'unerreichbar' && (
                    <a href={`/verdankungen/${eintrag.kontakt_id}/vorschau`} target="_blank" rel="noopener" className="underline">
                        Brief ansehen
                    </a>
                )}
                {gruppe === 'persoenlich' && !offen && (
                    <>
                        <button
                            type="button"
                            className="underline"
                            onClick={() => {
                                setOffen(true);
                                fokus(`notiz_${eintrag.kontakt_id}`);
                            }}
                        >
                            Persönlich verdankt
                        </button>
                        <button
                            type="button"
                            className="underline"
                            onClick={() => post('/verdankungen/versenden', { kontakte: [eintrag.kontakt_id] })}
                        >
                            Doch per Brief
                        </button>
                    </>
                )}
                {gruppe === 'klein' && (
                    <button type="button" className="underline" onClick={() => post('/verdankungen/versenden', { kontakte: [eintrag.kontakt_id] })}>
                        Trotzdem verdanken
                    </button>
                )}
                {gruppe === 'unerreichbar' && (
                    <Link href={`/kontakte/${eintrag.kontakt_id}/edit`} className="underline">
                        Adresse ergänzen
                    </Link>
                )}
                {gruppe !== 'klein' && (
                    <button
                        type="button"
                        className="text-muted-foreground underline"
                        onClick={() => post('/verdankungen/kein-dank', { kontakte: [eintrag.kontakt_id] })}
                    >
                        Kein Dank nötig
                    </button>
                )}
            </div>
            {offen && (
                <Persoenlich
                    eintrag={eintrag}
                    fertig={() => {
                        setOffen(false);
                        fokus(`karte_${eintrag.kontakt_id}`);
                    }}
                />
            )}
        </li>
    );
}

const erklaerung = (g: Gruppe, schwellen: Props['schwellen']): string =>
    ({
        brief: 'Ein Brief pro Person für alle ihre offenen Spenden, per E-Mail oder Post.',
        persoenlich: `Ab ${waehrung()} ${schwellen.persoenlich} verdankt der Vorstand persönlich, z.B. mit einem Anruf. Halte es hier fest, damit kein Brief mehr nötig ist.`,
        klein: `Unter ${waehrung()} ${schwellen.ab} wird kein Brief vorgeschlagen.`,
        unerreichbar: 'Diese Personen haben weder Postadresse noch E-Mail, oder sie wünschen keine Post.',
    })[g.key];

export default function Verdankungen({ gruppen, zuletzt, schwellen, wartend, darfEinstellen }: Props) {
    const brief = gruppen.find((g) => g.key === 'brief')!;
    const offen = gruppen.reduce((n, g) => n + g.eintraege.length, 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Verdankungen" />
            <div className="grid max-w-5xl grid-cols-1 gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Verdankungen</h1>
                    <p className="text-muted-foreground text-sm">
                        {offen === 0
                            ? 'Alle Spenden sind verdankt.'
                            : `${offen} ${offen === 1 ? 'Person wartet' : 'Personen warten'} auf einen Dank.`}
                        {darfEinstellen && (
                            <>
                                {' '}
                                Schwellen stellst du unter{' '}
                                <Link href="/organisation" className="underline">
                                    «Organisation»
                                </Link>{' '}
                                ein, den Text bei den{' '}
                                <Link href="/vorlagen/dankesbrief" className="underline">
                                    Vorlagen
                                </Link>
                                .
                            </>
                        )}
                    </p>
                </div>
                <Meldung />
                {wartend > 0 && (
                    <p className="rounded-md border p-3 text-sm">
                        {wartend} Dankesbriefe warten im{' '}
                        <Link href="/versand" className="underline">
                            Versand
                        </Link>
                        .
                    </p>
                )}

                {gruppen
                    .filter((g) => g.eintraege.length > 0)
                    .map((g) => (
                        <section key={g.key} aria-labelledby={`gruppe-${g.key}`} className="grid gap-3">
                            <div className="flex flex-wrap items-end justify-between gap-2">
                                <div className="grid gap-1">
                                    <h2 id={`gruppe-${g.key}`} className="titel-abschnitt">
                                        {g.titel} <span className="text-muted-foreground tabular-nums">({g.eintraege.length})</span>
                                    </h2>
                                    <p className="text-muted-foreground text-sm">{erklaerung(g, schwellen)}</p>
                                </div>
                                {g.key === 'brief' && (
                                    <Button onClick={() => post('/verdankungen/versenden')}>{brief.eintraege.length} Dankesbriefe versenden</Button>
                                )}
                                {g.key === 'klein' && (
                                    <Button variant="outline" onClick={() => post('/verdankungen/kein-dank', { gruppe: 'klein' })}>
                                        Alle als «kein Dank nötig» markieren
                                    </Button>
                                )}
                            </div>
                            <ul className="grid grid-cols-1 gap-2">
                                {g.eintraege.map((e) => (
                                    <Karte key={e.kontakt_id} eintrag={e} gruppe={g.key} />
                                ))}
                            </ul>
                        </section>
                    ))}

                {zuletzt.length > 0 && (
                    <section aria-labelledby="zuletzt-titel" className="grid gap-2 border-t pt-6">
                        <h2 id="zuletzt-titel" className="titel-abschnitt">
                            Zuletzt verdankt
                        </h2>
                        <ul className="grid grid-cols-1 divide-y text-sm">
                            {zuletzt.map((v) => (
                                <li key={v.id} className="flex min-w-0 flex-wrap justify-between gap-x-3 py-2">
                                    <span className="min-w-0">
                                        <Link href={`/kontakte/${v.kontakt_id}/edit`} className="hover:underline">
                                            {v.name}
                                        </Link>
                                        <span className="text-muted-foreground">
                                            {' · '}
                                            {v.art}
                                            {v.notiz ? `: ${v.notiz}` : ''}
                                        </span>
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        {waehrung()} {v.betrag} · {datum(v.datum)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
