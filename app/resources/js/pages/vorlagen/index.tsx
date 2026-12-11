import { Meldung } from '@/components/bausteine/meldung';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Art = { art: string; titel: string; beschreibung: string; angepasst: boolean };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Vorlagen', href: '/vorlagen' }];

export default function Vorlagen({ arten }: { arten: Art[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Vorlagen" />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Vorlagen</h1>
                    <p className="text-muted-foreground text-sm">
                        Texte für Briefe und E-Mails. Logo, Schrift und Aufbau stellst du unter{' '}
                        <Link href="/organisation" className="underline">
                            Organisation
                        </Link>{' '}
                        ein.
                    </p>
                </div>
                <Meldung />
                <ul className="divide-y rounded-lg border">
                    {arten.map((a) => (
                        <li key={a.art}>
                            <Link
                                href={`/vorlagen/${a.art}`}
                                className="hover:bg-muted/50 focus-visible:bg-muted/50 flex items-center gap-3 p-4 outline-none"
                            >
                                <span className="grid flex-1 gap-0.5">
                                    <span className="font-semibold">
                                        {a.titel}
                                        {a.angepasst && <span className="text-muted-foreground ml-2 text-sm font-normal">angepasst</span>}
                                    </span>
                                    <span className="text-muted-foreground text-sm">{a.beschreibung}</span>
                                </span>
                                <ChevronRight className="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
