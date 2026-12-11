import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { EntfernenKnopf } from '@/components/bausteine/entfernen-knopf';
import { Auswahl, Gruppe, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Eintrag = {
    id: number;
    art: string;
    art_text: string;
    text: string;
    ergebnis: string | null;
    stimmen: string | null;
    person: string | null;
    faellig: string | null;
    erledigt: boolean;
};
type Abschnitt = { id: number | null; titel: string; eintraege: Eintrag[] };
type Ergebnis = { text: string; ja: number; nein: number; enthaltung: number; angenommen: boolean };
type Sitzung = {
    id: number;
    titel: string;
    art: string;
    wann: string;
    ort: string | null;
    vorsitz: string;
    protokoll_fuehrung: string;
    abgeschlossen: string | null;
};

export default function Protokoll({
    sitzung,
    praesenz,
    abschnitte,
    abstimmungen,
    arten,
    ergebnisse,
}: {
    sitzung: Sitzung;
    praesenz: { anwesend: number; stimmen: number; mehr: number; zweidrittel: number };
    abschnitte: Abschnitt[];
    abstimmungen: { titel: string; beteiligung: { abgestimmt: number; berechtigt: number }; ergebnis: Ergebnis[] }[];
    arten: Record<string, string>;
    ergebnisse: Record<string, string>;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const offen = !sitzung.abgeschlossen;
    const aenderbar = Boolean(darf && offen);
    const [neuIn, setNeuIn] = useState<number | null | undefined>(undefined);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sitzungen', href: '/sitzungen' },
        { title: sitzung.titel, href: `/sitzungen/${sitzung.id}` },
        { title: 'Protokoll', href: '#' },
    ];
    const kopf = useForm({ vorsitz: sitzung.vorsitz, protokoll_fuehrung: sitzung.protokoll_fuehrung });
    const kopfSpeichern = (e: FormEvent) => {
        e.preventDefault();
        kopf.put(`/sitzungen/${sitzung.id}/protokoll`, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Protokoll: ${sitzung.titel}`} />
            <div className="flex max-w-3xl flex-col gap-8 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Protokoll</h1>
                    <p className="text-muted-foreground text-sm">
                        {sitzung.art}, {sitzung.wann}
                        {sitzung.ort && `, ${sitzung.ort}`}
                    </p>
                    {sitzung.abgeschlossen && (
                        <p className="flex items-center gap-2 text-sm font-bold">
                            <Statusfigur figur="voll" />
                            Abgeschlossen am {sitzung.abgeschlossen}
                        </p>
                    )}
                </div>
                <Meldung />

                {aenderbar ? (
                    <form onSubmit={kopfSpeichern} className="grid gap-4">
                        <Gruppe titel="Leitung">
                            <Textfeld
                                id="vorsitz"
                                label="Vorsitz"
                                wert={kopf.data.vorsitz}
                                setze={(v) => kopf.setData('vorsitz', v)}
                                fehler={kopf.errors.vorsitz}
                            />
                            <Textfeld
                                id="protokoll_fuehrung"
                                label="Protokoll"
                                wert={kopf.data.protokoll_fuehrung}
                                setze={(v) => kopf.setData('protokoll_fuehrung', v)}
                                fehler={kopf.errors.protokoll_fuehrung}
                            />
                        </Gruppe>
                        <div className="flex items-center gap-4">
                            <Button type="submit" variant="outline" disabled={kopf.processing}>
                                Speichern
                            </Button>
                            <Gespeichert sichtbar={kopf.recentlySuccessful && !kopf.isDirty} />
                        </div>
                    </form>
                ) : (
                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                        <dt className="beschriftung leading-5">Vorsitz</dt>
                        <dd>{sitzung.vorsitz || '–'}</dd>
                        <dt className="beschriftung leading-5">Protokoll</dt>
                        <dd>{sitzung.protokoll_fuehrung || '–'}</dd>
                    </dl>
                )}

                <section aria-labelledby="praesenz-titel" className="grid gap-2">
                    <h2 id="praesenz-titel" className="titel-abschnitt">
                        Präsenz
                    </h2>
                    <p className="text-sm">
                        {praesenz.anwesend} anwesend, davon {praesenz.stimmen} stimmberechtigt.
                        {praesenz.stimmen > 0 && ` Absolutes Mehr ${praesenz.mehr}, Zweidrittelmehr ${praesenz.zweidrittel}.`}
                    </p>
                </section>

                {abstimmungen.length > 0 && (
                    <section aria-labelledby="online-titel" className="grid gap-3">
                        <h2 id="online-titel" className="titel-abschnitt">
                            Online-Abstimmungen
                        </h2>
                        {abstimmungen.map((a, i) => (
                            <div key={i} className="grid gap-1">
                                <h3 className="titel-gruppe">{a.titel}</h3>
                                <p className="text-muted-foreground text-sm">
                                    {a.beteiligung.abgestimmt} von {a.beteiligung.berechtigt} haben abgestimmt.
                                </p>
                                <ul className="grid">
                                    {a.ergebnis.map((f, j) => (
                                        <li key={j} className="border-b py-2 text-sm">
                                            <span className="block">{f.text}</span>
                                            <span className="text-muted-foreground">
                                                {f.angenommen ? 'Angenommen' : 'Abgelehnt'}: Ja {f.ja} · Nein {f.nein} · Enthaltung {f.enthaltung}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </section>
                )}

                {abschnitte.map((a) => (
                    <section key={a.id ?? 'ohne'} aria-labelledby={`abschnitt-${a.id ?? 'ohne'}`} className="grid gap-2">
                        <h2 id={`abschnitt-${a.id ?? 'ohne'}`} className="titel-abschnitt">
                            {a.titel}
                        </h2>
                        {a.eintraege.length === 0 && neuIn !== a.id && <p className="text-muted-foreground text-sm">Noch nichts festgehalten.</p>}
                        <ul className="grid">
                            {a.eintraege.map((e) => (
                                <EintragZeile key={e.id} eintrag={e} aenderbar={aenderbar} darfAbhaken={Boolean(darf)} />
                            ))}
                        </ul>
                        {aenderbar &&
                            (neuIn === a.id ? (
                                <NeuerEintrag
                                    sitzungId={sitzung.id}
                                    traktandumId={a.id}
                                    arten={arten}
                                    ergebnisse={ergebnisse}
                                    schliessen={() => setNeuIn(undefined)}
                                />
                            ) : (
                                <div>
                                    <Button type="button" variant="outline" onClick={() => setNeuIn(a.id)}>
                                        Eintrag hinzufügen
                                    </Button>
                                </div>
                            ))}
                    </section>
                ))}

                <section aria-labelledby="ende-titel" className="grid gap-2">
                    <h2 id="ende-titel" className="titel-abschnitt">
                        Abschluss
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        {offen
                            ? 'Ist das Protokoll fertig, schliess es ab. Danach lässt es sich nicht mehr ändern, Pendenzen kannst du weiterhin abhaken.'
                            : 'Das Protokoll ist abgeschlossen. Pendenzen kannst du weiterhin abhaken.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <a href={`/sitzungen/${sitzung.id}/protokoll.pdf`} target="_blank" rel="noopener">
                                PDF öffnen
                            </a>
                        </Button>
                        {darf &&
                            (offen ? (
                                <Bestaetigen
                                    knopf="Protokoll abschliessen"
                                    titel="Protokoll abschliessen?"
                                    text="Danach lässt sich das Protokoll nur noch ändern, wenn du es wieder öffnest."
                                    ja="Abschliessen"
                                    variante="default"
                                    ausfuehren={(fertig) =>
                                        router.post(`/sitzungen/${sitzung.id}/protokoll/abschliessen`, {}, { preserveScroll: true, onFinish: fertig })
                                    }
                                />
                            ) : (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => router.delete(`/sitzungen/${sitzung.id}/protokoll/abschliessen`, { preserveScroll: true })}
                                >
                                    Wieder öffnen
                                </Button>
                            ))}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}

function EintragZeile({ eintrag: e, aenderbar, darfAbhaken }: { eintrag: Eintrag; aenderbar: boolean; darfAbhaken: boolean }) {
    const details = [
        e.ergebnis,
        e.art === 'wahl' && e.person ? `Gewählt: ${e.person}` : null,
        e.stimmen,
        e.art === 'pendenz' && e.person ? `Wer: ${e.person}` : null,
        e.faellig ? `Bis ${e.faellig}` : null,
    ]
        .filter(Boolean)
        .join(', ');
    const abhaken = () => router.put(`/sitzung-eintraege/${e.id}/erledigt`, { erledigt: !e.erledigt }, { preserveScroll: true });

    return (
        <li className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 border-b py-2">
            <div className="grid min-w-0 gap-0.5">
                <span className="beschriftung">{e.art_text}</span>
                <span className={e.erledigt ? 'text-muted-foreground line-through' : undefined}>{e.text}</span>
                {details && <span className="text-muted-foreground text-sm">{details}</span>}
            </div>
            <div className="flex items-center gap-1">
                {e.art === 'pendenz' && darfAbhaken && (
                    <Button type="button" variant="ghost" size="sm" onClick={abhaken}>
                        <Statusfigur figur={e.erledigt ? 'voll' : 'leer'} />
                        {e.erledigt ? 'Erledigt' : 'Offen'}
                        <span className="sr-only">, umschalten</span>
                    </Button>
                )}
                {aenderbar && <EntfernenKnopf was={`${e.art_text}: ${e.text.slice(0, 60)}`} url={`/sitzung-eintraege/${e.id}`} />}
            </div>
        </li>
    );
}

function NeuerEintrag({
    sitzungId,
    traktandumId,
    arten,
    ergebnisse,
    schliessen,
}: {
    sitzungId: number;
    traktandumId: number | null;
    arten: Record<string, string>;
    ergebnisse: Record<string, string>;
    schliessen: () => void;
}) {
    const f = useForm({
        traktandum_id: traktandumId,
        art: 'beschluss',
        text: '',
        ergebnis: 'angenommen',
        ja: '',
        nein: '',
        enthaltung: '',
        person: '',
        faellig_am: '',
    });
    const art = f.data.art;
    const id = (n: string) => `${n}-${traktandumId ?? 'ohne'}`;
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        f.post(`/sitzungen/${sitzungId}/protokoll/eintraege`, { preserveScroll: true, onSuccess: schliessen });
    };
    const textLabel = { notiz: 'Notiz', beschluss: 'Antrag', wahl: 'Amt', pendenz: 'Was ist zu tun?' }[art] ?? 'Text';

    return (
        <form onSubmit={absenden} className="grid gap-4 rounded-md border p-3">
            <div className="raster">
                <Auswahl id={id('art')} label="Art" wert={art} setze={(v) => f.setData('art', v)} optionen={arten} />
                {art === 'beschluss' && (
                    <Auswahl
                        id={id('ergebnis')}
                        label="Ergebnis"
                        wert={f.data.ergebnis}
                        setze={(v) => f.setData('ergebnis', v)}
                        optionen={ergebnisse}
                        fehler={f.errors.ergebnis}
                    />
                )}
                <Textbereich
                    id={id('text')}
                    label={textLabel}
                    wert={f.data.text}
                    setze={(v) => f.setData('text', v)}
                    fehler={f.errors.text}
                    zeilen={3}
                    className="col-span-full"
                    pflicht
                />
                {art === 'beschluss' && (
                    <>
                        <Textfeld
                            id={id('ja')}
                            label="Ja"
                            typ="number"
                            inputMode="numeric"
                            wert={f.data.ja}
                            setze={(v) => f.setData('ja', v)}
                            fehler={f.errors.ja}
                        />
                        <Textfeld
                            id={id('nein')}
                            label="Nein"
                            typ="number"
                            inputMode="numeric"
                            wert={f.data.nein}
                            setze={(v) => f.setData('nein', v)}
                            fehler={f.errors.nein}
                        />
                        <Textfeld
                            id={id('enthaltung')}
                            label="Enthaltung"
                            typ="number"
                            inputMode="numeric"
                            wert={f.data.enthaltung}
                            setze={(v) => f.setData('enthaltung', v)}
                            fehler={f.errors.enthaltung}
                            hinweis="Stimmen leer lassen, wenn offensichtlich klar."
                        />
                    </>
                )}
                {art === 'wahl' && (
                    <>
                        <Textfeld
                            id={id('person')}
                            label="Gewählt"
                            wert={f.data.person}
                            setze={(v) => f.setData('person', v)}
                            fehler={f.errors.person}
                            pflicht
                        />
                        <Textfeld
                            id={id('ja')}
                            label="Stimmen"
                            typ="number"
                            inputMode="numeric"
                            wert={f.data.ja}
                            setze={(v) => f.setData('ja', v)}
                            fehler={f.errors.ja}
                        />
                    </>
                )}
                {art === 'pendenz' && (
                    <>
                        <Textfeld id={id('person')} label="Wer" wert={f.data.person} setze={(v) => f.setData('person', v)} fehler={f.errors.person} />
                        <Textfeld
                            id={id('faellig_am')}
                            label="Bis"
                            typ="date"
                            wert={f.data.faellig_am}
                            setze={(v) => f.setData('faellig_am', v)}
                            fehler={f.errors.faellig_am}
                        />
                    </>
                )}
            </div>
            <div className="flex gap-2">
                <Button type="submit" disabled={f.processing}>
                    Festhalten
                </Button>
                <Button type="button" variant="ghost" onClick={schliessen}>
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}
