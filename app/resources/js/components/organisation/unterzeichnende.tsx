import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Dateifeld, Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

export type Person = { id: number; name: string; funktion: string; bild: string | null; foto: string | null };

function Formular({ person, fertig }: { person?: Person; fertig: () => void }) {
    const praefix = person ? `u${person.id}` : 'neu';
    const { data, setData, post, processing, errors, reset } = useForm({
        name: person?.name ?? '',
        funktion: person?.funktion ?? '',
        bild: null as File | null,
        bild_entfernen: false as boolean,
        foto: null as File | null,
        foto_entfernen: false as boolean,
    });

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(person ? `/unterzeichnende/${person.id}` : '/unterzeichnende', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                fertig();
            },
        });
    };

    return (
        <form onSubmit={absenden} noValidate className="grid gap-4 rounded-lg border p-4">
            <FehlerUebersicht fehler={errors} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Textfeld id={`${praefix}_name`} label="Name" pflicht wert={data.name} setze={(w) => setData('name', w)} fehler={errors.name} />
                <Textfeld
                    id={`${praefix}_funktion`}
                    label="Funktion"
                    wert={data.funktion}
                    setze={(w) => setData('funktion', w)}
                    fehler={errors.funktion}
                    hinweis="z.B. Präsidentin, Kassier"
                />
                <Dateifeld
                    id={`${praefix}_bild`}
                    label={person?.bild ? 'Neue Unterschrift' : 'Unterschrift (optional)'}
                    accept="image/png"
                    setze={(d) => setData('bild', d)}
                    fehler={errors.bild}
                    hinweis="PNG mit transparentem Hintergrund, höchstens 1 MB. Ohne Bild bleibt Platz zum Unterschreiben von Hand."
                    className="col-span-full"
                />
                <Dateifeld
                    id={`${praefix}_foto`}
                    label={person?.foto ? 'Neues Foto' : 'Foto (optional)'}
                    accept="image/jpeg,image/png"
                    setze={(d) => setData('foto', d)}
                    fehler={errors.foto}
                    hinweis="JPG oder PNG, höchstens 5 MB. Wird quadratisch zugeschnitten. Wo es im Brief steht, wählst du bei den Vorlagen."
                    className="col-span-full"
                />
                {person?.foto && (
                    <div className="col-span-full">
                        <Ankreuzfeld
                            id={`${praefix}_foto_weg`}
                            label="Foto entfernen"
                            wert={data.foto_entfernen}
                            setze={(w) => setData('foto_entfernen', w)}
                        />
                    </div>
                )}
                {person?.bild && (
                    <div className="col-span-full">
                        <Ankreuzfeld
                            id={`${praefix}_bild_weg`}
                            label="Unterschrift entfernen"
                            wert={data.bild_entfernen}
                            setze={(w) => setData('bild_entfernen', w)}
                        />
                    </div>
                )}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing}>
                    {person ? 'Speichern' : 'Hinzufügen'}
                </Button>
                <Button type="button" variant="ghost" onClick={fertig}>
                    Abbrechen
                </Button>
            </div>
            {person && (
                <div className="border-t pt-4">
                    <Button
                        type="button"
                        variant="ghost"
                        className="text-destructive"
                        onClick={() => router.delete(`/unterzeichnende/${person.id}`, { preserveScroll: true })}
                    >
                        {person.name} entfernen
                    </Button>
                </div>
            )}
        </form>
    );
}

/** Signers of letters: tap a person to edit, removing lives inside the form. */
// Keeps keyboard and screen reader users in place when a form opens or closes.
const fokus = (id: string) => window.setTimeout(() => document.getElementById(id)?.focus());

export function Unterzeichnende({ personen }: { personen: Person[] }) {
    const [offen, setOffenRoh] = useState<number | 'neu' | null>(null);
    const setOffen = (neu: number | 'neu' | null) => {
        const vorher = offen;
        setOffenRoh(neu);
        if (neu !== null) {
            fokus(neu === 'neu' ? 'neu_name' : `u${neu}_name`);
        } else {
            fokus(typeof vorher === 'number' ? `karte_${vorher}` : 'person_neu');
        }
    };

    return (
        <section className="grid gap-4 border-t pt-8" aria-labelledby="unterschriften-titel">
            <div className="grid gap-1">
                <h2 id="unterschriften-titel" className="titel-abschnitt">
                    Unterschriften
                </h2>
                <p className="text-muted-foreground text-sm">
                    Wer Briefe unterschreibt. Pro Briefart wählst du bei den{' '}
                    <Link href="/vorlagen" className="underline">
                        Vorlagen
                    </Link>{' '}
                    bis zu zwei Personen. Solange du dort nichts gewählt hast, unterschreibt die erste Person der Liste.
                </p>
            </div>
            {personen.length > 0 && (
                <ul className="grid grid-cols-1 gap-2">
                    {personen.map((p) =>
                        offen === p.id ? (
                            <li key={p.id} className="min-w-0">
                                <Formular person={p} fertig={() => setOffen(null)} />
                            </li>
                        ) : (
                            <li key={p.id} className="min-w-0">
                                <button
                                    id={`karte_${p.id}`}
                                    type="button"
                                    onClick={() => setOffen(p.id)}
                                    className="hover:bg-accent focus-visible:ring-ring flex w-full items-center gap-4 rounded-lg border p-3 text-left focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    {p.foto && <img src={p.foto} alt="" className="size-12 shrink-0 object-cover" />}
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{p.name}</span>
                                        {p.funktion && <span className="text-muted-foreground block truncate text-sm">{p.funktion}</span>}
                                        {/* Visible text first, so voice control finds the card by the name it shows. */}
                                        <span className="sr-only">, bearbeiten</span>
                                    </span>
                                    {/* White in both themes (signatures are dark ink); the placeholder keeps the light theme's muted tone. */}
                                    <span className="flex h-10 w-16 shrink-0 items-center justify-center bg-white sm:h-12 sm:w-24">
                                        {p.bild ? (
                                            <img src={p.bild} alt="" className="max-h-10 max-w-16 object-contain sm:max-h-12 sm:max-w-24" />
                                        ) : (
                                            <span className="text-xs text-[oklch(0.5_0.021_213.5)]">ohne Bild</span>
                                        )}
                                    </span>
                                </button>
                            </li>
                        ),
                    )}
                </ul>
            )}
            {offen === 'neu' ? (
                <Formular fertig={() => setOffen(null)} />
            ) : (
                <div>
                    <Button id="person_neu" type="button" variant="outline" onClick={() => setOffen('neu')}>
                        Person hinzufügen
                    </Button>
                </div>
            )}
        </section>
    );
}
