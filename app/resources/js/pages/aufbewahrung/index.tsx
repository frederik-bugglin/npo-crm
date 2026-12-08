import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

type Eintrag = { id: number; name: string; anonymisiert: string; letztes_jahr: number | null; ab: string; faellig: boolean };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Aufbewahrung', href: '/aufbewahrung' }];

export default function Aufbewahrung({ jahre, faellig, kontakte }: { jahre: number; faellig: number; kontakte: Eintrag[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Aufbewahrung" />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">Aufbewahrung</h1>
                    <p className="text-muted-foreground text-sm">
                        Anonymisierte Kontakte behalten Beträge und Daten, solange die Buchhaltung sie aufbewahren muss: {jahre} Jahre nach Ende des
                        Jahres der letzten Buchung. Danach werden sie mit allen Buchungen endgültig gelöscht. Das geschieht jede Nacht automatisch.
                    </p>
                </div>
                <Meldung />

                {kontakte.length === 0 ? (
                    <p className="text-sm">Es gibt keine anonymisierten Kontakte.</p>
                ) : (
                    <ul className="divide-y rounded-md border" aria-label="Anonymisierte Kontakte">
                        {kontakte.map((k) => (
                            <li key={k.id} className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm">
                                <span className="font-medium">
                                    {k.name} <span className="text-muted-foreground font-normal">(Nr. {k.id})</span>
                                </span>
                                <span className="text-muted-foreground">
                                    anonymisiert am {k.anonymisiert}
                                    {k.letztes_jahr ? `, letzte Buchung ${k.letztes_jahr}` : ', ohne Buchungen'}
                                </span>
                                <span className={k.faellig ? 'font-medium' : ''}>{k.faellig ? 'Frist abgelaufen' : `löschbar ab ${k.ab}`}</span>
                            </li>
                        ))}
                    </ul>
                )}

                {faellig > 0 && (
                    <Loeschbereich
                        art="Abgelaufene Daten"
                        bezeichnung={
                            faellig === 1 ? '1 anonymisierter Kontakt mit allen Buchungen' : `${faellig} anonymisierte Kontakte mit allen Buchungen`
                        }
                        hinweis="Ohne Zutun geschieht das heute Nacht. Wer nicht warten will, löscht hier sofort. Das lässt sich nicht rückgängig machen."
                        url="/aufbewahrung"
                    />
                )}
            </div>
        </AppLayout>
    );
}
