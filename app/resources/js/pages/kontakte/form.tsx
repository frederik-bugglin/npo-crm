import { EntfernenKnopf } from '@/components/bausteine/entfernen-knopf';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Gruppe, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { KontaktAuswahl } from '@/components/bausteine/kontakt-auswahl';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { PlzOrt } from '@/components/bausteine/plz-ort';
import { figurFuerBeitrag, Statusfigur } from '@/components/bausteine/statusfigur';
import { VerlaufBereich, type VerlaufEintrag } from '@/components/kontakt/verlauf';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { betrag, datum, kassenAuswahl, waehrung } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent, ReactNode, useState } from 'react';

type KontaktDaten = {
    typ: string;
    anrede: string;
    titel: string;
    vorname: string;
    nachname: string;
    firma: string;
    adresszusatz: string;
    strasse: string;
    postfach: string;
    plz: string;
    ort: string;
    land: string;
    email: string;
    telefon: string;
    sprache: string;
    anredeform: string;
    geburtsdatum: string;
    haushalt_id: string;
    haushalt_neu: string;
    keine_post: boolean;
    keine_mail: boolean;
    email_ungueltig: boolean;
    adresse_ungueltig: boolean;
    notiz: string;
    kategorien: string[];
};

type Mitgliedschaft = {
    id: number;
    typ: string | null;
    mitgliedschaftstyp_id: number;
    beitrag: number | null;
    beitrag_effektiv: number;
    beginn: string;
    ende: string | null;
    aktiv: boolean;
};

type Props = {
    kontakt: Record<string, string | number | boolean | null> & { id: number | null; name: string | null };
    mitgliedschaften: Mitgliedschaft[];
    bankverbindungen: { id: number; iban: string; inhaber: string | null }[];
    emails: { id: number; email: string; art: string }[];
    emailArten: Record<string, string>;
    beziehungen: { id: number; art: string; kontakt_id: number; name: string | null; richtung: 'von' | 'zu' }[];
    haushalt: { id: number; name: string; mitglieder: { id: number; name: string }[] } | null;
    spenden: SpendeZeile[];
    beitraege: { id: number; jahr: number; betrag: string; status: string; statusText: string; offen: string }[];
    guthaben: string;
    verlauf: VerlaufEintrag[];
    optionen: {
        typen: Record<string, string>;
        anreden: Record<string, string>;
        laender: Record<string, string>;
        sprachen: Record<string, string>;
        anredeformen: Record<string, string>;
        anredeformStandard: string;
        mitgliedschaftstypen: Record<string, string>;
        beziehungsarten: Record<string, string>;
        kategorien: Record<string, string>;
        zahlungsarten: Record<string, string>;
        kostenstellen: Record<string, string>;
        kassen: Record<string, string>;
        haushalte: Record<string, string>;
        verlaufArten: Record<string, string>;
        verlaufGruppen: Record<string, string>;
    };
};

const text = (wert: unknown) => (wert === null || wert === undefined ? '' : String(wert));

type SpendeZeile = {
    id: number;
    datum: string;
    betrag: string;
    art: string;
    zweck: string | null;
    vermerk: string | null;
    manuell: boolean;
    bankbuchung_id: number | null;
    storniert: boolean;
    kostenstelle: string | null;
};

export default function KontaktFormular({
    kontakt,
    mitgliedschaften,
    bankverbindungen,
    emails,
    emailArten,
    beziehungen,
    haushalt,
    spenden,
    beitraege,
    guthaben,
    verlauf,
    optionen,
}: Props) {
    const neu = !kontakt.id;
    const darf = usePage<SharedData>().props.auth.darf;
    const darfBearbeiten = Boolean(darf?.bearbeiten);

    const { data, setData, post, put, processing, errors, isDirty, setDefaults, recentlySuccessful } = useForm<KontaktDaten>({
        typ: text(kontakt.typ) || 'person',
        anrede: text(kontakt.anrede),
        titel: text(kontakt.titel),
        vorname: text(kontakt.vorname),
        nachname: text(kontakt.nachname),
        firma: text(kontakt.firma),
        adresszusatz: text(kontakt.adresszusatz),
        strasse: text(kontakt.strasse),
        postfach: text(kontakt.postfach),
        plz: text(kontakt.plz),
        ort: text(kontakt.ort),
        land: text(kontakt.land) || 'CH',
        email: text(kontakt.email),
        telefon: text(kontakt.telefon),
        sprache: text(kontakt.sprache) || 'de',
        anredeform: text(kontakt.anredeform),
        geburtsdatum: text(kontakt.geburtsdatum),
        haushalt_id: text(kontakt.haushalt_id),
        haushalt_neu: '',
        keine_post: Boolean(kontakt.keine_post),
        keine_mail: Boolean(kontakt.keine_mail),
        email_ungueltig: Boolean(kontakt.email_ungueltig),
        adresse_ungueltig: Boolean(kontakt.adresse_ungueltig),
        notiz: text(kontakt.notiz),
        kategorien: ((kontakt as { kategorien?: string[] }).kategorien ?? []).map(String),
    });

    const istOrganisation = data.typ === 'organisation';
    const titel = neu ? (istOrganisation ? 'Neue Organisation' : 'Neue Person') : (kontakt.name ?? 'Kontakt');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Kontakte', href: '/kontakte' },
        { title: neu ? 'Neu' : titel, href: '#' },
    ];

    const absenden = (event: FormEvent) => {
        event.preventDefault();
        if (neu) post('/kontakte');
        // After saving, the saved values become the new baseline: Speichern stays off until the next change.
        else put(`/kontakte/${kontakt.id}`, { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const feld = (name: keyof KontaktDaten) => ({
        id: name,
        wert: data[name] as string,
        setze: (wert: string) => setData(name, wert),
        fehler: errors[name],
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="seite gap-abstand-m flex flex-col">
                <div className="grid gap-3">
                    <h1 className="titel-seite">{titel}</h1>
                    {!neu && (
                        <p className="text-muted-foreground text-sm tabular-nums">
                            Kontakt-Nr. {String(kontakt.id)}
                            {kontakt.erfasst && (
                                <>
                                    {' · '}Erfasst am {String(kontakt.erfasst)}
                                    {kontakt.erfasstVon ? ` von ${kontakt.erfasstVon}` : ''}
                                </>
                            )}
                            {kontakt.geaendert && (
                                <>
                                    {' · '}Geändert am {String(kontakt.geaendert)}
                                    {kontakt.geaendertVon ? ` von ${kontakt.geaendertVon}` : ''}
                                </>
                            )}
                        </p>
                    )}
                    {kontakt.anonymisiert && (
                        <p className="text-muted-foreground text-sm">
                            Anonymisiert am {datum(String(kontakt.anonymisiert))}. Beträge bleiben für die Buchhaltung erhalten.
                        </p>
                    )}
                    <p className="text-muted-foreground text-sm">Mit * markierte Felder sind Pflichtfelder.</p>
                    <Meldung />
                    <FehlerUebersicht fehler={errors} />
                </div>

                <form onSubmit={absenden} noValidate className="gap-abstand-l grid">
                    {/* Read-only role: same form, fields locked. */}
                    <fieldset disabled={!darfBearbeiten} className="gap-abstand-l grid">
                        <Gruppe titel="Name">
                            <div className="col-span-full">
                                <Auswahl label="Art" {...feld('typ')} optionen={optionen.typen} pflicht className="sm:max-w-xs" />
                            </div>
                            {istOrganisation ? (
                                <>
                                    <Textfeld
                                        label="Name der Organisation"
                                        {...feld('firma')}
                                        pflicht
                                        autoComplete="organization"
                                        className="col-span-full"
                                    />
                                    <Textfeld label="Vorname Kontaktperson" {...feld('vorname')} />
                                    <Textfeld label="Nachname Kontaktperson" {...feld('nachname')} />
                                </>
                            ) : (
                                <>
                                    <Auswahl label="Anrede" {...feld('anrede')} optionen={optionen.anreden} leer="Keine Angabe" />
                                    <Textfeld label="Titel" {...feld('titel')} autoComplete="honorific-prefix" />
                                    <Textfeld label="Vorname" {...feld('vorname')} autoComplete="given-name" />
                                    <Textfeld label="Nachname" {...feld('nachname')} pflicht autoComplete="family-name" />
                                </>
                            )}
                        </Gruppe>

                        <Gruppe titel="Adresse">
                            <Textfeld label="Adresszusatz" {...feld('adresszusatz')} hinweis="z.B. c/o oder Abteilung" className="col-span-full" />
                            <Textfeld label="Strasse und Nr." {...feld('strasse')} autoComplete="address-line1" />
                            <Textfeld label="Postfach" {...feld('postfach')} />
                            <PlzOrt
                                plz={data.plz}
                                ort={data.ort}
                                land={data.land}
                                setzePlz={(w) => setData('plz', w)}
                                setzeOrt={(w) => setData('ort', w)}
                                setzeLand={(w) => setData('land', w)}
                                fehlerPlz={errors.plz}
                                fehlerOrt={errors.ort}
                            />
                            <Auswahl label="Land" {...feld('land')} optionen={optionen.laender} pflicht />
                        </Gruppe>

                        <Gruppe titel="Erreichbarkeit">
                            <Textfeld
                                label="E-Mail"
                                {...feld('email')}
                                typ="email"
                                autoComplete="email"
                                inputMode="email"
                                hinweis={neu ? undefined : 'Hauptadresse für Briefe und Links. Weitere Adressen weiter unten.'}
                            />
                            <Textfeld label="Telefon" {...feld('telefon')} typ="tel" autoComplete="tel" inputMode="tel" />
                            <Auswahl label="Korrespondenzsprache" {...feld('sprache')} optionen={optionen.sprachen} pflicht />
                            <Auswahl
                                label="Anrede in Briefen"
                                {...feld('anredeform')}
                                optionen={optionen.anredeformen}
                                leer={`Wie die Organisation (${optionen.anredeformStandard})`}
                            />
                            {!istOrganisation && <Textfeld label="Geburtsdatum" {...feld('geburtsdatum')} typ="date" />}
                        </Gruppe>

                        <Gruppe titel="Versand">
                            <div className="col-span-full grid gap-3">
                                <Ankreuzfeld
                                    id="keine_post"
                                    label="Keine Post schicken"
                                    wert={data.keine_post}
                                    setze={(w) => setData('keine_post', w)}
                                />
                                <Ankreuzfeld
                                    id="keine_mail"
                                    label="Keine E-Mails schicken"
                                    wert={data.keine_mail}
                                    setze={(w) => setData('keine_mail', w)}
                                    hinweis="Bescheinigungen und Rechnungen gehen dann per Post."
                                />
                                <Ankreuzfeld
                                    id="email_ungueltig"
                                    label="E-Mail-Adresse kommt zurück"
                                    wert={data.email_ungueltig}
                                    setze={(w) => setData('email_ungueltig', w)}
                                />
                                <Ankreuzfeld
                                    id="adresse_ungueltig"
                                    label="Post kommt zurück"
                                    wert={data.adresse_ungueltig}
                                    setze={(w) => setData('adresse_ungueltig', w)}
                                />
                            </div>
                        </Gruppe>

                        <Gruppe titel="Haushalt">
                            <Auswahl
                                label="Haushalt"
                                {...feld('haushalt_id')}
                                optionen={optionen.haushalte}
                                leer="Kein Haushalt"
                                hinweis="Personen im selben Haushalt erhalten Post gemeinsam."
                            />
                            <Textfeld label="Oder neuer Haushalt" {...feld('haushalt_neu')} hinweis="z.B. Familie Muster" />
                            {haushalt && haushalt.mitglieder.length > 0 && (
                                <p className="text-muted-foreground col-span-full text-sm">
                                    Ebenfalls im Haushalt:{' '}
                                    {haushalt.mitglieder.map((m, i) => (
                                        <span key={m.id}>
                                            {i > 0 && ', '}
                                            <Link href={`/kontakte/${m.id}/edit`} className="underline">
                                                {m.name}
                                            </Link>
                                        </span>
                                    ))}
                                </p>
                            )}
                        </Gruppe>

                        {Object.keys(optionen.kategorien).length > 0 && (
                            <Gruppe titel="Kategorien">
                                {Object.entries(optionen.kategorien).map(([id, name]) => (
                                    <Ankreuzfeld
                                        key={id}
                                        id={`kategorie-${id}`}
                                        label={name}
                                        wert={data.kategorien.includes(id)}
                                        setze={(w) => setData('kategorien', w ? [...data.kategorien, id] : data.kategorien.filter((k) => k !== id))}
                                    />
                                ))}
                            </Gruppe>
                        )}

                        <Textbereich label="Notiz" {...feld('notiz')} />
                    </fieldset>

                    <div className="flex flex-wrap gap-2">
                        {darfBearbeiten && (
                            <Button type="submit" disabled={processing || (!neu && !isDirty)}>
                                {neu ? 'Erfassen' : 'Speichern'}
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/kontakte">{darfBearbeiten && isDirty ? 'Abbrechen' : 'Zur Liste'}</Link>
                        </Button>
                        <Gespeichert sichtbar={!neu && recentlySuccessful && !isDirty} />
                    </div>
                </form>

                {!neu && kontakt.id && (
                    <>
                        <MitgliedschaftenBereich
                            kontaktId={kontakt.id}
                            eintraege={mitgliedschaften}
                            typen={optionen.mitgliedschaftstypen}
                            darfBearbeiten={darfBearbeiten}
                        />
                        <EmailBereich kontaktId={kontakt.id} eintraege={emails} arten={emailArten} darfBearbeiten={darfBearbeiten} />
                        <BankBereich kontaktId={kontakt.id} eintraege={bankverbindungen} darfBearbeiten={darfBearbeiten} />
                        <BeziehungenBereich
                            kontaktId={kontakt.id}
                            eintraege={beziehungen}
                            arten={optionen.beziehungsarten}
                            darfBearbeiten={darfBearbeiten}
                        />
                        <SpendenBereich
                            kontaktId={kontakt.id}
                            eintraege={spenden}
                            beitraege={beitraege}
                            guthaben={guthaben}
                            zahlungsarten={optionen.zahlungsarten}
                            kostenstellen={optionen.kostenstellen}
                            kassen={optionen.kassen}
                            darfBearbeiten={darfBearbeiten}
                        />
                        <section className="pt-abstand-m grid gap-2 border-t" aria-labelledby="dokumente">
                            <h2 id="dokumente" className="titel-abschnitt">
                                Dokumente
                            </h2>
                            <p>
                                <a
                                    href={`/kontakte/${kontakt.id}/einzahlungsschein?zweck=spende`}
                                    target="_blank"
                                    rel="noopener"
                                    className="underline"
                                >
                                    Einzahlungsschein für eine Spende (PDF)
                                </a>
                            </p>
                        </section>
                        <VerlaufBereich
                            kontaktId={kontakt.id}
                            eintraege={verlauf}
                            arten={optionen.verlaufArten}
                            gruppen={optionen.verlaufGruppen}
                            darfErfassen={darfBearbeiten && !kontakt.anonymisiert}
                        />
                    </>
                )}

                {!neu && darfBearbeiten && (
                    <section aria-labelledby="datenschutz-titel" className="pt-abstand-m grid gap-2 border-t">
                        <h2 id="datenschutz-titel" className="titel-abschnitt">
                            Auskunft
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Alle gespeicherten Daten dieser Person, z.B. wenn sie danach fragt. Das Erstellen steht im Protokoll.
                        </p>
                        <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            <a href={`/kontakte/${kontakt.id}/auskunft.pdf`} target="_blank" rel="noopener" className="underline">
                                Auskunft als PDF
                            </a>
                            <a href={`/kontakte/${kontakt.id}/auskunft.csv`} className="underline">
                                Auskunft als CSV
                            </a>
                        </p>
                    </section>
                )}

                {!neu && darfBearbeiten && !kontakt.hat_finanzdaten && (
                    <Loeschbereich
                        art="Kontakt"
                        bezeichnung={kontakt.name ?? 'Der Kontakt'}
                        url={`/kontakte/${kontakt.id}`}
                        hinweis={`${kontakt.name} wird mit Mitgliedschaften, Bankverbindungen und Beziehungen endgültig gelöscht. Doppelt erfasst? Dann besser zusammenführen.`}
                    />
                )}
                {!neu && darf?.verwalten && kontakt.hat_finanzdaten && !kontakt.anonymisiert && (
                    <Loeschbereich
                        anonymisieren
                        art="Kontakt"
                        bezeichnung={kontakt.name ?? 'dem Kontakt'}
                        url={`/kontakte/${kontakt.id}/anonymisieren`}
                        hinweis="Für Personen mit Spenden oder Beiträgen: Name, Adresse, Kontaktangaben, Bankverbindungen und Notizen werden entfernt, Mitgliedschaften enden heute. Beträge und Daten bleiben anonym erhalten, solange die Aufbewahrungsfrist der Buchhaltung läuft. Doppelt erfasst? Dann besser zusammenführen."
                    />
                )}
            </div>
        </AppLayout>
    );
}

function Bereich({ titel, children, aktion }: { titel: string; children: ReactNode; aktion?: ReactNode }) {
    const id = titel.toLowerCase().replace(/\W+/g, '-');
    return (
        <section aria-labelledby={id} className="pt-abstand-m grid gap-3 border-t">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id={id} className="titel-abschnitt">
                    {titel}
                </h2>
                {aktion}
            </div>
            {children}
        </section>
    );
}

type MitgliedschaftForm = { mitgliedschaftstyp_id: string; beitrag: string; beginn: string; ende: string };

function MitgliedschaftFormular({
    kontaktId,
    eintrag,
    typen,
    fertig,
}: {
    kontaktId: number;
    eintrag?: Mitgliedschaft;
    typen: Record<string, string>;
    fertig: () => void;
}) {
    const prefix = eintrag ? `m${eintrag.id}` : 'm-neu';
    const { data, setData, post, put, processing, errors } = useForm<MitgliedschaftForm>({
        mitgliedschaftstyp_id: eintrag ? String(eintrag.mitgliedschaftstyp_id) : (Object.keys(typen)[0] ?? ''),
        beitrag: eintrag?.beitrag !== null && eintrag?.beitrag !== undefined ? String(eintrag.beitrag) : '',
        beginn: eintrag?.beginn ?? new Date().toISOString().slice(0, 10),
        ende: eintrag?.ende ?? '',
    });
    const optionen = { preserveScroll: true, onSuccess: fertig };
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (eintrag) put(`/mitgliedschaften/${eintrag.id}`, optionen);
        else post(`/kontakte/${kontaktId}/mitgliedschaften`, optionen);
    };

    return (
        <form onSubmit={absenden} noValidate className="bg-muted/40 raster rounded-md border p-3">
            <Auswahl
                id={`${prefix}-typ`}
                label="Art"
                wert={data.mitgliedschaftstyp_id}
                setze={(w) => setData('mitgliedschaftstyp_id', w)}
                optionen={typen}
                fehler={errors.mitgliedschaftstyp_id}
                pflicht
            />
            <Textfeld
                id={`${prefix}-beitrag`}
                label={`Abweichender Beitrag (${waehrung()})`}
                wert={data.beitrag}
                setze={(w) => setData('beitrag', w)}
                fehler={errors.beitrag}
                inputMode="decimal"
                hinweis="Leer lassen für den Beitrag der Art."
            />
            <Textfeld
                id={`${prefix}-beginn`}
                label="Beginn"
                typ="date"
                wert={data.beginn}
                setze={(w) => setData('beginn', w)}
                fehler={errors.beginn}
                pflicht
            />
            <Textfeld
                id={`${prefix}-ende`}
                label="Ende"
                typ="date"
                wert={data.ende}
                setze={(w) => setData('ende', w)}
                fehler={errors.ende}
                hinweis="Bei Austritt das letzte Mitgliedsdatum."
            />
            <div className="col-span-full flex flex-wrap gap-2">
                <Button type="submit" disabled={processing}>
                    Speichern
                </Button>
                <Button type="button" variant="outline" onClick={fertig}>
                    Abbrechen
                </Button>
            </div>
            {eintrag && (
                <div className="col-span-full">
                    <EntfernenKnopf was={`Mitgliedschaft ${eintrag.typ ?? ''} ab ${datum(eintrag.beginn)}`} url={`/mitgliedschaften/${eintrag.id}`} />
                </div>
            )}
        </form>
    );
}

function MitgliedschaftenBereich({
    kontaktId,
    eintraege,
    typen,
    darfBearbeiten,
}: {
    kontaktId: number;
    eintraege: Mitgliedschaft[];
    typen: Record<string, string>;
    darfBearbeiten: boolean;
}) {
    const [offen, setOffen] = useState<number | 'neu' | null>(null);
    const keineTypen = Object.keys(typen).length === 0;

    return (
        <Bereich
            titel="Mitgliedschaften"
            aktion={
                darfBearbeiten &&
                offen !== 'neu' &&
                !keineTypen && (
                    <Button variant="outline" size="sm" onClick={() => setOffen('neu')}>
                        Mitgliedschaft erfassen
                    </Button>
                )
            }
        >
            {keineTypen && (
                <p className="text-muted-foreground text-sm">
                    Es gibt noch keine Mitgliedschaftsarten. Die Administration legt sie unter «Mitgliedschaftsarten» an.
                </p>
            )}
            {offen === 'neu' && <MitgliedschaftFormular kontaktId={kontaktId} typen={typen} fertig={() => setOffen(null)} />}
            {eintraege.length === 0 && offen !== 'neu' && !keineTypen && <p className="text-muted-foreground text-sm">Keine Mitgliedschaft.</p>}
            <ul className="grid gap-2">
                {eintraege.map((m) =>
                    offen === m.id ? (
                        <li key={m.id}>
                            <MitgliedschaftFormular kontaktId={kontaktId} eintrag={m} typen={typen} fertig={() => setOffen(null)} />
                        </li>
                    ) : (
                        <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                            <div className="grid gap-0.5">
                                <span className="flex flex-wrap items-center gap-2 font-medium">
                                    {m.typ}
                                    <span className="inline-flex items-center gap-2 text-sm font-normal">
                                        <Statusfigur figur={m.aktiv ? 'voll' : 'gestrichen'} />
                                        {m.aktiv ? 'aktiv' : 'beendet'}
                                    </span>
                                </span>
                                <span className="text-muted-foreground text-sm tabular-nums">
                                    {datum(m.beginn)}
                                    {m.ende ? ` bis ${datum(m.ende)}` : ''} · {waehrung()} {betrag(m.beitrag_effektiv)} pro Jahr
                                </span>
                            </div>
                            {darfBearbeiten && (
                                <Button variant="ghost" size="sm" onClick={() => setOffen(m.id)}>
                                    Bearbeiten<span className="sr-only">: {m.typ}</span>
                                </Button>
                            )}
                        </li>
                    ),
                )}
            </ul>
        </Bereich>
    );
}

function EmailBereich({
    kontaktId,
    eintraege,
    arten,
    darfBearbeiten,
}: {
    kontaktId: number;
    eintraege: { id: number; email: string; art: string }[];
    arten: Record<string, string>;
    darfBearbeiten: boolean;
}) {
    const [offen, setOffen] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ email: '', art: 'privat' });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/kontakte/${kontaktId}/emails`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOffen(false);
            },
        });
    };

    if (!darfBearbeiten && eintraege.length === 0) {
        return null;
    }

    return (
        <Bereich
            titel="Weitere E-Mail-Adressen"
            aktion={
                darfBearbeiten &&
                !offen && (
                    <Button variant="outline" size="sm" onClick={() => setOffen(true)}>
                        Adresse erfassen
                    </Button>
                )
            }
        >
            <p className="text-muted-foreground text-sm">Zum Nachschlagen und Finden. Briefe und Links gehen weiterhin an die Hauptadresse.</p>
            {offen && (
                <form onSubmit={absenden} noValidate className="bg-muted/40 raster border p-3">
                    <Textfeld
                        id="weitere_email"
                        label="E-Mail"
                        typ="email"
                        autoComplete="off"
                        inputMode="email"
                        wert={data.email}
                        setze={(w) => setData('email', w)}
                        fehler={errors.email}
                        pflicht
                    />
                    <Auswahl
                        id="weitere_email_art"
                        label="Art"
                        optionen={arten}
                        wert={data.art}
                        setze={(w) => setData('art', w)}
                        fehler={errors.art}
                        pflicht
                    />
                    <div className="col-span-full flex gap-2">
                        <Button type="submit" disabled={processing}>
                            Speichern
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setOffen(false);
                                clearErrors();
                            }}
                        >
                            Abbrechen
                        </Button>
                    </div>
                </form>
            )}
            {eintraege.length > 0 && (
                <ul className="grid gap-2">
                    {eintraege.map((e) => (
                        <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 border p-3">
                            <span className="grid">
                                <a href={`mailto:${e.email}`} className="text-sm [overflow-wrap:anywhere] underline-offset-4 hover:underline">
                                    {e.email}
                                </a>
                                <span className="text-muted-foreground text-sm">{e.art}</span>
                            </span>
                            {darfBearbeiten && <EntfernenKnopf was={`E-Mail ${e.email}`} url={`/kontakt-emails/${e.id}`} />}
                        </li>
                    ))}
                </ul>
            )}
        </Bereich>
    );
}

function BankBereich({
    kontaktId,
    eintraege,
    darfBearbeiten,
}: {
    kontaktId: number;
    eintraege: { id: number; iban: string; inhaber: string | null }[];
    darfBearbeiten: boolean;
}) {
    const [offen, setOffen] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({ iban: '', inhaber: '' });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/kontakte/${kontaktId}/bankverbindungen`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOffen(false);
            },
        });
    };

    return (
        <Bereich
            titel="Bankverbindungen"
            aktion={
                darfBearbeiten &&
                !offen && (
                    <Button variant="outline" size="sm" onClick={() => setOffen(true)}>
                        IBAN erfassen
                    </Button>
                )
            }
        >
            <p className="text-muted-foreground text-sm">Zahlungen von diesen Konten werden dem Kontakt automatisch zugeordnet.</p>
            {offen && (
                <form onSubmit={absenden} noValidate className="bg-muted/40 raster rounded-md border p-3">
                    <Textfeld id="iban" label="IBAN" wert={data.iban} setze={(w) => setData('iban', w)} fehler={errors.iban} pflicht />
                    <Textfeld
                        id="inhaber"
                        label="Kontoinhaberin/-inhaber"
                        wert={data.inhaber}
                        setze={(w) => setData('inhaber', w)}
                        fehler={errors.inhaber}
                        hinweis="Nur nötig, wenn abweichend."
                    />
                    <div className="col-span-full flex gap-2">
                        <Button type="submit" disabled={processing}>
                            Speichern
                        </Button>
                        <Button type="button" variant="outline" onClick={() => setOffen(false)}>
                            Abbrechen
                        </Button>
                    </div>
                </form>
            )}
            {eintraege.length > 0 && (
                <ul className="grid gap-2">
                    {eintraege.map((b) => (
                        <li key={b.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                            <span className="grid">
                                <span className="font-mono text-sm [overflow-wrap:anywhere]">{b.iban}</span>
                                {b.inhaber && <span className="text-muted-foreground text-sm">{b.inhaber}</span>}
                            </span>
                            {darfBearbeiten && <EntfernenKnopf was={`IBAN ${b.iban}`} url={`/bankverbindungen/${b.id}`} />}
                        </li>
                    ))}
                </ul>
            )}
        </Bereich>
    );
}

function BeziehungenBereich({
    kontaktId,
    eintraege,
    arten,
    darfBearbeiten,
}: {
    kontaktId: number;
    eintraege: Props['beziehungen'];
    arten: Record<string, string>;
    darfBearbeiten: boolean;
}) {
    const [offen, setOffen] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm<{ bezogener_kontakt_id: number | null; art: string }>({
        bezogener_kontakt_id: null,
        art: 'ansprechperson',
    });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/kontakte/${kontaktId}/beziehungen`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOffen(false);
            },
        });
    };

    return (
        <Bereich
            titel="Beziehungen"
            aktion={
                darfBearbeiten &&
                !offen && (
                    <Button variant="outline" size="sm" onClick={() => setOffen(true)}>
                        Beziehung erfassen
                    </Button>
                )
            }
        >
            {offen && (
                <form onSubmit={absenden} noValidate className="bg-muted/40 grid gap-4 rounded-md border p-3">
                    <Auswahl
                        id="beziehung-art"
                        label="Art der Beziehung"
                        wert={data.art}
                        setze={(w) => setData('art', w)}
                        optionen={arten}
                        fehler={errors.art}
                        pflicht
                    />
                    <KontaktAuswahl
                        label="Mit Kontakt"
                        ohne={kontaktId}
                        gewaehlt={data.bezogener_kontakt_id}
                        setze={(id) => setData('bezogener_kontakt_id', id)}
                        fehler={errors.bezogener_kontakt_id}
                    />
                    <div className="flex gap-2">
                        <Button type="submit" disabled={processing || !data.bezogener_kontakt_id}>
                            Speichern
                        </Button>
                        <Button type="button" variant="outline" onClick={() => setOffen(false)}>
                            Abbrechen
                        </Button>
                    </div>
                </form>
            )}
            {eintraege.length === 0 && !offen && <p className="text-muted-foreground text-sm">Keine Beziehungen.</p>}
            {eintraege.length > 0 && (
                <ul className="grid gap-2">
                    {eintraege.map((b) => (
                        <li key={`${b.richtung}-${b.id}`} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                            <span>
                                <span className="text-muted-foreground text-sm">{b.richtung === 'von' ? b.art : `${b.art} von`}: </span>
                                <Link href={`/kontakte/${b.kontakt_id}/edit`} className="underline">
                                    {b.name}
                                </Link>
                            </span>
                            {darfBearbeiten && <EntfernenKnopf was={`Beziehung zu ${b.name}`} url={`/beziehungen/${b.id}`} />}
                        </li>
                    ))}
                </ul>
            )}
        </Bereich>
    );
}

function SpendenBereich({
    kontaktId,
    eintraege,
    beitraege,
    guthaben,
    zahlungsarten,
    kostenstellen,
    kassen,
    darfBearbeiten,
}: {
    kontaktId: number;
    eintraege: SpendeZeile[];
    beitraege: Props['beitraege'];
    guthaben: string;
    zahlungsarten: Record<string, string>;
    kostenstellen: Record<string, string>;
    kassen: Record<string, string>;
    darfBearbeiten: boolean;
}) {
    const [offen, setOffen] = useState(false);
    const heute = new Date().toISOString().slice(0, 10);
    const { data, setData, post, processing, errors, reset } = useForm({
        betrag: '',
        datum: heute,
        zahlungsart: 'bar',
        zweck: '',
        kostenstelle: '',
        kasse: '',
        vermerk: '',
    });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/kontakte/${kontaktId}/spenden`, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setOffen(false);
            },
        });
    };

    return (
        <Bereich
            titel="Spenden und Beiträge"
            aktion={
                darfBearbeiten &&
                !offen && (
                    <Button variant="outline" size="sm" onClick={() => setOffen(true)}>
                        Spende erfassen
                    </Button>
                )
            }
        >
            <p className="text-muted-foreground text-sm">
                Überweisungen kommen über den Kontoauszug. Von Hand nur Barspenden und Spenden früherer Jahre erfassen.
            </p>
            {offen && (
                <form onSubmit={absenden} noValidate className="bg-muted/40 raster rounded-md border p-3">
                    <Textfeld
                        id="spende_betrag"
                        label={`Betrag (${waehrung()})`}
                        inputMode="decimal"
                        wert={data.betrag}
                        setze={(w) => setData('betrag', w)}
                        fehler={errors.betrag}
                        pflicht
                    />
                    <Textfeld
                        id="spende_datum"
                        label="Datum"
                        typ="date"
                        wert={data.datum}
                        setze={(w) => setData('datum', w)}
                        fehler={errors.datum}
                        pflicht
                    />
                    <Auswahl
                        id="spende_art"
                        label="Zahlungsart"
                        optionen={zahlungsarten}
                        wert={data.zahlungsart}
                        setze={(w) => setData('zahlungsart', w)}
                        fehler={errors.zahlungsart}
                    />
                    {data.zahlungsart === 'bar' && Object.keys(kassen).length > 1 && (
                        <Auswahl
                            id="spende_kasse"
                            label="Kasse"
                            {...kassenAuswahl(kassen)}
                            wert={data.kasse}
                            setze={(w) => setData('kasse', w)}
                            fehler={errors.kasse}
                        />
                    )}
                    <Textfeld id="spende_zweck" label="Zweck (optional)" wert={data.zweck} setze={(w) => setData('zweck', w)} fehler={errors.zweck} />
                    {Object.keys(kostenstellen).length > 0 && (
                        <Auswahl
                            id="spende_kostenstelle"
                            label="Kostenstelle"
                            optionen={kostenstellen}
                            leer="Keine"
                            wert={data.kostenstelle}
                            setze={(w) => setData('kostenstelle', w)}
                            fehler={errors.kostenstelle}
                        />
                    )}
                    <Textfeld
                        id="spende_vermerk"
                        label="Vermerk (optional)"
                        wert={data.vermerk}
                        setze={(w) => setData('vermerk', w)}
                        fehler={errors.vermerk}
                        className="col-span-full"
                    />
                    <div className="col-span-full flex gap-2">
                        <Button type="submit" disabled={processing}>
                            Speichern
                        </Button>
                        <Button type="button" variant="outline" onClick={() => setOffen(false)}>
                            Abbrechen
                        </Button>
                    </div>
                </form>
            )}
            {guthaben !== betrag(0) && (
                <p className="text-sm">
                    Guthaben: {waehrung()} {guthaben}, wird mit dem nächsten Beitrag verrechnet.
                </p>
            )}
            {beitraege.length > 0 && (
                <ul className="grid gap-2" aria-label="Beitragsrechnungen">
                    {beitraege.map((b) => (
                        <li key={b.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                            <span>
                                Beitrag {b.jahr}, {waehrung()} <span className="tabular-nums">{b.betrag}</span>
                            </span>
                            <span className="text-muted-foreground flex items-center gap-2 text-sm">
                                <Statusfigur figur={figurFuerBeitrag(b.status)} className="text-foreground" />
                                {b.statusText}
                                {b.status !== 'bezahlt' && b.status !== 'erlassen' ? `, offen ${waehrung()} ${b.offen}` : ''}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {eintraege.length > 0 && (
                <ul className="grid gap-2" aria-label="Spenden">
                    {eintraege.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                            <span className="grid">
                                <span className={s.storniert ? 'line-through' : undefined}>
                                    {datum(s.datum)}, {waehrung()} <span className="tabular-nums">{s.betrag}</span>
                                    {s.storniert && <span className="sr-only"> (rückgebucht)</span>}
                                </span>
                                <span className="text-muted-foreground text-sm">
                                    {[s.art, s.zweck, s.kostenstelle, s.storniert ? 'rückgebucht' : null].filter(Boolean).join(' · ')}
                                </span>
                            </span>
                            {s.bankbuchung_id ? (
                                <Link href={`/zahlungen/${s.bankbuchung_id}`} className="text-sm underline">
                                    Zahlung ansehen
                                </Link>
                            ) : (
                                darfBearbeiten && s.manuell && <EntfernenKnopf was={`Spende vom ${datum(s.datum)}`} url={`/spenden/${s.id}`} />
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Bereich>
    );
}
