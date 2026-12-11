import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Typ = { id: number; name: string; beitrag: string; zaehlt_als_spende: boolean; aktiv: boolean; mitglieder: number };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Mitgliedschaftsarten', href: '/mitgliedschaftstypen' }];

export default function Mitgliedschaftstypen({ typen }: { typen: Typ[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Mitgliedschaftsarten" />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="titel-seite">Mitgliedschaftsarten</h1>
                    <Button asChild>
                        <Link href="/mitgliedschaftstypen/create">Neue Art</Link>
                    </Button>
                </div>
                <Meldung />
                {typen.length === 0 ? (
                    <p className="rounded-md border p-4 text-sm">
                        Noch keine Mitgliedschaftsarten. Lege zum Beispiel «Aktivmitglied» und «Passivmitglied» an.
                    </p>
                ) : (
                    <ul className="grid gap-2">
                        {typen.map((t) => (
                            <li
                                key={t.id}
                                className="hover:bg-muted/50 focus-within:ring-ring relative rounded-md border p-3 pr-10 focus-within:ring-2"
                            >
                                <Link
                                    href={`/mitgliedschaftstypen/${t.id}/edit`}
                                    className="font-semibold after:absolute after:inset-0 after:content-[''] focus:outline-hidden"
                                >
                                    {t.name}
                                </Link>
                                <span className="text-muted-foreground mt-1 flex flex-wrap items-center gap-2 text-sm tabular-nums">
                                    {waehrung()} {t.beitrag} · {t.mitglieder} aktive Mitglieder
                                    {t.zaehlt_als_spende && <Badge variant="secondary">zählt als Spende</Badge>}
                                    {!t.aktiv && <Badge variant="outline">nicht mehr wählbar</Badge>}
                                </span>
                                <ChevronRight className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2" aria-hidden="true" />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
