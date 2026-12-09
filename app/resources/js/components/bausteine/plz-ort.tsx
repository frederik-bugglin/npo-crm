import { Textfeld } from '@/components/bausteine/felder';
import { useEffect, useRef, useState } from 'react';

// Postcode and place with suggestions from the official Swiss and Liechtenstein directory (©swisstopo).
// Native <datalist> on purpose: accessible, works on phones, no custom combobox to maintain.
// A single match fills the other field, but only if it is empty or was filled automatically before.

type Eintrag = [plz: string, ort: string, land: string];
type Verzeichnis = { nachPlz: Map<string, Eintrag[]>; nachOrt: Map<string, Eintrag[]> };

let laden: Promise<Verzeichnis> | null = null;

function verzeichnis(): Promise<Verzeichnis> {
    laden ??= fetch('/ortschaften.json', { headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : { ortschaften: [] }))
        .then(({ ortschaften }: { ortschaften: Eintrag[] }) => {
            const nachPlz = new Map<string, Eintrag[]>();
            const nachOrt = new Map<string, Eintrag[]>();
            for (const e of ortschaften) {
                nachPlz.set(e[0], [...(nachPlz.get(e[0]) ?? []), e]);
                const ort = e[1].toLowerCase();
                nachOrt.set(ort, [...(nachOrt.get(ort) ?? []), e]);
            }
            return { nachPlz, nachOrt };
        })
        .catch(() => {
            // Without the directory the fields simply work as plain text fields; try again next time.
            laden = null;
            return { nachPlz: new Map(), nachOrt: new Map() };
        });
    return laden;
}

const LAENDER = ['CH', 'LI'];

export function PlzOrt({
    plz,
    ort,
    land,
    setzePlz,
    setzeOrt,
    setzeLand,
    fehlerPlz,
    fehlerOrt,
    labelPlz = 'PLZ',
    labelOrt = 'Ort',
    idPlz = 'plz',
    idOrt = 'ort',
    meldungErgaenzt = (wert: string) => `Ergänzt: ${wert}`,
}: {
    plz: string;
    ort: string;
    /** Without a country field the directory is always used. */
    land?: string;
    setzePlz: (wert: string) => void;
    setzeOrt: (wert: string) => void;
    /** Switches between CH and LI when the postcode belongs to the other one. */
    setzeLand?: (wert: string) => void;
    fehlerPlz?: string;
    fehlerOrt?: string;
    labelPlz?: string;
    labelOrt?: string;
    idPlz?: string;
    idOrt?: string;
    meldungErgaenzt?: (wert: string) => string;
}) {
    const aktiv = land === undefined || LAENDER.includes(land);
    const [daten, setDaten] = useState<Verzeichnis | null>(null);
    const [ansage, setAnsage] = useState('');
    const automatisch = useRef({ plz: '', ort: '' });

    useEffect(() => {
        if (aktiv) verzeichnis().then(setDaten);
    }, [aktiv]);

    const orte = aktiv && daten ? (daten.nachPlz.get(plz.trim()) ?? []) : [];
    const plzs = aktiv && daten && !orte.length ? (daten.nachOrt.get(ort.trim().toLowerCase()) ?? []) : [];

    const plzAendern = (wert: string) => {
        setzePlz(wert);
        automatisch.current.plz = '';
        const treffer = aktiv && daten ? (daten.nachPlz.get(wert.trim()) ?? []) : [];
        const darfOrt = ort.trim() === '' || ort === automatisch.current.ort;
        if (treffer.length === 1 && darfOrt) {
            setzeOrt(treffer[0][1]);
            automatisch.current.ort = treffer[0][1];
            setAnsage(meldungErgaenzt(`${labelOrt} ${treffer[0][1]}`));
        } else if (automatisch.current.ort && ort === automatisch.current.ort) {
            // A place filled for an earlier postcode no longer fits.
            setzeOrt('');
            automatisch.current.ort = '';
        }
        if (treffer.length && setzeLand && land !== treffer[0][2] && treffer.every((e) => e[2] === treffer[0][2])) setzeLand(treffer[0][2]);
    };

    const ortAendern = (wert: string) => {
        setzeOrt(wert);
        automatisch.current.ort = '';
        if (!aktiv || !daten) return;
        const treffer = daten.nachOrt.get(wert.trim().toLowerCase()) ?? [];
        const darfPlz = plz.trim() === '' || plz === automatisch.current.plz;
        if (treffer.length === 1 && darfPlz) {
            setzePlz(treffer[0][0]);
            automatisch.current.plz = treffer[0][0];
            setAnsage(meldungErgaenzt(`${labelPlz} ${treffer[0][0]}`));
            if (setzeLand && land !== treffer[0][2]) setzeLand(treffer[0][2]);
        } else if (automatisch.current.plz && plz === automatisch.current.plz) {
            // A postcode filled while typing ("Gams" before "Gamsen") no longer fits.
            setzePlz('');
            automatisch.current.plz = '';
        }
    };

    return (
        <>
            <Textfeld
                id={idPlz}
                label={labelPlz}
                wert={plz}
                setze={plzAendern}
                fehler={fehlerPlz}
                autoComplete="postal-code"
                inputMode="numeric"
                liste={plzs.length > 1 ? `${idPlz}-vorschlaege` : undefined}
            />
            <Textfeld
                id={idOrt}
                label={labelOrt}
                wert={ort}
                setze={ortAendern}
                fehler={fehlerOrt}
                autoComplete="address-level2"
                liste={orte.length > 1 ? `${idOrt}-vorschlaege` : undefined}
            />
            <datalist id={`${idPlz}-vorschlaege`}>
                {plzs.map((e) => (
                    <option key={e[0]} value={e[0]}>
                        {e[1]}
                    </option>
                ))}
            </datalist>
            <datalist id={`${idOrt}-vorschlaege`}>
                {orte.map((e) => (
                    <option key={e[1]} value={e[1]} />
                ))}
            </datalist>
            <p aria-live="polite" className="sr-only">
                {ansage}
            </p>
        </>
    );
}
