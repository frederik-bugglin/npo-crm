import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Eintrag = { id: number; titel: string; art: string; wann: string; ort: string | null; eingeladen: number | null };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sitzungen', href: '/sitzungen' }];

function Liste({ id, titel, eintraege }: { id: string; titel: string; eintraege: Eintrag[] }) {
    if (eintraege.length === 0) return null;
    return (
        <section className="grid gap-2" aria-labelledby={id}>
            <h2 id={id} className="titel-abschnitt">
                {titel}
            </h2>
            <ul className="grid gap-2">
                {eintraege.map((s) => (
                    <li
                        key={s.id}
                        className="hover:bg-muted/50 focus-within:ring-ring relative grid gap-1 rounded-md border p-3 pr-10 focus-within:ring-2"
                    >
                        <Link
                            href={`/sitzungen/${s.id}`}
                            className="min-w-0 font-semibold after:absolute after:inset-0 after:content-[''] focus:outline-hidden"
                        >
                            {s.titel}
                        </Link>
                        <span className="text-muted-foreground text-sm">{[s.art, s.wann, s.ort].filter(Boolean).join(' · ')}</span>
                        <span className="flex items-center gap-1.5 text-sm">
                            <Statusfigur figur={s.eingeladen === null ? 'leer' : 'voll'} />
                            {s.eingeladen === null ? 'Noch nicht eingeladen' : `${s.eingeladen} eingeladen`}
                        </span>
                        <ChevronRight className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2" aria-hidden="true" />
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function Sitzungen({
    bevorstehend,
    vergangen,
    offenePendenzen = 0,
}: {
    bevorstehend: Eintrag[];
    vergangen: Eintrag[];
    offenePendenzen?: number;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const leer = bevorstehend.length === 0 && vergangen.length === 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sitzungen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="titel-seite">Sitzungen</h1>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href="/pendenzen">Pendenzen{offenePendenzen > 0 && ` (${offenePendenzen})`}</Link>
                        </Button>
                        {darf && (
                            <Button asChild>
                                <Link href="/sitzungen/neu">Neue Sitzung</Link>
                            </Button>
                        )}
                    </div>
                </div>
                <Meldung />
                {leer && (
                    <p className="text-muted-foreground text-sm">
                        Hier bereitest du die Mitgliederversammlung und andere Sitzungen vor: Traktanden, Unterlagen und die Einladung per E-Mail oder
                        Brief.
                    </p>
                )}
                <Liste id="bevorstehend" titel="Bevorstehend" eintraege={bevorstehend} />
                <Liste id="vergangen" titel="Vergangen" eintraege={vergangen} />
            </div>
        </AppLayout>
    );
}
