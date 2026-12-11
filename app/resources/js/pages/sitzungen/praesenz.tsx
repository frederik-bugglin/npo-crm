import { KontaktAuswahl } from '@/components/bausteine/kontakt-auswahl';
import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Person = { id: number; name: string; ort: string | null; anwesend: boolean; stimmberechtigt: boolean; online: boolean };
type Zahlen = { anwesend: number; stimmen: number; mehr: number; zweidrittel: number };

export default function Praesenz({
    sitzung,
    personen,
    zahlen,
    online_anwesend,
}: {
    sitzung: { id: number; titel: string; wann: string };
    personen: Person[];
    zahlen: Zahlen;
    online_anwesend: number;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const [q, setQ] = useState('');
    const [kontakt, setKontakt] = useState<number | null>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sitzungen', href: '/sitzungen' },
        { title: sitzung.titel, href: `/sitzungen/${sitzung.id}` },
        { title: 'Präsenz', href: '#' },
    ];
    const sichtbar = personen.filter((p) => !q.trim() || `${p.name} ${p.ort ?? ''}`.toLowerCase().includes(q.trim().toLowerCase()));
    const aendern = (p: Person, feld: 'anwesend' | 'stimmberechtigt', wert: boolean) =>
        router.put(`/sitzung-teilnahmen/${p.id}`, { [feld]: wert }, { preserveScroll: true, preserveState: true });
    const hinzufuegen = () =>
        kontakt &&
        router.post(`/sitzungen/${sitzung.id}/anwesende`, { kontakt_id: kontakt }, { preserveScroll: true, onSuccess: () => setKontakt(null) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Präsenz: ${sitzung.titel}`} />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Präsenz</h1>
                    <p className="text-muted-foreground text-sm">
                        {sitzung.titel}, {sitzung.wann}
                    </p>
                </div>
                <Meldung />

                <section aria-labelledby="zahlen-titel" className="grid gap-2 rounded-md border p-3">
                    <h2 id="zahlen-titel" className="titel-abschnitt">
                        Stimmen
                    </h2>
                    <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm" aria-live="polite">
                        <dt>Anwesend</dt>
                        <dd className="text-right tabular-nums">{zahlen.anwesend}</dd>
                        <dt>Davon stimmberechtigt</dt>
                        <dd className="text-right font-semibold tabular-nums">{zahlen.stimmen}</dd>
                        <dt>Absolutes Mehr</dt>
                        <dd className="text-right tabular-nums">{zahlen.stimmen ? zahlen.mehr : '–'}</dd>
                        {online_anwesend > 0 && (
                            <>
                                <dt>Davon schon online abgestimmt</dt>
                                <dd className="text-right tabular-nums">{online_anwesend}</dd>
                            </>
                        )}
                        <dt>Zweidrittelmehr</dt>
                        <dd className="text-right tabular-nums">{zahlen.stimmen ? zahlen.zweidrittel : '–'}</dd>
                    </dl>
                    <p className="text-muted-foreground text-sm">
                        Fragen der Online-Abstimmung sind entschieden und werden an der Versammlung nicht nochmals abgestimmt. Welches Mehr gilt,
                        legen eure Statuten fest. Oft reicht für Wahlen und Beschlüsse das einfache Mehr der abgegebenen Stimmen.
                    </p>
                </section>

                {darf && (
                    <section aria-labelledby="dazu-titel" className="grid gap-2">
                        <h2 id="dazu-titel" className="titel-abschnitt">
                            Nicht auf der Liste?
                        </h2>
                        <KontaktAuswahl label="Person suchen" gewaehlt={kontakt} setze={setKontakt} />
                        {kontakt && (
                            <div>
                                <Button type="button" variant="outline" onClick={hinzufuegen}>
                                    Als anwesend eintragen
                                </Button>
                            </div>
                        )}
                    </section>
                )}

                <section aria-labelledby="liste-titel" className="grid gap-2">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <h2 id="liste-titel" className="titel-abschnitt">
                            Liste
                        </h2>
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            Drucken
                        </Button>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="filter">Name oder Ort</Label>
                        <Input id="filter" type="search" value={q} onChange={(e) => setQ(e.target.value)} />
                    </div>
                    {personen.length === 0 && (
                        <p className="text-muted-foreground text-sm">Noch niemand auf der Liste. Füge in der Sitzung Mitglieder hinzu.</p>
                    )}
                    <ul className="grid">
                        {sichtbar.map((p) => (
                            <li key={p.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b py-2">
                                <span className="flex min-w-0 items-center gap-2">
                                    <Statusfigur figur={p.anwesend ? 'voll' : 'leer'} />
                                    <span className="min-w-0">
                                        {p.name}
                                        {p.ort && <span className="text-muted-foreground">, {p.ort}</span>}
                                        {p.online && <span className="text-muted-foreground block text-sm">hat online abgestimmt</span>}
                                    </span>
                                </span>
                                <span className="flex flex-wrap gap-4 text-sm">
                                    <label className="flex min-h-11 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={p.anwesend}
                                            disabled={!darf}
                                            onChange={(e) => aendern(p, 'anwesend', e.target.checked)}
                                            className="accent-primary size-5"
                                        />
                                        Anwesend<span className="sr-only">: {p.name}</span>
                                    </label>
                                    <label className="flex min-h-11 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={p.stimmberechtigt}
                                            disabled={!darf}
                                            onChange={(e) => aendern(p, 'stimmberechtigt', e.target.checked)}
                                            className="accent-primary size-5"
                                        />
                                        Stimmrecht<span className="sr-only">: {p.name}</span>
                                    </label>
                                </span>
                            </li>
                        ))}
                    </ul>
                    {personen.length > 0 && sichtbar.length === 0 && <p className="text-muted-foreground text-sm">Niemand passt zu «{q}».</p>}
                </section>
            </div>
        </AppLayout>
    );
}
