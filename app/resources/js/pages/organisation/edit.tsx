import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Dateifeld, Gruppe, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { Meldung } from '@/components/bausteine/meldung';
import { PlzOrt } from '@/components/bausteine/plz-ort';
import { Signatur, Zertifikat } from '@/components/organisation/signatur';
import { Person, Unterzeichnende } from '@/components/organisation/unterzeichnende';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Angaben = {
    name: string;
    adresszusatz: string | null;
    strasse: string | null;
    plz: string | null;
    ort: string | null;
    land: string;
    waehrung: string;
    zahlenformat: string;
    email: string | null;
    telefon: string | null;
    website: string | null;
    uid: string | null;
    iban: string;
    qr_iban: string;
    auto_spende: boolean;
    anredeform: string;
    mail_limit_stunde: string;
    bescheinigung_minimum: string;
    bescheinigung_hinweis: string;
    dank_ab: string;
    dank_persoenlich_ab: string;
};

type Design = {
    logo_position: string;
    logo_breite: number;
    farbe: string;
    adressfeld: string;
    rand: number;
    fusszeile: string;
    hat_logo: boolean;
    schrift_titel: string | null;
    schrift_text: string | null;
    schrift_text_fett: string | null;
};

type Props = {
    organisation: Angaben;
    design: Design;
    standardHinweis: string;
    unterzeichnende: Person[];
    signatur: Zertifikat | null;
    bereit: boolean;
    laender: Record<string, string>;
    waehrungen: Record<string, string>;
    zahlenformate: Record<string, string>;
    waehrungFest: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Organisation', href: '/organisation' }];
const seiten = { links: 'Links', rechts: 'Rechts' };
const schriftLabel = { schrift_text: 'Schrift für Text', schrift_text_fett: 'Schrift für Text, fett', schrift_titel: 'Schrift für Titel' };
const schriftHinweis = {
    schrift_text: 'TrueType (.ttf). Ohne Datei: Helvetica.',
    schrift_text_fett: 'Der fette Schnitt derselben Schrift. Ohne Datei: der normale Schnitt.',
    schrift_titel: 'Ohne Datei: die Schrift für Text.',
};

export default function Organisation({
    organisation,
    design,
    standardHinweis,
    unterzeichnende,
    signatur,
    bereit,
    laender,
    waehrungen,
    zahlenformate,
    waehrungFest,
}: Props) {
    const { auto_spende, ...texte } = organisation;
    const angaben = useForm({
        ...(Object.fromEntries(Object.entries(texte).map(([k, v]) => [k, v ?? ''])) as Record<Exclude<keyof Angaben, 'auto_spende'>, string>),
        auto_spende,
    });
    const bild = useForm({
        logo_position: design.logo_position,
        logo_breite: String(design.logo_breite),
        farbe: design.farbe,
        adressfeld: design.adressfeld,
        rand: String(design.rand),
        fusszeile: design.fusszeile ?? '',
        logo: null as File | null,
        schrift_titel: null as File | null,
        schrift_text: null as File | null,
        schrift_text_fett: null as File | null,
        entferne: [] as string[],
    });

    const speichereAngaben = (e: FormEvent) => {
        e.preventDefault();
        angaben.put('/organisation', { preserveScroll: true, onSuccess: () => angaben.setDefaults() });
    };
    const speichereBild = (e: FormEvent) => {
        e.preventDefault();
        bild.post('/organisation/erscheinungsbild', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => bild.reset('logo', 'schrift_titel', 'schrift_text', 'schrift_text_fett', 'entferne'),
        });
    };
    const entfernen = (schluessel: string, an: boolean) =>
        bild.setData('entferne', an ? [...bild.data.entferne, schluessel] : bild.data.entferne.filter((s) => s !== schluessel));
    const feld = (k: Exclude<keyof Angaben, 'auto_spende'>) => ({
        id: k,
        wert: angaben.data[k],
        setze: (w: string) => angaben.setData(k, w),
        fehler: angaben.errors[k],
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Organisation" />
            <div className="flex max-w-3xl flex-col gap-8 p-4">
                <div className="grid gap-2">
                    <h1 className="titel-seite">Organisation</h1>
                    <Meldung />
                    {!bereit && (
                        <p className="text-sm">
                            Für Einzahlungsscheine fehlen noch Konto oder Adresse. Ergänze IBAN, Postleitzahl und Ort, dann erscheint der Zahlteil auf
                            Rechnungen und Briefen.
                        </p>
                    )}
                </div>

                <form onSubmit={speichereAngaben} noValidate className="grid gap-6">
                    <FehlerUebersicht fehler={angaben.errors} />
                    <Gruppe titel="Name und Adresse">
                        <Textfeld {...feld('name')} label="Name" pflicht className="col-span-full" autoComplete="organization" />
                        <Textfeld {...feld('adresszusatz')} label="Adresszusatz" className="col-span-full" hinweis="z.B. c/o Kassierin" />
                        <Textfeld {...feld('strasse')} label="Strasse und Nummer" className="col-span-full" />
                        <PlzOrt
                            plz={angaben.data.plz ?? ''}
                            ort={angaben.data.ort ?? ''}
                            land={angaben.data.land}
                            setzePlz={(w) => angaben.setData('plz', w)}
                            setzeOrt={(w) => angaben.setData('ort', w)}
                            setzeLand={(w) => angaben.setData('land', w)}
                            fehlerPlz={angaben.errors.plz}
                            fehlerOrt={angaben.errors.ort}
                            labelPlz="Postleitzahl"
                        />
                        <Auswahl {...feld('land')} label="Land" optionen={laender} />
                    </Gruppe>
                    <Gruppe titel="Währung und Zahlen">
                        {/* Amounts carry no currency of their own, so it is locked once there are any. */}
                        <fieldset disabled={waehrungFest} className="grid min-w-0">
                            <Auswahl
                                {...feld('waehrung')}
                                label="Währung"
                                optionen={waehrungen}
                                hinweis={
                                    waehrungFest
                                        ? 'Es sind schon Beträge erfasst, die Währung bleibt deshalb fest.'
                                        : 'Später nicht mehr änderbar, sobald Beträge erfasst sind.'
                                }
                            />
                        </fieldset>
                        <Auswahl
                            {...feld('zahlenformat')}
                            label="Zahlenformat"
                            optionen={zahlenformate}
                            hinweis="So erscheinen Beträge auf Seiten, Briefen und Bescheinigungen."
                        />
                    </Gruppe>
                    <Gruppe titel="Kontakt">
                        <Textfeld {...feld('email')} label="E-Mail" typ="email" inputMode="email" />
                        <Textfeld {...feld('telefon')} label="Telefon" typ="tel" inputMode="tel" />
                        <Textfeld {...feld('website')} label="Website" />
                        <Textfeld {...feld('uid')} label="UID" hinweis="Unternehmens-Identifikationsnummer, falls vorhanden, z.B. CHE-123.456.789" />
                        <Auswahl
                            {...feld('anredeform')}
                            label="Anrede in Briefen"
                            optionen={{ du: 'du', sie: 'Sie' }}
                            hinweis="Gilt für alle Kontakte, bei denen nichts anderes eingestellt ist. Die Texte dazu passt du unter «Vorlagen» an."
                        />
                    </Gruppe>
                    <Gruppe titel="Konto für Zahlungen">
                        <Textfeld
                            {...feld('iban')}
                            label="IBAN"
                            className="col-span-full"
                            hinweis="Einzahlungsscheine erhalten dann eine Referenz, die mit RF beginnt."
                        />
                        <Textfeld
                            {...feld('qr_iban')}
                            label="QR-IBAN (optional)"
                            className="col-span-full"
                            hinweis="Gibt euch die Bank eine QR-IBAN, wird sie bevorzugt. Die Referenz ist dann 27-stellig."
                        />
                        <div className="col-span-full">
                            <Ankreuzfeld
                                id="auto_spende"
                                label="Zahlungen bekannter Personen ohne offenen Beitrag als Spende verbuchen"
                                wert={angaben.data.auto_spende}
                                setze={(w) => angaben.setData('auto_spende', w)}
                                hinweis="Nur einschalten, wenn ihr fast ausschliesslich Spenden erhaltet. Sonst landen solche Zahlungen in der Prüfliste, damit z.B. Anlassgebühren nicht auf der Spendenbescheinigung erscheinen."
                            />
                        </div>
                    </Gruppe>
                    <Gruppe titel="E-Mail-Versand">
                        <Textfeld
                            {...feld('mail_limit_stunde')}
                            label="Mails pro Stunde"
                            inputMode="numeric"
                            hinweis="Höchstens so viele Mails pro Stunde. Frag deinen Hosting-Anbieter nach seinem Limit, oft sind es 100 bis 500."
                        />
                    </Gruppe>
                    <Gruppe titel="Verdankung">
                        <Textfeld
                            {...feld('dank_ab')}
                            label={`Dankesbrief ab ${waehrung()}`}
                            inputMode="decimal"
                            hinweis="Für kleinere Beträge schlägt das CRM keinen Brief vor. Leer lassen für alle Spenden."
                        />
                        <Textfeld
                            {...feld('dank_persoenlich_ab')}
                            label={`Persönlich verdanken ab ${waehrung()}`}
                            inputMode="decimal"
                            hinweis="Grössere Spenden verdankt der Vorstand persönlich statt per Serienbrief. Leer lassen, wenn nie."
                        />
                    </Gruppe>
                    <Gruppe titel="Spendenbescheinigungen">
                        <Textfeld
                            {...feld('bescheinigung_minimum')}
                            label={`Mindestbetrag pro Jahr in ${waehrung()}`}
                            inputMode="decimal"
                            hinweis="Wer im Jahr weniger gibt, erhält keine Bescheinigung. Leer lassen für alle."
                        />
                        <Textbereich
                            {...feld('bescheinigung_hinweis')}
                            label="Pflichthinweis"
                            zeilen={4}
                            className="col-span-full"
                            hinweis={`Steht auf jeder Bescheinigung. Leer lassen für den Standard: «${standardHinweis}»`}
                        />
                    </Gruppe>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" disabled={angaben.processing || !angaben.isDirty}>
                            Angaben speichern
                        </Button>
                        <Gespeichert sichtbar={angaben.recentlySuccessful && !angaben.isDirty} />
                    </div>
                </form>

                <Unterzeichnende personen={unterzeichnende} />

                <Signatur zertifikat={signatur} />

                <form onSubmit={speichereBild} noValidate className="grid gap-6 border-t pt-8">
                    <div className="grid gap-1">
                        <h2 className="titel-abschnitt">Erscheinungsbild</h2>
                        <p className="text-muted-foreground text-sm">
                            Gilt für alle Briefe, Rechnungen und Bescheinigungen. Den Zahlteil schreibt die Bank vor, er bleibt unverändert.{' '}
                            <Link href="/vorlagen" className="underline">
                                Texte bearbeiten
                            </Link>
                        </p>
                    </div>
                    <FehlerUebersicht fehler={bild.errors} />
                    <Gruppe titel="Logo">
                        <Dateifeld
                            id="logo"
                            label={design.hat_logo ? 'Neues Logo' : 'Logo'}
                            accept="image/png,image/jpeg"
                            setze={(d) => bild.setData('logo', d)}
                            fehler={bild.errors.logo}
                            hinweis="PNG oder JPG, höchstens 2 MB."
                            className="col-span-full"
                        />
                        {design.hat_logo && (
                            <div className="col-span-full">
                                <Ankreuzfeld
                                    id="logo_weg"
                                    label="Logo entfernen"
                                    wert={bild.data.entferne.includes('logo')}
                                    setze={(a) => entfernen('logo', a)}
                                />
                            </div>
                        )}
                        <Auswahl
                            id="logo_position"
                            label="Position"
                            optionen={seiten}
                            wert={bild.data.logo_position}
                            setze={(w) => bild.setData('logo_position', w)}
                        />
                        <Textfeld
                            id="logo_breite"
                            label="Breite in mm"
                            inputMode="numeric"
                            wert={bild.data.logo_breite}
                            setze={(w) => bild.setData('logo_breite', w)}
                            fehler={bild.errors.logo_breite}
                            hinweis="15 bis 80"
                        />
                    </Gruppe>
                    <Gruppe titel="Schriften">
                        {(['schrift_text', 'schrift_text_fett', 'schrift_titel'] as const).map((k) => (
                            <div key={k} className="grid gap-2">
                                <Dateifeld
                                    id={k}
                                    label={schriftLabel[k]}
                                    accept=".ttf"
                                    setze={(d) => bild.setData(k, d)}
                                    fehler={bild.errors[k]}
                                    hinweis={design[k] ? `Aktuell: ${design[k]}` : schriftHinweis[k]}
                                />
                                {design[k] && (
                                    <Ankreuzfeld
                                        id={`${k}_weg`}
                                        label="Schrift entfernen"
                                        wert={bild.data.entferne.includes(k)}
                                        setze={(a) => entfernen(k, a)}
                                    />
                                )}
                            </div>
                        ))}
                        <p className="text-muted-foreground col-span-full text-sm">
                            Gilt für alle PDF-Dokumente ausser dem QR-Zahlteil, für den die Bankenvorgabe Arial oder Helvetica verlangt. Prüft vorher,
                            ob die Lizenz der Schrift das Einbetten in PDF-Dokumente erlaubt.
                        </p>
                    </Gruppe>
                    <Gruppe titel="Farbe und Aufbau">
                        <Textfeld
                            id="farbe"
                            label="Farbe für Titel"
                            wert={bild.data.farbe}
                            setze={(w) => bild.setData('farbe', w)}
                            fehler={bild.errors.farbe}
                            hinweis="Hex-Wert, z.B. #1f2937"
                        />
                        <Auswahl
                            id="adressfeld"
                            label="Adressfeld"
                            optionen={seiten}
                            wert={bild.data.adressfeld}
                            setze={(w) => bild.setData('adressfeld', w)}
                            hinweis="Passend zum Fenster eurer Couverts."
                        />
                        <Textfeld
                            id="rand"
                            label="Seitenrand in mm"
                            inputMode="numeric"
                            wert={bild.data.rand}
                            setze={(w) => bild.setData('rand', w)}
                            fehler={bild.errors.rand}
                            hinweis="10 bis 30"
                        />
                        <Textfeld
                            id="fusszeile"
                            label="Fusszeile"
                            wert={bild.data.fusszeile}
                            setze={(w) => bild.setData('fusszeile', w)}
                            fehler={bild.errors.fusszeile}
                            hinweis="Erscheint auf Seiten ohne Zahlteil."
                        />
                    </Gruppe>
                    <div>
                        <Button type="submit" disabled={bild.processing}>
                            Erscheinungsbild speichern
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
