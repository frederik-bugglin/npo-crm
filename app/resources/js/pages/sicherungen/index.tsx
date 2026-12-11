import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerSicherung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Sicherung = {
    id: number;
    datum: string;
    anlass: string;
    status: 'laufend' | 'fertig' | 'fehler';
    statusText: string;
    mitDateien: boolean;
    groesse: number | null;
    fortschritt: number;
    meldung: string | null;
};

type Props = { sicherungen: Sicherung[]; regelmaessig: string; behalten: number };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sicherungen', href: '/sicherungen' }];

const zeitpunkt = (iso: string) => new Date(iso).toLocaleString('de-CH', { dateStyle: 'medium', timeStyle: 'short' });
const groesse = (b: number | null) =>
    b === null ? '' : b < 1024 * 1024 ? `${Math.max(1, Math.round(b / 1024))} KB` : `${(b / 1024 / 1024).toFixed(1)} MB`;
const REGELMAESSIG: Record<string, string> = {
    woechentlich: 'Jeden Sonntag um 02:30 entsteht automatisch eine Sicherung.',
    taeglich: 'Jede Nacht um 02:30 entsteht automatisch eine Sicherung.',
    aus: 'Automatische Sicherungen sind ausgeschaltet.',
};

export default function Sicherungen({ sicherungen, regelmaessig, behalten }: Props) {
    const laufend = sicherungen.find((s) => s.status === 'laufend');
    const [mitDateien, setMitDateien] = useState(true);

    // While the page is open it drives the backup forward; otherwise cron continues it.
    useEffect(() => {
        if (!laufend) return;
        const t = window.setTimeout(
            () => router.post(`/sicherungen/${laufend.id}/weiter`, {}, { preserveScroll: true, only: ['sicherungen', 'fehler'] }),
            500,
        );
        return () => window.clearTimeout(t);
    }, [laufend]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sicherungen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <h1 className="titel-seite">Sicherungen</h1>
                <Meldung />
                <p className="text-muted-foreground text-sm">
                    Eine Sicherung enthält die ganze Datenbank und die hochgeladenen Dateien (Logos, Unterschriften, Fotos). Lade sie herunter und
                    bewahre sie an einem zweiten Ort auf. {REGELMAESSIG[regelmaessig] ?? ''} Die letzten {behalten} bleiben auf dem Server.
                </p>

                {laufend ? (
                    <section aria-labelledby="laeuft" className="grid gap-2 rounded-lg border p-4">
                        <h2 id="laeuft" className="titel-abschnitt">
                            Sicherung läuft
                        </h2>
                        <div
                            role="progressbar"
                            aria-labelledby="laeuft"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={laufend.fortschritt}
                            className="h-2 overflow-hidden rounded-none border"
                        >
                            <div className="bg-primary h-full transition-[width]" style={{ width: `${laufend.fortschritt}%` }} />
                        </div>
                        <p className="text-muted-foreground text-sm" aria-live="polite">
                            {laufend.fortschritt} %. Du kannst die Seite verlassen, die Sicherung läuft dann über den Cron weiter.
                        </p>
                    </section>
                ) : (
                    <form
                        className="flex flex-wrap items-center gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/sicherungen', { mit_dateien: mitDateien }, { preserveScroll: true });
                        }}
                    >
                        <Button type="submit">Jetzt sichern</Button>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" className="size-4" checked={mitDateien} onChange={(e) => setMitDateien(e.target.checked)} />
                            Mit Dateien
                        </label>
                    </form>
                )}

                {sicherungen.length === 0 ? (
                    <p className="text-sm">Noch keine Sicherung vorhanden.</p>
                ) : (
                    <ul className="grid gap-2">
                        {sicherungen.map((s) => (
                            <li key={s.id} className="grid gap-1 rounded-md border px-3 py-2 sm:grid-cols-[1fr_auto] sm:items-center sm:gap-4">
                                <div className="min-w-0">
                                    <p className="font-semibold">{zeitpunkt(s.datum)}</p>
                                    <p className="text-muted-foreground flex flex-wrap items-center gap-x-2 text-sm">
                                        <Statusfigur
                                            figur={figurFuerSicherung(s.status)}
                                            className={s.status === 'fehler' ? 'text-destructive' : 'text-foreground'}
                                        />
                                        <span>
                                            {s.statusText} · {s.anlass} · {s.mitDateien ? 'mit Dateien' : 'nur Datenbank'}
                                            {s.status === 'fertig' && ` · ${groesse(s.groesse)}`}
                                        </span>
                                    </p>
                                    {s.meldung && <p className="text-destructive text-sm">{s.meldung}</p>}
                                </div>
                                {s.status === 'fertig' && (
                                    <Button variant="outline" asChild>
                                        <a href={`/sicherungen/${s.id}/download`}>
                                            Herunterladen<span className="sr-only"> (Sicherung vom {zeitpunkt(s.datum)})</span>
                                        </a>
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
