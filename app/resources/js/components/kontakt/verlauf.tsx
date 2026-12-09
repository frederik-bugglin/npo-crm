import { EntfernenKnopf } from '@/components/bausteine/entfernen-knopf';
import { Ankreuzfeld, Auswahl, Dateifeld, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import { datum } from '@/lib/format';
import { Link, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode, useState } from 'react';

export type VerlaufEintrag = {
    schluessel: string;
    gruppe: string;
    datum: string;
    zeit: string | null;
    titel: string;
    detail: string | null;
    link: string | null;
    eintrag: {
        id: number;
        art: string;
        text: string;
        anhang: { name: string; url: string } | null;
        darf_aendern: boolean;
    } | null;
};

type Notiz = NonNullable<VerlaufEintrag['eintrag']> & { datum: string };

// Shown at first and added per click; long histories stay readable on a phone.
const SCHRITT = 30;

const ANHANG_TYPEN = 'application/pdf,image/jpeg,image/png,image/webp,image/heic,image/heif';

export function VerlaufBereich({
    kontaktId,
    eintraege,
    arten,
    gruppen,
    darfErfassen,
}: {
    kontaktId: number;
    eintraege: VerlaufEintrag[];
    arten: Record<string, string>;
    gruppen: Record<string, string>;
    darfErfassen: boolean;
}) {
    const [filter, setFilter] = useState<string | null>(null);
    const [anzahl, setAnzahl] = useState(SCHRITT);
    const [offen, setOffen] = useState<number | 'neu' | null>(null);

    const zaehler = eintraege.reduce<Record<string, number>>((z, e) => ({ ...z, [e.gruppe]: (z[e.gruppe] ?? 0) + 1 }), {});
    const vorhanden = Object.keys(gruppen).filter((g) => zaehler[g]);
    const gefiltert = filter ? eintraege.filter((e) => e.gruppe === filter) : eintraege;
    const sichtbar = gefiltert.slice(0, anzahl);

    const waehle = (gruppe: string | null) => {
        setFilter(gruppe);
        setAnzahl(SCHRITT);
    };

    return (
        <section aria-labelledby="verlauf-titel" className="grid gap-3 border-t pt-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="verlauf-titel" className="titel-abschnitt">
                    Verlauf
                </h2>
                {darfErfassen && offen !== 'neu' && (
                    <Button variant="outline" size="sm" onClick={() => setOffen('neu')}>
                        Eintrag erfassen
                    </Button>
                )}
            </div>
            <p className="text-muted-foreground text-sm">
                Was an die Person ging und mit ihr geschah, neueste zuerst. Telefonate, Treffen und Notizen erfasst du von Hand.
            </p>

            {offen === 'neu' && <NotizFormular kontaktId={kontaktId} arten={arten} fertig={() => setOffen(null)} />}

            {vorhanden.length > 1 && (
                <div role="group" aria-label="Verlauf filtern" className="flex flex-wrap gap-2">
                    <FilterKnopf aktiv={filter === null} onClick={() => waehle(null)}>
                        Alle <span className="tabular-nums">({eintraege.length})</span>
                    </FilterKnopf>
                    {vorhanden.map((g) => (
                        <FilterKnopf key={g} aktiv={filter === g} onClick={() => waehle(g)}>
                            {gruppen[g]} <span className="tabular-nums">({zaehler[g]})</span>
                        </FilterKnopf>
                    ))}
                </div>
            )}

            {eintraege.length === 0 && offen !== 'neu' && <p className="text-muted-foreground text-sm">Noch nichts im Verlauf.</p>}

            {sichtbar.length > 0 && (
                <ol className="grid gap-2" aria-label={filter ? `Verlauf: ${gruppen[filter]}` : 'Verlauf'}>
                    {sichtbar.map((e) =>
                        e.eintrag && offen === e.eintrag.id ? (
                            <li key={e.schluessel}>
                                <NotizFormular
                                    kontaktId={kontaktId}
                                    arten={arten}
                                    notiz={{ ...e.eintrag, datum: e.datum }}
                                    fertig={() => setOffen(null)}
                                />
                            </li>
                        ) : (
                            <li key={e.schluessel} className="grid gap-1 rounded-md border p-3 sm:grid-cols-[7rem_1fr_auto] sm:gap-3">
                                <time dateTime={e.datum} className="text-muted-foreground text-sm tabular-nums">
                                    {datum(e.datum)}
                                </time>
                                <div className="grid min-w-0 gap-0.5">
                                    <span className="font-medium">{e.titel}</span>
                                    {e.eintrag && <p className="text-sm [overflow-wrap:anywhere] whitespace-pre-line">{e.eintrag.text}</p>}
                                    {e.detail && <span className="text-muted-foreground text-sm">{e.detail}</span>}
                                    {e.eintrag?.anhang && (
                                        <a
                                            href={e.eintrag.anhang.url}
                                            target="_blank"
                                            rel="noopener"
                                            className="text-sm [overflow-wrap:anywhere] underline"
                                        >
                                            Anhang: {e.eintrag.anhang.name}
                                        </a>
                                    )}
                                </div>
                                <div className="flex items-start gap-2 sm:justify-end">
                                    {e.link && (
                                        <Link href={e.link} className="text-sm underline">
                                            Ansehen<span className="sr-only">: {e.titel}</span>
                                        </Link>
                                    )}
                                    {e.eintrag?.darf_aendern && (
                                        <Button variant="ghost" size="sm" onClick={() => setOffen(e.eintrag!.id)}>
                                            Bearbeiten
                                            <span className="sr-only">
                                                : {e.titel} vom {datum(e.datum)}
                                            </span>
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ),
                    )}
                </ol>
            )}

            {gefiltert.length > anzahl && (
                <div>
                    <Button variant="outline" size="sm" onClick={() => setAnzahl(anzahl + SCHRITT)}>
                        Weitere anzeigen <span className="tabular-nums">({gefiltert.length - anzahl})</span>
                    </Button>
                </div>
            )}
        </section>
    );
}

function FilterKnopf({ aktiv, onClick, children }: { aktiv: boolean; onClick: () => void; children: ReactNode }) {
    return (
        <Button type="button" size="sm" variant={aktiv ? 'secondary' : 'outline'} aria-pressed={aktiv} onClick={onClick}>
            {children}
        </Button>
    );
}

type NotizForm = { datum: string; art: string; text: string; anhang: File | null; anhang_entfernen: boolean };

function NotizFormular({ kontaktId, arten, notiz, fertig }: { kontaktId: number; arten: Record<string, string>; notiz?: Notiz; fertig: () => void }) {
    const prefix = notiz ? `v${notiz.id}` : 'v-neu';
    const { data, setData, post, transform, processing, errors } = useForm<NotizForm>({
        datum: notiz?.datum ?? new Date().toISOString().slice(0, 10),
        art: notiz?.art ?? 'telefonat',
        text: notiz?.text ?? '',
        anhang: null,
        anhang_entfernen: false,
    });

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        const optionen = { forceFormData: true, preserveScroll: true, onSuccess: fertig };
        if (notiz) {
            // File uploads need POST; Laravel reads the method from the field.
            transform((d) => ({ ...d, _method: 'put' }));
            post(`/verlauf/${notiz.id}`, optionen);
        } else {
            post(`/kontakte/${kontaktId}/verlauf`, optionen);
        }
    };

    return (
        <form onSubmit={absenden} noValidate className="bg-muted/40 grid gap-4 rounded-md border p-3 sm:grid-cols-2">
            <Textfeld
                id={`${prefix}-datum`}
                label="Datum"
                typ="date"
                wert={data.datum}
                setze={(w) => setData('datum', w)}
                fehler={errors.datum}
                pflicht
            />
            <Auswahl id={`${prefix}-art`} label="Art" optionen={arten} wert={data.art} setze={(w) => setData('art', w)} fehler={errors.art} pflicht />
            <Textbereich
                id={`${prefix}-text`}
                label="Was war?"
                wert={data.text}
                setze={(w) => setData('text', w)}
                fehler={errors.text}
                pflicht
                className="sm:col-span-2"
            />
            <Dateifeld
                id={`${prefix}-anhang`}
                label={notiz?.anhang ? 'Anhang ersetzen' : 'Anhang (optional)'}
                accept={ANHANG_TYPEN}
                setze={(datei) => setData('anhang', datei)}
                fehler={errors.anhang}
                hinweis="PDF oder Foto, höchstens 10 MB."
                className="sm:col-span-2"
            />
            {notiz?.anhang && !data.anhang && (
                <div className="sm:col-span-2">
                    <Ankreuzfeld
                        id={`${prefix}-anhang-entfernen`}
                        label={`Anhang ${notiz.anhang.name} entfernen`}
                        wert={data.anhang_entfernen}
                        setze={(w) => setData('anhang_entfernen', w)}
                    />
                </div>
            )}
            <div className="flex flex-wrap gap-2 sm:col-span-2">
                <Button type="submit" disabled={processing}>
                    Speichern
                </Button>
                <Button type="button" variant="outline" onClick={fertig}>
                    Abbrechen
                </Button>
            </div>
            {notiz && (
                <div className="sm:col-span-2">
                    <EntfernenKnopf was={`${arten[notiz.art] ?? 'Eintrag'} vom ${datum(notiz.datum)}`} url={`/verlauf/${notiz.id}`} />
                </div>
            )}
        </form>
    );
}
