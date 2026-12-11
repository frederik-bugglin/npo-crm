import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Eintrag = { id: number; bezeichnung: string; aktiv: boolean; zeitraum: string };
type Gruppe = { art: string; titel: string; eintraege: Eintrag[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Kostenstellen', href: '/buchhaltung/kostenstellen' },
];

export default function Kostenstellen({ gruppen }: { gruppen: Gruppe[] }) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kostenstellen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="titel-seite">Kostenstellen</h1>
                    {darf && (
                        <Button asChild>
                            <Link href="/buchhaltung/kostenstellen/neu">Neue Kostenstelle</Link>
                        </Button>
                    )}
                </div>
                <Meldung />
                {gruppen.length === 0 && (
                    <p className="text-muted-foreground text-sm">
                        Mit Kostenstellen siehst du, was ein Projekt, ein Bereich, ein Anlass oder ein zweckgebundener Fonds einbringt und kostet.
                        Solange keine erfasst ist, erscheint beim Buchen auch kein Feld dafür.
                    </p>
                )}
                {gruppen.map((g) => (
                    <section key={g.art} className="grid gap-2" aria-labelledby={`art-${g.art}`}>
                        <h2 id={`art-${g.art}`} className="titel-abschnitt">
                            {g.titel}
                        </h2>
                        <ul className="grid gap-2">
                            {g.eintraege.map((k) => (
                                <li
                                    key={k.id}
                                    className="hover:bg-muted/50 focus-within:ring-ring relative flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border p-3 pr-10 focus-within:ring-2"
                                >
                                    <Link
                                        href={`/buchhaltung/kostenstellen/${k.id}`}
                                        className="min-w-0 font-semibold after:absolute after:inset-0 after:content-[''] focus:outline-hidden"
                                    >
                                        {k.bezeichnung}
                                    </Link>
                                    {k.zeitraum && <span className="text-muted-foreground text-sm tabular-nums">{k.zeitraum}</span>}
                                    {!k.aktiv && <Badge variant="outline">nicht mehr verwendet</Badge>}
                                    <ChevronRight
                                        className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2"
                                        aria-hidden="true"
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
