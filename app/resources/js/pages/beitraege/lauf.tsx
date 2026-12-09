import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Props = {
    werte: { jahr: number; stichtag: string; rechnungsdatum: string; faellig_am: string };
    vorschau: { anzahl: number; total: string; ohne_adresse: number; beispiele: { name: string; typ: string | null; betrag: string }[] };
    kannZahlteil: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Beiträge', href: '/beitraege' },
    { title: 'Beitragslauf', href: '/beitraege/lauf' },
];

export default function Lauf({ werte, vorschau, kannZahlteil }: Props) {
    const { data, setData, post, processing, errors } = useForm({ ...werte, jahr: String(werte.jahr) });

    // Year and reference day change who is invoiced, so the preview reloads with them.
    const aktualisieren = () =>
        router.get(
            '/beitraege/lauf',
            { jahr: data.jahr, stichtag: data.stichtag },
            { preserveState: true, preserveScroll: true, only: ['vorschau', 'werte'] },
        );

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/beitraege/lauf');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Beitragslauf" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Beitragslauf</h1>
                    <p className="text-muted-foreground text-sm">
                        Erstellt für jede aktive Mitgliedschaft eine Rechnung. Wer schon eine Rechnung für das Jahr hat, wird übersprungen, ein
                        zweiter Lauf erfasst also nur Neue. Guthaben wird automatisch verrechnet.
                    </p>
                </div>
                <Meldung />
                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-6">
                    <fieldset className="grid gap-4 sm:grid-cols-2">
                        <legend className="titel-gruppe mb-2">Wer bekommt eine Rechnung?</legend>
                        <Textfeld
                            id="jahr"
                            label="Beitragsjahr"
                            inputMode="numeric"
                            wert={data.jahr}
                            setze={(w) => setData('jahr', w)}
                            fehler={errors.jahr}
                            pflicht
                        />
                        <Textfeld
                            id="stichtag"
                            label="Stichtag"
                            typ="date"
                            wert={data.stichtag}
                            setze={(w) => setData('stichtag', w)}
                            fehler={errors.stichtag}
                            hinweis="Mitgliedschaften, die an diesem Tag laufen."
                            pflicht
                        />
                        <div className="sm:col-span-2">
                            <Button type="button" variant="outline" onClick={aktualisieren}>
                                Vorschau aktualisieren
                            </Button>
                        </div>
                    </fieldset>

                    <section aria-labelledby="vorschau-titel" aria-live="polite" className="grid min-w-0 gap-3 rounded-lg border p-4">
                        <h2 id="vorschau-titel" className="titel-abschnitt">
                            Vorschau
                        </h2>
                        {vorschau.anzahl === 0 ? (
                            <p className="text-sm">Für dieses Jahr gibt es keine Mitgliedschaften ohne Rechnung.</p>
                        ) : (
                            <>
                                <p>
                                    <strong className="tabular-nums">{vorschau.anzahl}</strong> Rechnungen über total {waehrung()}{' '}
                                    <strong className="tabular-nums">{vorschau.total}</strong>
                                </p>
                                {vorschau.ohne_adresse > 0 && (
                                    <p className="text-sm">
                                        {vorschau.ohne_adresse} {vorschau.ohne_adresse === 1 ? 'Kontakt hat' : 'Kontakte haben'} keine vollständige
                                        Postadresse. Ihre Rechnung zeigt nur den Namen.
                                    </p>
                                )}
                                <ul className="flex min-w-0 flex-col gap-1 text-sm">
                                    {vorschau.beispiele.map((b, i) => (
                                        <li key={i} className="flex justify-between gap-2 border-b py-1 last:border-0">
                                            <span className="min-w-0 truncate">
                                                {b.name}
                                                {b.typ && <span className="text-muted-foreground"> · {b.typ}</span>}
                                            </span>
                                            <span className="tabular-nums">{b.betrag}</span>
                                        </li>
                                    ))}
                                    {vorschau.anzahl > vorschau.beispiele.length && (
                                        <li className="text-muted-foreground pt-1">und {vorschau.anzahl - vorschau.beispiele.length} weitere</li>
                                    )}
                                </ul>
                            </>
                        )}
                    </section>

                    <fieldset className="grid gap-4 sm:grid-cols-2">
                        <legend className="titel-gruppe mb-2">Rechnung</legend>
                        <Textfeld
                            id="rechnungsdatum"
                            label="Rechnungsdatum"
                            typ="date"
                            wert={data.rechnungsdatum}
                            setze={(w) => setData('rechnungsdatum', w)}
                            fehler={errors.rechnungsdatum}
                            pflicht
                        />
                        <Textfeld
                            id="faellig_am"
                            label="Zahlbar bis"
                            typ="date"
                            wert={data.faellig_am}
                            setze={(w) => setData('faellig_am', w)}
                            fehler={errors.faellig_am}
                            pflicht
                        />
                    </fieldset>
                    {!kannZahlteil && (
                        <p className="rounded-md border p-3 text-sm">
                            Für Einzahlungsscheine fehlen Konto oder Adresse eures Vereins. Die Rechnungen lassen sich erstellen, drucken aber erst,
                            wenn du sie{' '}
                            <Link href="/organisation" className="underline">
                                unter «Organisation»
                            </Link>{' '}
                            ergänzt.
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing || vorschau.anzahl === 0}>
                            {vorschau.anzahl > 0 ? `${vorschau.anzahl} Rechnungen erstellen` : 'Rechnungen erstellen'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/beitraege">Abbrechen</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
