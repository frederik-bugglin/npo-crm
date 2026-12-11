import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Textfeld } from '@/components/bausteine/felder';
import { KontaktAuswahl, type Treffer } from '@/components/bausteine/kontakt-auswahl';
import { PlzOrt } from '@/components/bausteine/plz-ort';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { waehrung } from '@/lib/format';
import { useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

export type Passend = { id: number; name: string; adresse: string; gruende: string[] };

export type KontaktAngaben = Record<'typ' | 'vorname' | 'nachname' | 'firma' | 'strasse' | 'plz' | 'ort' | 'land' | 'sprache', string>;

export type KontaktOptionen = { typen: Record<string, string>; laender: Record<string, string>; sprachen: Record<string, string> };

type Zahlung = { id: number; betrag: string; gegenpartei: string | null; adresse: string | null; mitteilung: string | null };

type Props = {
    buchung: Zahlung;
    passende: Passend[];
    angaben: KontaktAngaben | null;
    optionen: KontaktOptionen;
    gewaehlt: boolean;
    // Opens by itself, because nobody could be matched for certain.
    sofort: boolean;
    waehle: (kontakt: { id: number; name: string }) => void;
};

/** Who is behind a payment: proposals with their reasons, a search, or a new contact from the payer's details. */
export function ZahlungsKontakt({ buchung, passende, angaben, optionen, gewaehlt, sofort, waehle }: Props) {
    const [offen, setOffen] = useState(sofort);
    // Without proposals the new contact is the most likely answer.
    const start = passende.length === 0 && !gewaehlt && angaben ? 'neu' : 'wahl';
    const [ansicht, setAnsicht] = useState<'wahl' | 'neu'>(start);

    const uebernimm = (kontakt: { id: number; name: string }) => {
        waehle(kontakt);
        setOffen(false);
    };

    return (
        <Dialog
            open={offen}
            onOpenChange={(neu) => {
                if (neu) setAnsicht(start);
                setOffen(neu);
            }}
        >
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    {gewaehlt ? 'Anderen Kontakt wählen' : 'Kontakt wählen oder erstellen'}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[92dvh] content-start overflow-y-auto">
                <DialogHeader className="text-left">
                    <DialogTitle>{ansicht === 'neu' ? 'Neuer Kontakt' : 'Von wem ist diese Zahlung?'}</DialogTitle>
                    <DialogDescription className="[overflow-wrap:anywhere]">
                        {waehrung()} {buchung.betrag} von {[buchung.gegenpartei ?? 'Unbekannt', buchung.adresse].filter(Boolean).join(', ')}
                        {buchung.mitteilung && `. Mitteilung: ${buchung.mitteilung}`}
                    </DialogDescription>
                </DialogHeader>
                {ansicht === 'neu' && angaben ? (
                    <NeuerKontakt
                        buchungId={buchung.id}
                        angaben={angaben}
                        optionen={optionen}
                        ohneTreffer={passende.length === 0}
                        zurueck={() => setAnsicht('wahl')}
                        fertig={() => setOffen(false)}
                    />
                ) : (
                    <Wahl passende={passende} uebernimm={uebernimm} neu={() => setAnsicht('neu')} />
                )}
            </DialogContent>
        </Dialog>
    );
}

function Wahl({ passende, uebernimm, neu }: { passende: Passend[]; uebernimm: (kontakt: { id: number; name: string }) => void; neu: () => void }) {
    const [gesucht, setGesucht] = useState<Treffer | null>(null);

    return (
        <div className="grid min-w-0 gap-5">
            {passende.length > 0 && (
                <section aria-labelledby="passende-titel" className="grid gap-2">
                    <h3 id="passende-titel" className="beschriftung">
                        Passende Kontakte
                    </h3>
                    <ul className="grid border-t">
                        {passende.map((k) => (
                            <li key={k.id} className="border-b">
                                <button
                                    type="button"
                                    onClick={() => uebernimm(k)}
                                    className="hover:bg-muted focus-visible:outline-ring grid w-full gap-0.5 px-2 py-3 text-left text-sm [overflow-wrap:anywhere] focus-visible:outline-2 focus-visible:-outline-offset-2"
                                >
                                    <span className="text-base font-semibold">{k.name}</span>
                                    {k.adresse && <span>{k.adresse}</span>}
                                    <span className="text-muted-foreground">{k.gruende.join(', ')}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <div className="grid gap-2">
                <KontaktAuswahl
                    label={passende.length > 0 ? 'Anderen Kontakt suchen' : 'Kontakt suchen'}
                    gewaehlt={gesucht?.id ?? null}
                    setze={(_, treffer) => setGesucht(treffer ?? null)}
                />
                {gesucht && (
                    <div>
                        <Button type="button" onClick={() => uebernimm(gesucht)}>
                            {gesucht.name} übernehmen
                        </Button>
                    </div>
                )}
            </div>
            <div className="grid justify-items-start gap-2 border-t pt-4">
                <p className="text-sm">Nicht dabei?</p>
                <Button type="button" variant="outline" onClick={neu}>
                    Neuen Kontakt erstellen
                </Button>
            </div>
        </div>
    );
}

function NeuerKontakt({
    buchungId,
    angaben,
    optionen,
    ohneTreffer,
    zurueck,
    fertig,
}: {
    buchungId: number;
    angaben: KontaktAngaben;
    optionen: KontaktOptionen;
    ohneTreffer: boolean;
    zurueck: () => void;
    fertig: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm(angaben);
    const feld = (key: keyof KontaktAngaben) => ({
        id: key,
        wert: data[key],
        setze: (wert: string) => setData((alt) => ({ ...alt, [key]: wert })),
        fehler: errors[key],
    });

    // Switching the kind takes the name along, as the bank does not say which one it is.
    const setzeTyp = (typ: string) =>
        setData((alt) => {
            if (typ === alt.typ) return alt;
            if (typ === 'organisation') return { ...alt, typ, firma: alt.firma || `${alt.vorname} ${alt.nachname}`.trim() };
            const teile = alt.firma.trim().split(/\s+/);
            return alt.nachname ? { ...alt, typ } : { ...alt, typ, vorname: teile.slice(0, -1).join(' '), nachname: teile[teile.length - 1] };
        });

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        // The dialog is portalled, but React events still bubble into the form around it.
        e.stopPropagation();
        post(`/zahlungen/${buchungId}/kontakt`, { preserveScroll: true, onSuccess: fertig });
    };

    return (
        <form onSubmit={absenden} noValidate className="grid min-w-0 gap-4">
            <p className="text-sm">
                {ohneTreffer && 'Kein bestehender Kontakt passt. '}
                Die Angaben stammen von der Bank, prüfe sie kurz.
            </p>
            <FehlerUebersicht fehler={errors} />
            <Auswahl {...feld('typ')} label="Art" optionen={optionen.typen} setze={setzeTyp} />
            {data.typ === 'organisation' ? (
                <Textfeld {...feld('firma')} label="Name der Organisation" pflicht />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Textfeld {...feld('vorname')} label="Vorname" />
                    <Textfeld {...feld('nachname')} label="Nachname" pflicht />
                </div>
            )}
            <Textfeld {...feld('strasse')} label="Strasse und Nummer" />
            <div className="grid gap-4 sm:grid-cols-[7rem_1fr]">
                <PlzOrt
                    plz={data.plz}
                    ort={data.ort}
                    land={data.land}
                    setzePlz={feld('plz').setze}
                    setzeOrt={feld('ort').setze}
                    setzeLand={feld('land').setze}
                    fehlerPlz={errors.plz}
                    fehlerOrt={errors.ort}
                />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Auswahl {...feld('land')} label="Land" optionen={optionen.laender} />
                <Auswahl {...feld('sprache')} label="Sprache" optionen={optionen.sprachen} />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing}>
                    Kontakt erstellen
                </Button>
                <Button type="button" variant="outline" onClick={zurueck}>
                    {ohneTreffer ? 'Bestehenden Kontakt suchen' : 'Zurück zu den Vorschlägen'}
                </Button>
            </div>
        </form>
    );
}
