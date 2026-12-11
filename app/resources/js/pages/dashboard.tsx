import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

type Schritt = {
    id: number;
    titel: string;
    beschreibung: string | null;
    monat: string;
    ziel: string | null;
    link: string | null;
    status: 'erledigt' | 'faellig' | 'spaeter';
    automatisch: boolean;
};

type Props = {
    durchgang: string;
    schritte: Schritt[];
    naechster: number | null;
    aufgaben: { text: string; anzahl: number; link: string }[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Übersicht', href: '/dashboard' }];
const STATUS = { erledigt: 'Erledigt', faellig: 'Fällig', spaeter: 'Später' };

export default function Dashboard({ durchgang, schritte, naechster, aufgaben }: Props) {
    const darf = usePage<SharedData>().props.auth.darf;
    const als = schritte.find((s) => s.id === naechster);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Übersicht" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <h1 className="titel-seite">Übersicht</h1>
                <Meldung />

                {als ? (
                    <section aria-labelledby="naechster-titel" className="grid gap-2 rounded-lg border p-4">
                        <p className="text-muted-foreground text-sm">Als Nächstes im {durchgang}</p>
                        <h2 id="naechster-titel" className="titel-abschnitt">
                            {als.titel}
                            {als.ziel ? ` ${als.ziel}` : ''}
                        </h2>
                        <p className="text-sm">
                            {als.status === 'faellig' ? 'Fällig seit ' : 'Geplant ab '}
                            {als.monat}
                            {als.beschreibung ? `. ${als.beschreibung}` : ''}
                        </p>
                        {als.link && darf?.bearbeiten && (
                            <div>
                                <Button asChild>
                                    <Link href={als.link}>Jetzt erledigen</Link>
                                </Button>
                            </div>
                        )}
                    </section>
                ) : (
                    <p className="rounded-lg border p-4">Alle Schritte im {durchgang} sind erledigt.</p>
                )}

                {aufgaben.length > 0 && (
                    <section aria-labelledby="aufgaben-titel" className="grid gap-2">
                        <h2 id="aufgaben-titel" className="titel-abschnitt">
                            Wartet auf dich
                        </h2>
                        <ul className="grid gap-1">
                            {aufgaben.map((a) => (
                                <li key={a.text}>
                                    <Link
                                        href={a.link}
                                        className="hover:bg-muted flex items-center justify-between gap-3 rounded-md border px-3 py-2"
                                    >
                                        <span>{a.text}</span>
                                        <span className="font-semibold tabular-nums">{a.anzahl}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="kalender-titel" className="grid gap-2">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="kalender-titel" className="titel-abschnitt">
                            Jahreskalender {durchgang}
                        </h2>
                        {darf?.verwalten && (
                            <Link href="/jahreskalender" className="text-sm underline">
                                Kalender anpassen
                            </Link>
                        )}
                    </div>
                    <ol className="grid gap-2">
                        {schritte.map((s) => (
                            <li
                                key={s.id}
                                aria-current={s.id === naechster ? 'step' : undefined}
                                className={cn(
                                    'grid gap-1 rounded-md border px-3 py-2 sm:grid-cols-[9rem_1fr_auto] sm:items-center sm:gap-4',
                                    s.id === naechster && 'border-primary',
                                )}
                            >
                                <span className="text-muted-foreground text-sm tabular-nums">{s.monat}</span>
                                <span className="min-w-0">
                                    {s.link && darf?.bearbeiten ? (
                                        <Link href={s.link} className="underline">
                                            {s.titel}
                                        </Link>
                                    ) : (
                                        s.titel
                                    )}
                                    {s.ziel ? <span className="text-muted-foreground"> {s.ziel}</span> : null}
                                </span>
                                <span className="flex flex-wrap items-center gap-2 text-sm">
                                    <span className={cn('inline-flex items-center gap-2', s.status === 'faellig' && 'font-semibold')}>
                                        <Statusfigur figur={s.status === 'erledigt' ? 'voll' : 'leer'} />
                                        {STATUS[s.status]}
                                    </span>
                                    {darf?.bearbeiten && !s.automatisch && (
                                        <button
                                            type="button"
                                            className="underline"
                                            onClick={() =>
                                                router.post(
                                                    `/jahreskalender/${s.id}/erledigt`,
                                                    { erledigt: s.status !== 'erledigt' },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {s.status === 'erledigt' ? 'Wieder öffnen' : 'Als erledigt markieren'}
                                        </button>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ol>
                    <p className="text-muted-foreground text-sm">
                        Eingebaute Schritte erkennt das CRM selbst als erledigt, sobald der Lauf gemacht ist.
                    </p>
                </section>
            </div>
        </AppLayout>
    );
}
