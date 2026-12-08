import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

type Seite = { id: number; name: string; ort: string | null; email: string | null };
type Paar = { a: Seite; b: Seite; grund: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Kontakte', href: '/kontakte' },
    { title: 'Doppelte Kontakte', href: '/dubletten' },
];

function Kurz({ k }: { k: Seite }) {
    return (
        <span className="grid">
            <Link href={`/kontakte/${k.id}/edit`} className="font-medium underline">
                {k.name}
            </Link>
            <span className="text-muted-foreground text-sm [overflow-wrap:anywhere]">{[k.ort, k.email].filter(Boolean).join(' · ')}</span>
        </span>
    );
}

export default function Dubletten({ paare }: { paare: Paar[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Doppelte Kontakte" />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Doppelte Kontakte</h1>
                <Meldung />
                <p className="text-muted-foreground text-sm">
                    Kontakte mit gleicher E-Mail-Adresse oder gleichem Namen und gleicher PLZ. Beim Zusammenführen wählst du pro Feld den richtigen
                    Wert; Mitgliedschaften und Bankverbindungen werden übernommen.
                </p>
                {paare.length === 0 ? (
                    <p className="rounded-md border p-4 text-sm">Keine möglichen Doppelungen gefunden.</p>
                ) : (
                    <ul className="grid gap-3">
                        {paare.map((p) => (
                            <li key={`${p.a.id}-${p.b.id}`} className="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-center">
                                <Kurz k={p.a} />
                                <Kurz k={p.b} />
                                <div className="grid gap-1 sm:justify-items-end">
                                    <span className="text-muted-foreground text-xs">{p.grund}</span>
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={`/kontakte/${p.a.id}/zusammenfuehren/${p.b.id}`}>
                                            Vergleichen
                                            <span className="sr-only">
                                                : {p.a.name} und {p.b.name}
                                            </span>
                                        </Link>
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
