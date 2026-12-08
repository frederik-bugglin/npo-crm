import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import OeffentlichLayout, { type OeffentlicheOrganisation } from '@/layouts/oeffentlich-layout';
import { datum } from '@/lib/format';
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
    anreden: Record<string, string>;
    laender: Record<string, string>;
};

const NAMEN: Record<string, string> = {
    anrede: 'Anrede',
    titel: 'Titel',
    vorname: 'Vorname',
    nachname: 'Nachname',
    firma: 'Name der Organisation',
    adresszusatz: 'Adresszusatz',
    strasse: 'Strasse und Nummer',
    postfach: 'Postfach',
    plz: 'PLZ',
    ort: 'Ort',
    land: 'Land',
    email: 'E-Mail',
    telefon: 'Telefon',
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
    telefon: 'tel',
};

export default function Oeffentlich({ organisation, felder, werte, nachricht, stand, frist, anreden, laender }: Props) {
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
            <OeffentlichLayout titel="Danke" organisation={organisation}>
                <section className="grid gap-3" aria-labelledby="danke-titel">
                    <h1 id="danke-titel" ref={dankeRef} tabIndex={-1} className="text-xl font-semibold outline-none">
                        Danke, das ist angekommen.
                    </h1>
                    <p>
                        {organisation.name} prüft deine Angaben und übernimmt sie. Bis {datum(frist)} kannst du über denselben Link noch etwas ändern.
                    </p>
                    <div>
                        <Button variant="outline" onClick={() => router.reload()}>
                            Angaben nochmals ansehen
                        </Button>
                    </div>
                </section>
            </OeffentlichLayout>
        );
    }

    const feld = (f: string) => ({
        id: f,
        label: NAMEN[f] ?? f,
        wert: data[f as keyof typeof data] ?? '',
        setze: (w: string) => setData(f as keyof typeof data, w),
        fehler: errors[f as keyof typeof errors],
    });

    return (
        <OeffentlichLayout titel="Angaben prüfen" organisation={organisation}>
            <div className="grid gap-2">
                <h1 className="text-xl font-semibold">Stimmen deine Angaben noch?</h1>
                <p className="text-muted-foreground">
                    So hat {organisation.name} dich erfasst. Korrigiere, was nicht mehr stimmt, oder bestätige mit einem Klick. Bitte bis{' '}
                    {datum(frist)}.
                </p>
                {stand === 'eingereicht' && (
                    <p className="rounded-md border p-3 text-sm">
                        Du hast schon Änderungen geschickt. Hier siehst du sie und kannst sie noch anpassen.
                    </p>
                )}
            </div>

            <div>
                <Button
                    size="lg"
                    disabled={processing}
                    onClick={() => router.post(window.location.pathname, { alles_stimmt: true }, { preserveScroll: true })}
                >
                    Alles stimmt
                </Button>
            </div>

            <form onSubmit={absenden} noValidate className="grid gap-4 border-t pt-6">
                <h2 className="font-medium">Etwas korrigieren</h2>
                <FehlerUebersicht fehler={errors} />
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {felder.map((f) =>
                        f === 'anrede' ? (
                            <Auswahl key={f} {...feld(f)} optionen={anreden} leer="Keine Angabe" />
                        ) : f === 'land' ? (
                            <Auswahl key={f} {...feld(f)} optionen={laender} />
                        ) : (
                            <Textfeld
                                key={f}
                                {...feld(f)}
                                pflicht={f === 'nachname' || f === 'firma'}
                                typ={f === 'email' ? 'email' : f === 'telefon' ? 'tel' : 'text'}
                                inputMode={f === 'email' ? 'email' : f === 'telefon' ? 'tel' : f === 'plz' ? 'numeric' : undefined}
                                autoComplete={AUTOCOMPLETE[f]}
                                className={f === 'strasse' || f === 'email' ? 'sm:col-span-2' : undefined}
                            />
                        ),
                    )}
                    <Textbereich
                        id="nachricht"
                        label="Nachricht (optional)"
                        wert={data.nachricht}
                        setze={(w) => setData('nachricht', w)}
                        fehler={errors.nachricht}
                        zeilen={3}
                        hinweis="z.B. «Wir sind umgezogen» oder «Bitte keine Briefe mehr»"
                        className="sm:col-span-2"
                    />
                </div>
                <div>
                    <Button type="submit" disabled={processing}>
                        Änderungen senden
                    </Button>
                </div>
                <p className="text-muted-foreground text-sm">Deine Änderungen gelten erst, wenn {organisation.name} sie übernommen hat.</p>
            </form>
        </OeffentlichLayout>
    );
}
