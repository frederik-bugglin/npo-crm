import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ANDERE, formatiere, LAENDER, normalisiere, STANDARD, zerlege } from '@/lib/telefon';
import { cn } from '@/lib/utils';
import { ReactNode, useLayoutEffect, useRef, useState } from 'react';

// Form fields with label, error text and the ARIA wiring between them. Native <select> on purpose:
// it is fully accessible and opens the platform picker on phones.

type Basis = {
    id: string;
    label: string;
    fehler?: string;
    pflicht?: boolean;
    hinweis?: ReactNode;
    className?: string;
};

function beschreibung(id: string, fehler?: string, hinweis?: ReactNode) {
    const ids = [hinweis ? `${id}-hinweis` : null, fehler ? `${id}-fehler` : null].filter(Boolean).join(' ');
    return { 'aria-invalid': Boolean(fehler), 'aria-describedby': ids || undefined };
}

function Rahmen({ id, label, fehler, pflicht, hinweis, className, children }: Basis & { children: ReactNode }) {
    return (
        <div className={cn('grid min-w-0 content-start gap-1.5', className)}>
            <Label htmlFor={id}>
                {label}
                {pflicht && <span aria-hidden="true"> *</span>}
            </Label>
            {children}
            {hinweis && (
                <p id={`${id}-hinweis`} className="text-muted-foreground text-sm">
                    {hinweis}
                </p>
            )}
            <InputError id={`${id}-fehler`} message={fehler} />
        </div>
    );
}

export function Textfeld({
    wert,
    setze,
    typ = 'text',
    autoComplete,
    inputMode,
    liste,
    ...basis
}: Basis & {
    wert: string;
    setze: (wert: string) => void;
    typ?: string;
    autoComplete?: string;
    inputMode?: 'text' | 'numeric' | 'decimal' | 'email' | 'tel';
    /** id of a <datalist> with suggestions */
    liste?: string;
}) {
    return (
        <Rahmen {...basis}>
            <Input
                id={basis.id}
                name={basis.id}
                type={typ}
                value={wert}
                onChange={(e) => setze(e.target.value)}
                required={basis.pflicht}
                autoComplete={autoComplete}
                inputMode={inputMode}
                list={liste}
                {...beschreibung(basis.id, basis.fehler, basis.hinweis)}
            />
        </Rahmen>
    );
}

// Country code to the left, the number grouped while typing (79 123 45 67). Hands on "+41 79 123 45 67" or "".
export function Telefonfeld({
    wert,
    setze,
    labelVorwahl = 'Landesvorwahl',
    ...basis
}: Basis & { wert: string; setze: (wert: string) => void; labelVorwahl?: string }) {
    const anfang = () => {
        const { code, ziffern } = zerlege(wert ?? '');
        return { code, text: formatiere(code, ziffern) };
    };
    const [zustand, setZustand] = useState(anfang);
    const gesendet = useRef(wert ?? '');
    const feld = useRef<HTMLInputElement>(null);
    const cursor = useRef<number | null>(null);

    // A value set from outside (reset, other record) replaces what is shown.
    if ((wert ?? '') !== gesendet.current) {
        gesendet.current = wert ?? '';
        setZustand(anfang());
    }

    // Keeps the cursor behind the same digit after spaces were added or removed.
    useLayoutEffect(() => {
        const ziel = cursor.current;
        const el = feld.current;
        if (ziel === null || !el) return;
        cursor.current = null;
        let pos = 0;
        for (let gezaehlt = 0; pos < el.value.length && gezaehlt < ziel; pos++) {
            if (/\d/.test(el.value[pos])) gezaehlt++;
        }
        el.setSelectionRange(pos, pos);
    }, [zustand]);

    const uebernehme = (code: string, ziffern: string) => {
        const neu = normalisiere(code, ziffern);
        gesendet.current = neu;
        setZustand({ code, text: formatiere(code, ziffern) });
        setze(neu);
    };

    const tippen = (text: string, position: number | null) => {
        const vorne = text.slice(0, position ?? text.length);
        const roh = text.trimStart();
        if (roh.startsWith('+') || roh.startsWith('00')) {
            const { code, ziffern } = zerlege(roh);
            // Digits that became the country code no longer count for the cursor.
            const weg = roh.replace(/\D/g, '').length - ziffern.length;
            cursor.current = Math.max(0, vorne.replace(/\D/g, '').length - weg);
            uebernehme(code, ziffern);
            return;
        }
        let ziffern = text.replace(/\D/g, '');
        let vorZiffern = vorne.replace(/\D/g, '').length;
        // Backspace on a space would change nothing; it removes the digit before it instead.
        if (text.length < zustand.text.length && ziffern === zustand.text.replace(/\D/g, '') && vorZiffern > 0) {
            ziffern = ziffern.slice(0, vorZiffern - 1) + ziffern.slice(vorZiffern);
            vorZiffern--;
        }
        cursor.current = vorZiffern;
        uebernehme(zustand.code, ziffern);
    };

    return (
        <Rahmen {...basis}>
            <div className="flex gap-3">
                <select
                    value={zustand.code}
                    onChange={(e) => uebernehme(e.target.value, zustand.text.replace(/\D/g, ''))}
                    aria-label={labelVorwahl}
                    className="feld w-auto shrink-0"
                >
                    {LAENDER.map((l) => (
                        <option key={l.code} value={l.code}>
                            {l.code} +{l.vorwahl}
                        </option>
                    ))}
                    <option value={ANDERE}>+ …</option>
                </select>
                <Input
                    ref={feld}
                    id={basis.id}
                    name={basis.id}
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel"
                    value={zustand.text}
                    placeholder={zustand.code === STANDARD ? '79 123 45 67' : undefined}
                    onChange={(e) => tippen(e.target.value, e.target.selectionStart)}
                    required={basis.pflicht}
                    {...beschreibung(basis.id, basis.fehler, basis.hinweis)}
                />
            </div>
        </Rahmen>
    );
}

export function Textbereich({ wert, setze, zeilen = 4, ...basis }: Basis & { wert: string; setze: (wert: string) => void; zeilen?: number }) {
    return (
        <Rahmen {...basis}>
            <textarea
                id={basis.id}
                name={basis.id}
                rows={zeilen}
                value={wert}
                onChange={(e) => setze(e.target.value)}
                className="feld h-auto min-h-16 py-3"
                {...beschreibung(basis.id, basis.fehler, basis.hinweis)}
            />
        </Rahmen>
    );
}

export function Auswahl({
    wert,
    setze,
    optionen,
    leer,
    ...basis
}: Basis & { wert: string; setze: (wert: string) => void; optionen: Record<string, string>; leer?: string }) {
    return (
        <Rahmen {...basis}>
            <select
                id={basis.id}
                name={basis.id}
                value={wert}
                onChange={(e) => setze(e.target.value)}
                required={basis.pflicht}
                className="feld disabled:opacity-50"
                {...beschreibung(basis.id, basis.fehler, basis.hinweis)}
            >
                {leer !== undefined && <option value="">{leer}</option>}
                {Object.entries(optionen).map(([schluessel, text]) => (
                    <option key={schluessel} value={schluessel}>
                        {text}
                    </option>
                ))}
            </select>
        </Rahmen>
    );
}

export function Ankreuzfeld({
    id,
    label,
    wert,
    setze,
    hinweis,
}: {
    id: string;
    label: string;
    wert: boolean;
    setze: (wert: boolean) => void;
    hinweis?: string;
}) {
    return (
        <div className="flex items-start gap-2">
            <input
                id={id}
                name={id}
                type="checkbox"
                checked={wert}
                onChange={(e) => setze(e.target.checked)}
                className="accent-primary mt-0.5 size-5 shrink-0"
                aria-describedby={hinweis ? `${id}-hinweis` : undefined}
            />
            <div className="grid gap-0.5">
                <Label htmlFor={id} className="text-sm font-normal tracking-normal normal-case font-stretch-100%">
                    {label}
                </Label>
                {hinweis && (
                    <p id={`${id}-hinweis`} className="text-muted-foreground text-sm">
                        {hinweis}
                    </p>
                )}
            </div>
        </div>
    );
}

// A titled group inside a long form. Fieldset and legend name the group for screen readers.
export function Gruppe({ titel, children, className }: { titel: string; children: ReactNode; className?: string }) {
    return (
        <fieldset className={cn('raster', className)}>
            <legend className="titel-gruppe border-foreground mb-2 w-full border-b-4 pb-3">{titel}</legend>
            {children}
        </fieldset>
    );
}

const dateiKlasse =
    'file:border-input file:text-foreground hover:file:bg-muted w-full min-w-0 text-sm file:mr-3 file:h-9 file:border file:bg-transparent file:px-3 file:text-sm file:font-extrabold';

export function Dateifeld({ setze, accept, ...basis }: Basis & { setze: (datei: File | null) => void; accept?: string }) {
    return (
        <Rahmen {...basis}>
            <input
                id={basis.id}
                name={basis.id}
                type="file"
                accept={accept}
                onChange={(e) => setze(e.target.files?.[0] ?? null)}
                className={dateiKlasse}
                {...beschreibung(basis.id, basis.fehler, basis.hinweis)}
            />
        </Rahmen>
    );
}

/** Receipts: several PDFs or photos at once; on phones the camera is one of the offered sources. */
export function Belegfeld({
    setze,
    dateien,
    accept = 'application/pdf,image/jpeg,image/png,image/webp,image/heic,image/heif',
    ...basis
}: Basis & { setze: (dateien: File[]) => void; dateien: File[]; accept?: string }) {
    return (
        <Rahmen {...basis}>
            <input
                id={basis.id}
                name={basis.id}
                type="file"
                multiple
                accept={accept}
                onChange={(e) => setze(Array.from(e.target.files ?? []))}
                className={dateiKlasse}
                {...beschreibung(basis.id, basis.fehler, basis.hinweis)}
            />
            {dateien.length > 1 && <p className="text-muted-foreground text-sm">{dateien.length} Dateien gewählt</p>}
        </Rahmen>
    );
}
