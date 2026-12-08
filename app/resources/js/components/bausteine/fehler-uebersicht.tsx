import { useEffect, useRef } from 'react';

type Props = {
    fehler: Partial<Record<string, string>>;
    // Headings in another language, with :anzahl for the number of fields.
    texte?: { eins: string; mehrere: string };
};

// Lists all validation errors above a form, each linking to its field. After a failed submit it takes the
// focus, so keyboard and screen reader users notice it (WCAG 3.3.1).
export function FehlerUebersicht({ fehler, texte }: Props) {
    const ref = useRef<HTMLDivElement>(null);
    const felder = Object.keys(fehler).filter((feld) => fehler[feld]);

    useEffect(() => {
        if (felder.length > 0) ref.current?.focus();
    }, [fehler]); // eslint-disable-line react-hooks/exhaustive-deps

    if (felder.length === 0) return null;

    return (
        <div
            ref={ref}
            tabIndex={-1}
            role="alert"
            className="rounded-md border border-red-700 bg-red-50 p-3 text-sm text-red-900 focus:outline-2 focus:outline-red-700 dark:border-red-400 dark:bg-red-950 dark:text-red-100"
        >
            <h2 className="titel-abschnitt">
                {texte
                    ? (felder.length === 1 ? texte.eins : texte.mehrere).replace(':anzahl', String(felder.length))
                    : `Bitte ${felder.length === 1 ? 'ein Feld' : `${felder.length} Felder`} korrigieren:`}
            </h2>
            <ul className="mt-1 list-disc pl-5">
                {felder.map((feld) => (
                    <li key={feld}>
                        <a href={`#${feld}`} className="underline">
                            {fehler[feld]}
                        </a>
                    </li>
                ))}
            </ul>
        </div>
    );
}
