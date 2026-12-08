import { Auswahl } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

type Props = {
    start: number;
    schritte: { id: number; titel: string; monat: string; aktiv: boolean; eigener: boolean }[];
    monate: Record<string, string>;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Jahreskalender', href: '/jahreskalender' }];

export default function Jahreskalender({ start, schritte, monate }: Props) {
    const form = useForm({ start: String(start) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jahreskalender" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Jahreskalender</h1>
                    <Button asChild>
                        <Link href="/jahreskalender/create">Eigener Schritt</Link>
                    </Button>
                </div>
                <Meldung />
                <p className="text-muted-foreground text-sm">
                    Die Schritte erscheinen auf der Übersicht, der nächste fällige zuoberst. Die Monate sind Vorschläge, passe sie an euren Ablauf an.
                </p>

                <ul className="grid gap-2">
                    {schritte.map((s) => (
                        <li key={s.id}>
                            <Link
                                href={`/jahreskalender/${s.id}/edit`}
                                className="hover:bg-muted grid gap-0.5 rounded-md border px-3 py-2 sm:grid-cols-[9rem_1fr_auto] sm:items-center sm:gap-4"
                            >
                                <span className="text-muted-foreground text-sm">{s.monat}</span>
                                <span className="font-medium">{s.titel}</span>
                                <span className="text-muted-foreground text-sm">
                                    {s.aktiv ? (s.eigener ? 'Eigener Schritt' : 'Eingebaut') : 'Ausgeblendet'}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/jahreskalender/start', { preserveScroll: true });
                    }}
                    className="grid max-w-sm gap-3 border-t pt-6"
                >
                    <Auswahl
                        id="start"
                        label="Das Vereinsjahr beginnt im"
                        optionen={monate}
                        wert={form.data.start}
                        setze={(w) => form.setData('start', w)}
                        fehler={form.errors.start}
                        hinweis="Ab diesem Monat zählt ein neuer Durchgang. Standard: Dezember mit der Selbstpflege-Runde."
                    />
                    <div>
                        <Button type="submit" variant="outline" disabled={form.processing}>
                            Speichern
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
