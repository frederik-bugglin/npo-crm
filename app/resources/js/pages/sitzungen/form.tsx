import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { EntfernenKnopf } from '@/components/bausteine/entfernen-knopf';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Belegfeld, Gruppe, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { KontaktAuswahl } from '@/components/bausteine/kontakt-auswahl';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { type Figur, figurFuerSendung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Traktandum = { id?: number; titel: string; beschreibung: string };
type Sitzung = {
    id?: number;
    art: string;
    titel: string;
    datum: string;
    zeit: string;
    ort: string;
    hinweis: string;
    traktanden: Traktandum[];
    eingeladen_am?: string | null;
    vorbei?: boolean;
};
type AbstimmungEintrag = { id: number; titel: string; status: string; frist: string };
type Anhang = { id: number; dateiname: string; groesse: string };
type Teilnahme = {
    id: number;
    kontakt_id: number;
    name: string;
    ort: string | null;
    weg: string;
    einladung: string | null;
    einladung_status: string | null;
};

const gleich = (a: Traktandum[], b: string[]) => a.length === b.length && a.every((t, i) => t.titel === b[i] && !t.beschreibung);

export default function SitzungFormular({
    sitzung,
    arten,
    vorschlaege,
    anhaenge = [],
    anhaenge_platz,
    teilnehmende = [],
    noch_einzuladen = 0,
    abstimmungen = [],
}: {
    sitzung: Sitzung;
    arten: Record<string, string>;
    vorschlaege: Record<string, string[]>;
    anhaenge?: Anhang[];
    anhaenge_platz?: string;
    teilnehmende?: Teilnahme[];
    noch_einzuladen?: number;
    abstimmungen?: AbstimmungEintrag[];
}) {
    const { auth } = usePage<SharedData>().props;
    const darf = auth.darf?.bearbeiten;
    const neu = !sitzung.id;
    const titel = neu ? 'Neue Sitzung' : sitzung.titel;
    const { data, setData, post, put, processing, errors, isDirty, recentlySuccessful } = useForm({
        art: sitzung.art,
        titel: sitzung.titel,
        datum: sitzung.datum,
        zeit: sitzung.zeit,
        ort: sitzung.ort,
        hinweis: sitzung.hinweis,
        traktanden: sitzung.traktanden,
    });
    const fehler = errors as Record<string, string | undefined>;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sitzungen', href: '/sitzungen' },
        { title: neu ? 'Neu' : sitzung.titel, href: '#' },
    ];

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post('/sitzungen');
        else put(`/sitzungen/${sitzung.id}`, { preserveScroll: true });
    };

    // A new meeting starts with the usual agenda of its kind, as long as it was not changed yet.
    const artWechseln = (art: string) => {
        if (neu && gleich(data.traktanden, vorschlaege[data.art] ?? [])) {
            setData((d) => ({ ...d, art, traktanden: (vorschlaege[art] ?? []).map((t) => ({ titel: t, beschreibung: '' })) }));
        } else {
            setData('art', art);
        }
    };
    const traktandum = (i: number, feld: keyof Traktandum, wert: string) =>
        setData(
            'traktanden',
            data.traktanden.map((t, j) => (j === i ? { ...t, [feld]: wert } : t)),
        );
    const verschieben = (i: number, um: number) => {
        const liste = [...data.traktanden];
        [liste[i], liste[i + um]] = [liste[i + um], liste[i]];
        setData('traktanden', liste);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-8 p-4">
                <h1 className="titel-seite">{titel}</h1>
                <Meldung />
                <FehlerUebersicht fehler={errors} />

                <form onSubmit={absenden} noValidate className="grid gap-6">
                    <fieldset disabled={!darf} className="grid gap-6">
                        <Gruppe titel="Sitzung">
                            <Auswahl id="art" label="Art" optionen={arten} wert={data.art} setze={artWechseln} fehler={errors.art} />
                            <Textfeld id="titel" label="Titel" wert={data.titel} setze={(w) => setData('titel', w)} fehler={errors.titel} pflicht />
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <Textfeld
                                    id="datum"
                                    label="Datum"
                                    typ="date"
                                    wert={data.datum}
                                    setze={(w) => setData('datum', w)}
                                    fehler={errors.datum}
                                    pflicht
                                />
                                <Textfeld
                                    id="zeit"
                                    label="Beginn"
                                    typ="time"
                                    wert={data.zeit}
                                    setze={(w) => setData('zeit', w)}
                                    fehler={errors.zeit}
                                    pflicht
                                />
                            </div>
                            <Textfeld
                                id="ort"
                                label="Ort"
                                wert={data.ort}
                                setze={(w) => setData('ort', w)}
                                fehler={errors.ort}
                                hinweis="Mit Adresse, wenn nicht alle den Ort kennen."
                            />
                            <Textbereich
                                id="hinweis"
                                label="Hinweis für die Einladung"
                                wert={data.hinweis}
                                setze={(w) => setData('hinweis', w)}
                                fehler={errors.hinweis}
                                zeilen={3}
                                className="col-span-full"
                                hinweis="Freiwillig, z.B. Anmeldung bis wann, Apéro im Anschluss, Anträge bis wann an den Vorstand."
                            />
                        </Gruppe>

                        <Gruppe titel="Traktanden">
                            <p className="text-muted-foreground col-span-full text-sm">
                                {data.traktanden.length === 0
                                    ? 'Noch keine Traktanden.'
                                    : 'Die Erläuterung ist freiwillig, z.B. wer kandidiert oder welcher Antrag vorliegt.'}
                            </p>
                            <ol className="col-span-full grid gap-4">
                                {data.traktanden.map((t, i) => (
                                    <li key={i} className="grid gap-3 rounded-md border p-3">
                                        <Textfeld
                                            id={`traktandum-${i}`}
                                            label={`Traktandum ${i + 1}`}
                                            wert={t.titel}
                                            setze={(w) => traktandum(i, 'titel', w)}
                                            fehler={fehler[`traktanden.${i}.titel`]}
                                        />
                                        <Textbereich
                                            id={`traktandum-${i}-beschreibung`}
                                            label="Erläuterung"
                                            wert={t.beschreibung}
                                            setze={(w) => traktandum(i, 'beschreibung', w)}
                                            fehler={fehler[`traktanden.${i}.beschreibung`]}
                                            zeilen={2}
                                        />
                                        {darf && (
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={i === 0}
                                                    onClick={() => verschieben(i, -1)}
                                                >
                                                    Nach oben<span className="sr-only">: Traktandum {i + 1}</span>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={i === data.traktanden.length - 1}
                                                    onClick={() => verschieben(i, 1)}
                                                >
                                                    Nach unten<span className="sr-only">: Traktandum {i + 1}</span>
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-muted-foreground"
                                                    onClick={() =>
                                                        setData(
                                                            'traktanden',
                                                            data.traktanden.filter((_, j) => j !== i),
                                                        )
                                                    }
                                                >
                                                    Entfernen<span className="sr-only">: Traktandum {i + 1}</span>
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ol>
                            {darf && (
                                <div className="col-span-full">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setData('traktanden', [...data.traktanden, { titel: '', beschreibung: '' }])}
                                    >
                                        Traktandum hinzufügen
                                    </Button>
                                </div>
                            )}
                        </Gruppe>
                    </fieldset>
                    <div className="flex flex-wrap gap-2">
                        {darf && (
                            <Button type="submit" disabled={processing || (!neu && !isDirty)}>
                                Speichern
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/sitzungen">{darf && isDirty ? 'Abbrechen' : 'Zur Liste'}</Link>
                        </Button>
                        <Gespeichert sichtbar={!neu && recentlySuccessful && !isDirty} />
                    </div>
                </form>

                {!neu && <Unterlagen sitzungId={sitzung.id!} anhaenge={anhaenge} platz={anhaenge_platz ?? ''} darf={!!darf} />}
                {!neu && <Eingeladene sitzungId={sitzung.id!} teilnehmende={teilnehmende} darf={!!darf} />}
                {!neu && darf && (
                    <Einladen sitzung={sitzung} anzahl={noch_einzuladen} hatAnhaenge={anhaenge.length > 0} vorlagen={!!auth.darf?.verwalten} />
                )}
                {!neu && <Abstimmungen sitzungId={sitzung.id!} abstimmungen={abstimmungen} darf={!!darf} />}
                {!neu && darf && !sitzung.eingeladen_am && (
                    <Loeschbereich art="Sitzung" bezeichnung={sitzung.titel} url={`/sitzungen/${sitzung.id}`} />
                )}
            </div>
        </AppLayout>
    );
}

function Unterlagen({ sitzungId, anhaenge, platz, darf }: { sitzungId: number; anhaenge: Anhang[]; platz: string; darf: boolean }) {
    const { data, setData, post, processing, errors, reset } = useForm<{ dateien: File[] }>({ dateien: [] });
    const fehler = errors as Record<string, string | undefined>;
    const hochladen = (e: FormEvent) => {
        e.preventDefault();
        post(`/sitzungen/${sitzungId}/anhaenge`, { forceFormData: true, preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <section aria-labelledby="unterlagen-titel" className="grid gap-3">
            <h2 id="unterlagen-titel" className="titel-abschnitt">
                Unterlagen
            </h2>
            <p className="text-muted-foreground text-sm">
                Gehen mit der Einladung per E-Mail mit, z.B. das letzte Protokoll oder die Jahresrechnung.
            </p>
            {anhaenge.length > 0 && (
                <ul className="grid gap-1">
                    {anhaenge.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 border-b py-1">
                            <a href={`/sitzung-anhaenge/${a.id}`} className="min-w-0 break-words underline underline-offset-4">
                                {a.dateiname}
                            </a>
                            <span className="flex items-center gap-2">
                                <span className="text-muted-foreground text-sm tabular-nums">{a.groesse}</span>
                                {darf && <EntfernenKnopf was={a.dateiname} url={`/sitzung-anhaenge/${a.id}`} />}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {darf && (
                <form onSubmit={hochladen} noValidate className="grid gap-3">
                    <Belegfeld
                        id="dateien"
                        label="Dateien anhängen"
                        accept="application/pdf,image/jpeg,image/png"
                        dateien={data.dateien}
                        setze={(d) => setData('dateien', d)}
                        fehler={errors.dateien ?? Object.entries(fehler).find(([k]) => k.startsWith('dateien.'))?.[1]}
                        hinweis={`PDF, JPG oder PNG. Noch ${platz} frei, damit die Mail überall ankommt.`}
                    />
                    <div>
                        <Button type="submit" variant="outline" disabled={processing || data.dateien.length === 0}>
                            Hochladen
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

function Eingeladene({ sitzungId, teilnehmende, darf }: { sitzungId: number; teilnehmende: Teilnahme[]; darf: boolean }) {
    const [kontakt, setKontakt] = useState<number | null>(null);
    const [laeuft, setLaeuft] = useState(false);
    const per = (weg: string) => teilnehmende.filter((t) => t.weg === weg).length;
    const hinzufuegen = () => {
        if (!kontakt) return;
        setLaeuft(true);
        router.post(
            `/sitzungen/${sitzungId}/teilnehmende`,
            { kontakt_id: kontakt },
            { preserveScroll: true, onSuccess: () => setKontakt(null), onFinish: () => setLaeuft(false) },
        );
    };

    return (
        <section aria-labelledby="eingeladene-titel" className="grid gap-3">
            <h2 id="eingeladene-titel" className="titel-abschnitt">
                Eingeladene
            </h2>
            <p className="text-sm">
                {teilnehmende.length === 0
                    ? 'Noch niemand auf der Liste.'
                    : `${teilnehmende.length} Personen: ${per('E-Mail')} per E-Mail, ${per('Post')} per Post${per('nicht erreichbar') ? `, ${per('nicht erreichbar')} ohne Adresse und E-Mail` : ''}.`}
            </p>
            {darf && (
                <div className="grid gap-3">
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.post(`/sitzungen/${sitzungId}/mitglieder`, {}, { preserveScroll: true })}
                        >
                            Alle aktiven Mitglieder hinzufügen
                        </Button>
                    </div>
                    <KontaktAuswahl label="Weitere Person suchen" gewaehlt={kontakt} setze={setKontakt} />
                    {kontakt && (
                        <div>
                            <Button type="button" variant="outline" disabled={laeuft} onClick={hinzufuegen}>
                                Hinzufügen
                            </Button>
                        </div>
                    )}
                </div>
            )}
            <div className="flex flex-wrap gap-2">
                {teilnehmende.length > 0 && (
                    <Button asChild variant="outline">
                        <Link href={`/sitzungen/${sitzungId}/praesenz`}>Präsenz und Stimmrecht</Link>
                    </Button>
                )}
                <Button asChild variant="outline">
                    <Link href={`/sitzungen/${sitzungId}/protokoll`}>Protokoll</Link>
                </Button>
            </div>
            {teilnehmende.length > 0 && (
                <details className="rounded-md border p-3">
                    <summary className="cursor-pointer text-sm font-semibold">Liste anzeigen</summary>
                    <ul className="mt-2 grid gap-1">
                        {teilnehmende.map((t) => (
                            <li key={t.id} className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b py-1 text-sm">
                                <span className="min-w-0">
                                    <Link href={`/kontakte/${t.kontakt_id}/edit`} className="underline underline-offset-4">
                                        {t.name}
                                    </Link>
                                    {t.ort && <span className="text-muted-foreground">, {t.ort}</span>}
                                </span>
                                <span className="flex items-center gap-2">
                                    {t.einladung && t.einladung_status ? (
                                        <span className="flex items-center gap-1.5">
                                            <Statusfigur figur={figurFuerSendung(t.einladung_status)} />
                                            Einladung: {t.einladung}
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">{t.weg}</span>
                                    )}
                                    {darf && <EntfernenKnopf was={t.name} url={`/sitzung-teilnahmen/${t.id}`} />}
                                </span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </section>
    );
}

function Einladen({ sitzung, anzahl, hatAnhaenge, vorlagen }: { sitzung: Sitzung; anzahl: number; hatAnhaenge: boolean; vorlagen: boolean }) {
    return (
        <section aria-labelledby="einladung-titel" className="grid gap-3">
            <h2 id="einladung-titel" className="titel-abschnitt">
                Einladung
            </h2>
            {sitzung.eingeladen_am && <p className="text-sm">Zuletzt eingeladen am {sitzung.eingeladen_am}.</p>}
            <p className="text-muted-foreground text-sm">
                Der Brief enthält Datum, Ort, Traktanden und den Hinweis. Speichere Änderungen, bevor du die Vorschau öffnest.
                {vorlagen && (
                    <>
                        {' '}
                        Den Text passt du unter{' '}
                        <Link href="/vorlagen/einladung" className="underline underline-offset-4">
                            Vorlagen
                        </Link>{' '}
                        an.
                    </>
                )}
                {hatAnhaenge && ' Wer per Post eingeladen wird, bekommt die Unterlagen nicht automatisch: lege sie dem Brief ausgedruckt bei.'}
            </p>
            <div className="flex flex-wrap gap-2">
                <Button asChild variant="outline">
                    <a href={`/sitzungen/${sitzung.id}/vorschau`} target="_blank" rel="noreferrer">
                        Vorschau als PDF
                    </a>
                </Button>
                <Bestaetigen
                    variante="default"
                    knopf={anzahl > 0 ? `Einladung an ${anzahl} verschicken` : 'Einladung verschicken'}
                    deaktiviert={sitzung.vorbei || anzahl === 0}
                    titel="Einladung verschicken?"
                    text={`${anzahl} Personen bekommen die Einladung. Mails gehen über «Versand» in Häppchen hinaus, Briefe druckst du dort. Wer schon eingeladen ist, bekommt keine zweite.`}
                    ja="Verschicken"
                    ausfuehren={(fertig) => router.post(`/sitzungen/${sitzung.id}/einladen`, {}, { preserveScroll: true, onFinish: fertig })}
                />
            </div>
            {sitzung.vorbei && <p className="text-muted-foreground text-sm">Die Sitzung hat bereits stattgefunden.</p>}
        </section>
    );
}

const abstimmungsstand: Record<string, { text: string; figur: Figur }> = {
    entwurf: { text: 'Entwurf', figur: 'leer' },
    offen: { text: 'Läuft', figur: 'halb' },
    beendet: { text: 'Beendet', figur: 'voll' },
};

function Abstimmungen({ sitzungId, abstimmungen, darf }: { sitzungId: number; abstimmungen: AbstimmungEintrag[]; darf: boolean }) {
    return (
        <section aria-labelledby="abstimmungen-titel" className="grid gap-3">
            <h2 id="abstimmungen-titel" className="titel-abschnitt">
                Online-Abstimmung
            </h2>
            <p className="text-muted-foreground text-sm">
                Wer Stimmrecht hat, stimmt vor der Sitzung per persönlichem Link ab, geheim und einmal. Die Abstimmung endet spätestens bei
                Sitzungsbeginn; ihre Fragen sind damit entschieden. Eure Statuten müssen schriftliche oder elektronische Abstimmungen erlauben.
            </p>
            {abstimmungen.length > 0 && (
                <ul className="grid gap-1">
                    {abstimmungen.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 border-b py-1">
                            <Link href={`/abstimmungen/${a.id}`} className="min-w-0 underline underline-offset-4">
                                {a.titel}
                            </Link>
                            <span className="flex items-center gap-1.5 text-sm">
                                <Statusfigur figur={abstimmungsstand[a.status].figur} />
                                {abstimmungsstand[a.status].text}, bis {a.frist}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {darf && (
                <div>
                    <Button asChild variant="outline">
                        <Link href={`/sitzungen/${sitzungId}/abstimmungen/neu`}>Neue Online-Abstimmung</Link>
                    </Button>
                </div>
            )}
        </section>
    );
}
