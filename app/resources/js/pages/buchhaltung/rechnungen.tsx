import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Eintrag = { id: number; lieferant: string; text: string; betrag: string; faellig: string; status: string; ueberfaellig: boolean };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Rechnungen', href: '/buchhaltung/rechnungen' },
];

export default function Rechnungen({ rechnungen, summe, anzahl, alle }: { rechnungen: Eintrag[]; summe: string; anzahl: number; alle: boolean }) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rechnungen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3 border-b pb-3">
                    <div className="grid gap-1">
                        <h1 className="titel-seite">Rechnungen</h1>
                        <p className="text-muted-foreground text-sm tabular-nums">
                            {anzahl === 0 ? 'Keine offene Rechnung.' : `${anzahl} offen, total CHF ${summe}`}
                        </p>
                    </div>
                    {darf && (
                        <Button asChild>
                            <Link href="/buchhaltung/rechnungen/neu">Rechnung erfassen</Link>
                        </Button>
                    )}
                </div>
                <Meldung />
                <nav aria-label="Auswahl" className="flex gap-4 text-sm">
                    <Link
                        href="/buchhaltung/rechnungen"
                        aria-current={!alle ? 'page' : undefined}
                        className={!alle ? 'font-semibold' : 'underline-offset-4 hover:underline'}
                    >
                        Offene
                    </Link>
                    <Link
                        href="/buchhaltung/rechnungen?status=alle"
                        aria-current={alle ? 'page' : undefined}
                        className={alle ? 'font-semibold' : 'underline-offset-4 hover:underline'}
                    >
                        Alle
                    </Link>
                </nav>
                {rechnungen.length === 0 ? (
                    <p className="bg-card border px-3 py-6 text-center text-sm">
                        {alle ? 'Noch keine Rechnung erfasst.' : 'Alles bezahlt oder noch nichts erfasst.'}
                    </p>
                ) : (
                    <ul className="grid gap-2">
                        {rechnungen.map((r) => (
                            <li
                                key={r.id}
                                className="bg-card focus-within:ring-ring relative grid gap-1 border p-3 pr-10 text-sm focus-within:ring-2 [&:hover_a]:underline"
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <Link
                                        href={`/buchhaltung/rechnungen/${r.id}`}
                                        className="font-medium underline-offset-4 after:absolute after:inset-0 after:content-[''] focus:outline-hidden"
                                    >
                                        {r.lieferant}
                                    </Link>
                                    <span className="tabular-nums">CHF {r.betrag}</span>
                                </div>
                                <span className="text-muted-foreground">{r.text}</span>
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="tabular-nums">fällig {r.faellig}</span>
                                    {r.ueberfaellig && <Badge variant="destructive">überfällig</Badge>}
                                    {r.status !== 'offen' && <Badge variant="secondary">{r.status}</Badge>}
                                </div>
                                <ChevronRight className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2" aria-hidden="true" />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
