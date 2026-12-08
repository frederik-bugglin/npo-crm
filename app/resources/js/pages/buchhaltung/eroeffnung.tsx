import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Konto = { id: number; nummer: string; name: string; art: 'aktiv' | 'passiv'; betrag: string };
type Props = {
    jahr: { bezeichnung: string; beginn: string; abgeschlossen: boolean };
    konten: Konto[];
    kapital: { nummer: string; name: string };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Anfangsbestände', href: '/buchhaltung/eroeffnung' },
];

// Same parsing as on the server: apostrophes and spaces as thousands separators, comma or point as decimal mark.
function rappen(text: string): number {
    const t = text.replace(/['’\s]/g, '').replace(',', '.');
    return /^\d+(\.\d{1,2})?$/.test(t) ? Math.round(parseFloat(t) * 100) : 0;
}

function chf(r: number): string {
    const s = (Math.abs(r) / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, "'");
    return (r < 0 ? '−' : '') + s;
}

export default function Eroeffnung({ jahr, konten, kapital }: Props) {
    const { data, setData, put, processing, errors } = useForm<{ betraege: Record<string, string> }>({
        betraege: Object.fromEntries(konten.map((k) => [String(k.id), k.betrag])),
    });
    const fehler = errors as Record<string, string>;
    const summe = (art: string) => konten.filter((k) => k.art === art).reduce((s, k) => s + rappen(data.betraege[k.id] ?? ''), 0);
    const kapitalRappen = summe('aktiv') - summe('passiv');
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        put('/buchhaltung/eroeffnung', { preserveScroll: true });
    };
    const feld = (k: Konto) => (
        <Textfeld
            key={k.id}
            id={`betraege.${k.id}`}
            label={`${k.nummer} ${k.name}`}
            wert={data.betraege[k.id] ?? ''}
            setze={(w) => setData('betraege', { ...data.betraege, [k.id]: w })}
            fehler={fehler[`betraege.${k.id}`]}
            inputMode="decimal"
        />
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Anfangsbestände" />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Anfangsbestände {jahr.bezeichnung}</h1>
                <p className="text-muted-foreground">
                    Was die Organisation am {jahr.beginn} besitzt und schuldet, in CHF. Leer lassen, was es nicht gibt. Die Differenz ist das{' '}
                    {kapital.name}.
                </p>
                <FehlerUebersicht fehler={fehler} />
                <form onSubmit={absenden} noValidate className="grid gap-6">
                    <fieldset disabled={jahr.abgeschlossen} className="grid gap-6">
                        <section className="grid gap-3" aria-labelledby="vermoegen">
                            <h2 id="vermoegen" className="font-medium">
                                Vermögen
                            </h2>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{konten.filter((k) => k.art === 'aktiv').map(feld)}</div>
                        </section>
                        <section className="grid gap-3" aria-labelledby="schulden">
                            <h2 id="schulden" className="font-medium">
                                Schulden und Fonds
                            </h2>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{konten.filter((k) => k.art === 'passiv').map(feld)}</div>
                        </section>
                    </fieldset>
                    <p className="rounded-md border p-3 tabular-nums" aria-live="polite">
                        {kapital.nummer} {kapital.name}: <strong className="font-semibold">CHF {chf(kapitalRappen)}</strong>
                        {kapitalRappen < 0 && <span className="text-muted-foreground block text-sm">Die Schulden sind höher als das Vermögen.</span>}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {!jahr.abgeschlossen && (
                            <Button type="submit" disabled={processing}>
                                Speichern
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/buchhaltung">Abbrechen</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
