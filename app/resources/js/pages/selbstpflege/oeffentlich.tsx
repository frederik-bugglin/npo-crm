import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Telefonfeld, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { PlzOrt } from '@/components/bausteine/plz-ort';
import { Button } from '@/components/ui/button';
import OeffentlichLayout, { type OeffentlicheOrganisation } from '@/layouts/oeffentlich-layout';
import { type SelbstpflegeTexte } from '@/lib/selbstpflege-texte';
import { router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useEffect, useRef } from 'react';

type Props = {
    organisation: OeffentlicheOrganisation;
    typ: 'person' | 'organisation';
    felder: string[];
    werte: Record<string, string>;
    nachricht: string;
    stand: 'offen' | 'bestaetigt' | 'eingereicht';
    frist: string;
    texte: SelbstpflegeTexte;
};

const AUTOCOMPLETE: Record<string, string> = {
    vorname: 'given-name',
    nachname: 'family-name',
    firma: 'organization',
    strasse: 'address-line1',
    adresszusatz: 'address-line2',
    plz: 'postal-code',
    ort: 'address-level2',
    email: 'email',
};

export default function Oeffentlich({ organisation, felder, werte, nachricht, stand, texte: t }: Props) {
    const danke = usePage<{ status?: string }>().props.status === 'danke';
    const { data, setData, post, processing, errors } = useForm({ ...werte, nachricht });
    const dankeRef = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (danke) dankeRef.current?.focus();
    }, [danke]);

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(window.location.pathname, { preserveScroll: true });
    };

    if (danke) {
        return (
            <OeffentlichLayout titel={t.danke_seite} organisation={organisation} fragen={t.fragen}>
                <section className="grid gap-3" aria-labelledby="danke-titel">
                    <h1 id="danke-titel" ref={dankeRef} tabIndex={-1} className="titel-seite outline-none">
                        {t.danke_titel}
                    </h1>
                    <p>{t.danke_text}</p>
                    <div>
                        <Button variant="outline" onClick={() => router.reload()}>
                            {t.nochmals}
                        </Button>
                    </div>
                </section>
            </OeffentlichLayout>
        );
    }

    // Postcode and place go together, with suggestions from the official directory.
    const mitVerzeichnis = felder.includes('plz') && felder.includes('ort');

    const feld = (f: string) => ({
        id: f,
        label: t.felder[f] ?? f,
        wert: data[f as keyof typeof data] ?? '',
        setze: (w: string) => setData(f as keyof typeof data, w),
        fehler: errors[f as keyof typeof errors],
    });

    return (
        <OeffentlichLayout titel={t.titel} organisation={organisation} fragen={t.fragen}>
            <div className="grid gap-2">
                <h1 className="titel-seite">{t.frage}</h1>
                <p className="text-muted-foreground">{t.einleitung}</p>
                {stand === 'eingereicht' && <p className="rounded-md border p-3 text-sm">{t.schon_eingereicht}</p>}
            </div>

            <div>
                <Button
                    size="lg"
                    disabled={processing}
                    onClick={() => router.post(window.location.pathname, { alles_stimmt: true }, { preserveScroll: true })}
                >
                    {t.alles_stimmt}
                </Button>
            </div>

            <form onSubmit={absenden} noValidate className="grid gap-4 border-t pt-6">
                <h2 className="titel-abschnitt">{t.korrigieren}</h2>
                <FehlerUebersicht fehler={errors} texte={{ eins: t.fehler_eins, mehrere: t.fehler_mehrere }} />
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {felder.map((f) =>
                        mitVerzeichnis && f === 'ort' ? null : mitVerzeichnis && f === 'plz' ? (
                            <PlzOrt
                                key={f}
                                plz={feld('plz').wert}
                                ort={feld('ort').wert}
                                land={felder.includes('land') ? feld('land').wert : undefined}
                                setzePlz={feld('plz').setze}
                                setzeOrt={feld('ort').setze}
                                setzeLand={felder.includes('land') ? feld('land').setze : undefined}
                                fehlerPlz={feld('plz').fehler}
                                fehlerOrt={feld('ort').fehler}
                                labelPlz={t.felder.plz}
                                labelOrt={t.felder.ort}
                                meldungErgaenzt={(w) => t.ergaenzt.replace(':wert', w)}
                            />
                        ) : f === 'anrede' ? (
                            <Auswahl key={f} {...feld(f)} optionen={t.anreden} leer={t.keine_angabe} />
                        ) : f === 'land' ? (
                            <Auswahl key={f} {...feld(f)} optionen={t.laender} />
                        ) : f === 'telefon' ? (
                            <Telefonfeld key={f} {...feld(f)} labelVorwahl={t.vorwahl} />
                        ) : (
                            <Textfeld
                                key={f}
                                {...feld(f)}
                                pflicht={f === 'nachname' || f === 'firma'}
                                typ={f === 'email' ? 'email' : 'text'}
                                inputMode={f === 'email' ? 'email' : f === 'plz' ? 'numeric' : undefined}
                                autoComplete={AUTOCOMPLETE[f]}
                                className={f === 'strasse' || f === 'email' ? 'col-span-full' : undefined}
                            />
                        ),
                    )}
                    <Textbereich
                        id="nachricht"
                        label={t.nachricht}
                        wert={data.nachricht}
                        setze={(w) => setData('nachricht', w)}
                        fehler={errors.nachricht}
                        zeilen={3}
                        hinweis={t.nachricht_hinweis}
                        className="col-span-full"
                    />
                </div>
                <div>
                    <Button type="submit" disabled={processing}>
                        {t.senden}
                    </Button>
                </div>
                <p className="text-muted-foreground text-sm">{t.gilt_erst}</p>
            </form>
        </OeffentlichLayout>
    );
}
