import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { PencilSimpleIcon } from '@phosphor-icons/react';
import { FormEvent, useState } from 'react';

type Eintrag = { id: number; name: string; anzahl: number };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Stammdaten', href: '/stammdaten' }];

function Zeile({
    e,
    pfad,
    einheit,
    loeschHinweis,
}: {
    e: Eintrag;
    pfad: string;
    einheit: [string, string];
    loeschHinweis: (e: Eintrag) => string | null;
}) {
    const [offen, setOffen] = useState(false);
    const { data, setData, put, processing, errors } = useForm({ name: e.name });
    const id = `${pfad.split('/').pop()}-${e.id}`;
    const speichern = (ev: FormEvent) => {
        ev.preventDefault();
        put(`${pfad}/${e.id}`, { preserveScroll: true, onSuccess: () => setOffen(false) });
    };
    const gesperrt = loeschHinweis(e);

    if (!offen) {
        return (
            <li>
                <button
                    type="button"
                    onClick={() => setOffen(true)}
                    className="bg-card hover:bg-muted/50 focus-visible:ring-ring flex w-full items-center justify-between gap-3 border p-3 text-left text-sm focus-visible:ring-2 focus-visible:outline-hidden"
                >
                    <span className="font-medium">{e.name}</span>
                    <span className="text-muted-foreground flex items-center gap-2 tabular-nums">
                        {e.anzahl === 0 ? 'nicht verwendet' : e.anzahl === 1 ? `bei 1 ${einheit[0]}` : `bei ${e.anzahl} ${einheit[1]}`}
                        <PencilSimpleIcon className="size-4" aria-hidden="true" />
                        <span className="sr-only">bearbeiten</span>
                    </span>
                </button>
            </li>
        );
    }

    return (
        <li className="bg-card grid gap-3 border p-3">
            <form onSubmit={speichern} className="flex flex-wrap items-end gap-3">
                <Textfeld
                    id={id}
                    label="Name"
                    pflicht
                    wert={data.name}
                    setze={(w) => setData('name', w)}
                    fehler={errors.name}
                    className="min-w-48 flex-1"
                />
                <Button type="submit" disabled={processing}>
                    Speichern
                </Button>
                <Button type="button" variant="ghost" onClick={() => setOffen(false)}>
                    Abbrechen
                </Button>
            </form>
            <div className="border-t pt-3 text-sm">
                {gesperrt ? (
                    <p className="text-muted-foreground">{gesperrt}</p>
                ) : (
                    <button
                        type="button"
                        className="text-muted-foreground hover:text-destructive min-h-6 underline-offset-4 hover:underline"
                        onClick={() => router.delete(`${pfad}/${e.id}`, { preserveScroll: true })}
                    >
                        Löschen
                        {e.anzahl > 0 ? ` (wird bei ${e.anzahl} ${e.anzahl === 1 ? einheit[0] : einheit[1]} entfernt)` : ''}
                    </button>
                )}
            </div>
        </li>
    );
}

function Bereich({
    titel,
    beschreibung,
    eintraege,
    pfad,
    einheit,
    neuLabel,
    loeschHinweis = () => null,
}: {
    titel: string;
    beschreibung: string;
    eintraege: Eintrag[];
    pfad: string;
    einheit: [string, string];
    neuLabel: string;
    loeschHinweis?: (e: Eintrag) => string | null;
}) {
    const schluessel = pfad.split('/').pop() as string;
    const { data, setData, post, processing, errors, reset } = useForm({ name: '' });
    const anlegen = (ev: FormEvent) => {
        ev.preventDefault();
        post(pfad, { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <section className="grid gap-3" aria-labelledby={`${schluessel}-titel`}>
            <div className="grid gap-1">
                <h2 id={`${schluessel}-titel`} className="titel-abschnitt">
                    {titel}
                </h2>
                <p className="text-muted-foreground text-sm">{beschreibung}</p>
            </div>
            {eintraege.length > 0 && (
                <ul className="grid gap-2">
                    {eintraege.map((e) => (
                        <Zeile key={e.id} e={e} pfad={pfad} einheit={einheit} loeschHinweis={loeschHinweis} />
                    ))}
                </ul>
            )}
            <form onSubmit={anlegen} className="flex flex-wrap items-end gap-3">
                <Textfeld
                    id={`${schluessel}-neu`}
                    label={neuLabel}
                    wert={data.name}
                    setze={(w) => setData('name', w)}
                    fehler={errors.name}
                    className="min-w-48 flex-1"
                />
                <Button type="submit" variant="outline" disabled={processing || data.name.trim() === ''}>
                    Hinzufügen
                </Button>
            </form>
        </section>
    );
}

export default function Stammdaten({ kategorien, arten }: { kategorien: Eintrag[]; arten: Eintrag[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stammdaten" />
            <div className="flex max-w-3xl flex-col gap-8 p-4">
                <div className="grid gap-1 border-b pb-3">
                    <h1 className="titel-seite">Stammdaten</h1>
                    <p className="text-muted-foreground text-sm">Listen, die dein Verein selbst festlegt.</p>
                </div>
                <Meldung />
                <Bereich
                    titel="Kontaktkategorien"
                    beschreibung="Freie Etiketten für Kontakte, z.B. Vorstand, Freiwillige oder Sponsoren. In der Kontaktliste lässt sich danach filtern."
                    eintraege={kategorien}
                    pfad="/stammdaten/kategorien"
                    einheit={['Kontakt', 'Kontakten']}
                    neuLabel="Neue Kategorie"
                />
                <Bereich
                    titel="Beziehungsarten"
                    beschreibung="Wie Kontakte zueinander stehen, z.B. Ansprechperson einer Firma oder Elternteil."
                    eintraege={arten}
                    pfad="/stammdaten/beziehungsarten"
                    einheit={['Beziehung', 'Beziehungen']}
                    neuLabel="Neue Beziehungsart"
                    loeschHinweis={(e) =>
                        e.anzahl > 0
                            ? `Löschen geht erst, wenn keine Beziehung diese Art mehr verwendet (${e.anzahl}). Umbenennen geht jederzeit.`
                            : null
                    }
                />
            </div>
        </AppLayout>
    );
}
