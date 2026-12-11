import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

type Pendenz = {
    id: number;
    text: string;
    person: string | null;
    faellig: string | null;
    erledigt: boolean;
    sitzung: { id: number; titel: string };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sitzungen', href: '/sitzungen' },
    { title: 'Pendenzen', href: '/pendenzen' },
];

export default function Pendenzen({ pendenzen }: { pendenzen: Pendenz[] }) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const offen = pendenzen.filter((p) => !p.erledigt).length;
    const abhaken = (p: Pendenz) => router.put(`/sitzung-eintraege/${p.id}/erledigt`, { erledigt: !p.erledigt }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pendenzen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Pendenzen</h1>
                    <p className="text-muted-foreground text-sm">
                        {offen === 1 ? '1 offen' : `${offen} offen`}. Erledigte bleiben 30 Tage sichtbar. Neue Pendenzen hältst du im Protokoll einer
                        Sitzung fest.
                    </p>
                </div>
                <Meldung />
                {pendenzen.length === 0 ? (
                    <p className="text-muted-foreground text-sm">Keine Pendenzen.</p>
                ) : (
                    <ul className="grid">
                        {pendenzen.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 border-b py-2">
                                <div className="grid min-w-0 gap-0.5">
                                    <span className={p.erledigt ? 'text-muted-foreground line-through' : undefined}>{p.text}</span>
                                    <span className="text-muted-foreground text-sm">
                                        {[p.person, p.faellig && `bis ${p.faellig}`].filter(Boolean).join(', ')}
                                        {(p.person || p.faellig) && ' · '}
                                        <Link href={`/sitzungen/${p.sitzung.id}/protokoll`} className="underline underline-offset-2">
                                            {p.sitzung.titel}
                                        </Link>
                                    </span>
                                </div>
                                {darf ? (
                                    <Button type="button" variant="ghost" size="sm" onClick={() => abhaken(p)}>
                                        <Statusfigur figur={p.erledigt ? 'voll' : 'leer'} />
                                        {p.erledigt ? 'Erledigt' : 'Offen'}
                                        <span className="sr-only">, umschalten</span>
                                    </Button>
                                ) : (
                                    <span className="flex items-center gap-2 text-sm">
                                        <Statusfigur figur={p.erledigt ? 'voll' : 'leer'} />
                                        {p.erledigt ? 'Erledigt' : 'Offen'}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
