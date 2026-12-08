import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Kontakt = Record<string, string | number | boolean | null> & { id: number; name: string; anzahl: Record<string, number> };

type Props = { bleibt: Kontakt; dublette: Kontakt; felder: Record<string, string> };

const zeige = (wert: unknown) => (wert === null || wert === undefined || wert === '' ? '–' : String(wert));

export default function Zusammenfuehren({ bleibt, dublette, felder }: Props) {
    // Only fields that differ need a decision; by default the remaining contact keeps its value,
    // unless it is empty and the duplicate has one.
    const verschieden = Object.keys(felder).filter((f) => zeige(bleibt[f]) !== zeige(dublette[f]));
    const start: Record<string, 'bleibt' | 'dublette'> = {};
    verschieden.forEach((f) => (start[f] = zeige(bleibt[f]) === '–' ? 'dublette' : 'bleibt'));

    const { data, setData, post, processing } = useForm<{ wahl: Record<string, 'bleibt' | 'dublette'> }>({ wahl: start });
    const uebernommen = Object.entries(dublette.anzahl)
        .filter(([, n]) => n > 0)
        .map(([was, n]) => `${was} (${n})`);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Kontakte', href: '/kontakte' },
        { title: 'Doppelte Kontakte', href: '/dubletten' },
        { title: 'Zusammenführen', href: '#' },
    ];

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/kontakte/${bleibt.id}/zusammenfuehren/${dublette.id}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kontakte zusammenführen" />
            <form onSubmit={absenden} className="flex max-w-3xl flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Kontakte zusammenführen</h1>
                <p className="text-sm">
                    <strong>{bleibt.name}</strong> (Nr. {bleibt.id}) bleibt bestehen. <strong>{dublette.name}</strong> (Nr. {dublette.id}) wird danach
                    gelöscht.
                </p>
                <p className="text-sm">
                    {uebernommen.length > 0
                        ? `Von Nr. ${dublette.id} übernommen werden: ${uebernommen.join(', ')}.`
                        : `Nr. ${dublette.id} hat keine Mitgliedschaften oder Bankverbindungen.`}
                </p>

                {verschieden.length === 0 ? (
                    <p className="rounded-md border p-3 text-sm">Alle Angaben sind gleich.</p>
                ) : (
                    <div className="grid gap-3">
                        <p className="text-muted-foreground text-sm">Wähle pro Feld den Wert, der bleiben soll.</p>
                        {verschieden.map((feld) => (
                            <fieldset key={feld} className="grid gap-2 rounded-md border p-3 sm:grid-cols-[10rem_1fr_1fr] sm:items-center">
                                <legend className="sr-only">{felder[feld]}</legend>
                                <span aria-hidden="true" className="text-sm font-medium">
                                    {felder[feld]}
                                </span>
                                {(['bleibt', 'dublette'] as const).map((quelle) => (
                                    <label key={quelle} className="hover:bg-muted flex min-h-9 items-center gap-2 rounded px-2 text-sm">
                                        <input
                                            type="radio"
                                            name={`wahl-${feld}`}
                                            checked={data.wahl[feld] === quelle}
                                            onChange={() => setData('wahl', { ...data.wahl, [feld]: quelle })}
                                            className="accent-primary size-4 shrink-0"
                                        />
                                        <span className="[overflow-wrap:anywhere]">{zeige((quelle === 'bleibt' ? bleibt : dublette)[feld])}</span>
                                    </label>
                                ))}
                            </fieldset>
                        ))}
                    </div>
                )}

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing}>
                        Zusammenführen
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/dubletten">Abbrechen</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
