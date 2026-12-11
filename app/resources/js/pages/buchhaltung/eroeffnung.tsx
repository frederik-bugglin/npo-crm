import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { betrag, liesBetrag, waehrung } from '@/lib/format';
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

// Same parsing as on the server; negative or invalid input counts as nothing.
function rappen(text: string): number {
    return Math.max(liesBetrag(text) ?? 0, 0);
}

function chf(r: number): string {
    return (r < 0 ? '−' : '') + betrag(Math.abs(r) / 100);
}

export default function Eroeffnung({ jahr, konten, kapital }: Props) {
    const { data, setData, put, processing, errors, isDirty, setDefaults, recentlySuccessful } = useForm<{ betraege: Record<string, string> }>({
        betraege: Object.fromEntries(konten.map((k) => [String(k.id), k.betrag])),
    });
    const fehler = errors as Record<string, string>;
    const summe = (art: string) => konten.filter((k) => k.art === art).reduce((s, k) => s + rappen(data.betraege[k.id] ?? ''), 0);
    const kapitalRappen = summe('aktiv') - summe('passiv');
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        put('/buchhaltung/eroeffnung', { preserveScroll: true, onSuccess: () => setDefaults() });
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
                <h1 className="titel-seite">Anfangsbestände {jahr.bezeichnung}</h1>
                <p className="text-muted-foreground">
                    Was die Organisation am {jahr.beginn} besitzt und schuldet, in {waehrung()}. Leer lassen, was es nicht gibt. Die Differenz ist das{' '}
                    {kapital.name}.
                </p>
                <FehlerUebersicht fehler={fehler} />
                <form onSubmit={absenden} noValidate className="grid gap-6">
                    <fieldset disabled={jahr.abgeschlossen} className="grid gap-6">
                        <section className="grid gap-3" aria-labelledby="vermoegen">
                            <h2 id="vermoegen" className="titel-abschnitt">
                                Aktiven
                            </h2>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{konten.filter((k) => k.art === 'aktiv').map(feld)}</div>
                        </section>
                        <section className="grid gap-3" aria-labelledby="schulden">
                            <h2 id="schulden" className="titel-abschnitt">
                                Passiven
                            </h2>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{konten.filter((k) => k.art === 'passiv').map(feld)}</div>
                        </section>
                    </fieldset>
                    <p className="rounded-md border p-3 tabular-nums" aria-live="polite">
                        {kapital.nummer} {kapital.name}:{' '}
                        <strong className="font-semibold">
                            {waehrung()} {chf(kapitalRappen)}
                        </strong>
                        {kapitalRappen < 0 && <span className="text-muted-foreground block text-sm">Die Passiven sind höher als die Aktiven.</span>}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {!jahr.abgeschlossen && (
                            <Button type="submit" disabled={processing || !isDirty}>
                                Speichern
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/buchhaltung">{isDirty ? 'Abbrechen' : 'Zur Buchhaltung'}</Link>
                        </Button>
                        <Gespeichert sichtbar={recentlySuccessful && !isDirty} />
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
