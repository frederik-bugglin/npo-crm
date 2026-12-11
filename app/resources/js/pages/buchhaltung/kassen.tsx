import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

type Kasse = { id: number; name: string; konto: string; verantwortlich: string | null; aktiv: boolean; bestand: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Kassenbuch', href: '/buchhaltung/kassen' },
];

export default function Kassen({ kassen }: { kassen: Kasse[] }) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', verantwortlich: '' });
    const anlegen = (e: FormEvent) => {
        e.preventDefault();
        post('/buchhaltung/kassen', { onSuccess: () => reset() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kassenbuch" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Kassenbuch</h1>
                    <p className="text-muted-foreground max-w-prose text-sm">
                        Bargeld nachvollziehbar führen: jede Kasse mit eigenem Konto, laufendem Bestand und Belegen. Barspenden und bar bezahlte
                        Beiträge erscheinen automatisch.
                    </p>
                </div>
                <Meldung />
                <ul className="grid gap-2">
                    {kassen.map((k) => (
                        <li key={k.id} className="bg-card relative flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border p-3">
                            <span className="grid gap-0.5">
                                <Link href={`/buchhaltung/kassen/${k.id}`} className="font-semibold after:absolute after:inset-0 after:content-['']">
                                    {k.name}
                                </Link>
                                <span className="text-muted-foreground text-sm">
                                    {[k.konto, k.verantwortlich, k.aktiv ? null : 'nicht mehr in Gebrauch'].filter(Boolean).join(' · ')}
                                </span>
                            </span>
                            <span className="text-sm">
                                Bestand heute {waehrung()} <span className="font-semibold tabular-nums">{k.bestand}</span>
                            </span>
                        </li>
                    ))}
                </ul>
                {auth.darf?.bearbeiten && (
                    <section aria-labelledby="neu" className="grid gap-3 border-t pt-4">
                        <h2 id="neu" className="titel-abschnitt">
                            Weitere Kasse eröffnen
                        </h2>
                        <p className="text-muted-foreground text-sm">Zum Beispiel eine Anlasskasse. Sie erhält ein eigenes Konto im Kontenplan.</p>
                        <form onSubmit={anlegen} noValidate className="grid gap-4 sm:grid-cols-2">
                            <Textfeld id="name" label="Name" pflicht wert={data.name} setze={(w) => setData('name', w)} fehler={errors.name} />
                            <Textfeld
                                id="verantwortlich"
                                label="Verantwortlich"
                                wert={data.verantwortlich}
                                setze={(w) => setData('verantwortlich', w)}
                                fehler={errors.verantwortlich}
                            />
                            <div className="col-span-full">
                                <Button type="submit" disabled={processing || data.name.trim() === ''}>
                                    Kasse eröffnen
                                </Button>
                            </div>
                        </form>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
