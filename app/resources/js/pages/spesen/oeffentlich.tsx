import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Belegfeld, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import OeffentlichLayout, { type OeffentlicheOrganisation } from '@/layouts/oeffentlich-layout';
import { betrag } from '@/lib/format';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Position = { datum: string; text: string; betrag: string };
type Bisher = { id: number; datum: string; betrag: string; stand: string };

function rappen(betrag: string): number {
    const n = Number(betrag.replace(/['’\s]/g, '').replace(',', '.'));
    return Number.isFinite(n) && n > 0 ? Math.round(n * 100) : 0;
}

export default function SpesenEinreichen({
    organisation,
    name,
    iban,
    heute,
    bisher,
}: {
    organisation: OeffentlicheOrganisation;
    name: string;
    iban: string;
    heute: string;
    bisher: Bisher[];
}) {
    const leer: Position = { datum: heute, text: '', betrag: '' };
    const { data, setData, post, processing, errors, reset } = useForm<{ iban: string; positionen: Position[]; belege: File[] }>({
        iban,
        positionen: [leer],
        belege: [],
    });
    const fehler = errors as Record<string, string>;
    const summe = data.positionen.reduce((s, p) => s + rappen(p.betrag), 0);
    const setzePosition = (i: number, feld: keyof Position, wert: string) =>
        setData(
            'positionen',
            data.positionen.map((p, j) => (j === i ? { ...p, [feld]: wert } : p)),
        );

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(window.location.pathname, {
            forceFormData: true,
            // Stay at the errors; after success go up to the confirmation so nobody hands in twice.
            preserveScroll: (seite) => Object.keys(seite.props.errors ?? {}).length > 0,
            onSuccess: () => reset('positionen', 'belege'),
        });
    };

    return (
        <OeffentlichLayout titel="Spesen einreichen" organisation={organisation}>
            <div className="grid gap-1">
                <h1 className="titel-seite">Spesen einreichen</h1>
                <p className="text-muted-foreground">Hallo {name}. Trag deine Auslagen ein und häng die Quittungen an.</p>
            </div>
            <Meldung />
            <FehlerUebersicht fehler={fehler} />

            <form onSubmit={absenden} className="grid gap-6" noValidate>
                <fieldset className="grid gap-4">
                    <legend className="titel-gruppe mb-2">Auslagen</legend>
                    {data.positionen.map((p, i) => (
                        <div key={i} className="bg-card grid gap-3 border p-3">
                            <div className="grid gap-3 sm:grid-cols-[10rem_1fr]">
                                <Textfeld
                                    id={`positionen.${i}.datum`}
                                    label="Datum"
                                    typ="date"
                                    pflicht
                                    wert={p.datum}
                                    setze={(w) => setzePosition(i, 'datum', w)}
                                    fehler={fehler[`positionen.${i}.datum`]}
                                />
                                <Textfeld
                                    id={`positionen.${i}.text`}
                                    label="Wofür"
                                    pflicht
                                    wert={p.text}
                                    setze={(w) => setzePosition(i, 'text', w)}
                                    fehler={fehler[`positionen.${i}.text`]}
                                    hinweis={i === 0 ? 'z.B. Zugbillett Delegiertenversammlung' : undefined}
                                />
                            </div>
                            <div className="flex flex-wrap items-end justify-between gap-3">
                                <Textfeld
                                    id={`positionen.${i}.betrag`}
                                    label="Betrag (CHF)"
                                    pflicht
                                    inputMode="decimal"
                                    wert={p.betrag}
                                    setze={(w) => setzePosition(i, 'betrag', w)}
                                    fehler={fehler[`positionen.${i}.betrag`]}
                                    className="w-40"
                                />
                                {data.positionen.length > 1 && (
                                    <button
                                        type="button"
                                        className="text-muted-foreground hover:text-foreground min-h-6 text-sm underline-offset-4 hover:underline"
                                        onClick={() =>
                                            setData(
                                                'positionen',
                                                data.positionen.filter((_, j) => j !== i),
                                            )
                                        }
                                    >
                                        Position entfernen
                                    </button>
                                )}
                            </div>
                        </div>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Button type="button" variant="outline" onClick={() => setData('positionen', [...data.positionen, { ...leer }])}>
                            Weitere Position
                        </Button>
                        <p className="tabular-nums" aria-live="polite">
                            Total CHF {betrag(summe / 100)}
                        </p>
                    </div>
                </fieldset>

                <Belegfeld
                    id="belege"
                    label="Quittungen (PDF oder Foto)"
                    pflicht
                    dateien={data.belege}
                    setze={(d) => setData('belege', d)}
                    fehler={fehler.belege ?? fehler['belege.0']}
                    hinweis="Am Handy kannst du die Quittungen direkt fotografieren."
                />
                <Textfeld
                    id="iban"
                    label="Deine IBAN"
                    pflicht
                    autoComplete="off"
                    wert={data.iban}
                    setze={(w) => setData('iban', w)}
                    fehler={fehler.iban}
                    hinweis="Darauf überweist der Verein den Betrag."
                />
                <div>
                    <Button type="submit" disabled={processing}>
                        Spesen einreichen
                    </Button>
                </div>
            </form>

            {bisher.length > 0 && (
                <section className="grid gap-2" aria-labelledby="bisher-titel">
                    <h2 id="bisher-titel" className="titel-abschnitt">
                        Bisher eingereicht
                    </h2>
                    <ul className="bg-card divide-y border text-sm">
                        {bisher.map((b) => (
                            <li key={b.id} className="flex flex-wrap justify-between gap-x-3 p-3 tabular-nums">
                                <span>
                                    {b.datum}, CHF {b.betrag}
                                </span>
                                <span className="text-muted-foreground">{b.stand}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </OeffentlichLayout>
    );
}
