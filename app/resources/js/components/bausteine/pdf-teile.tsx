import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** Link to a collective PDF; above the server's part size one link per part, so it stays within its memory. */
export function PdfTeile({
    href,
    anzahl,
    label,
    className,
    groesse,
}: {
    href: string;
    anzahl: number;
    label: string;
    className?: string;
    // Part size of this PDF, where it differs from the one for letters.
    groesse?: number;
}) {
    const standard = usePage<SharedData>().props.pdfTeil;
    const GROESSE = groesse ?? standard;
    const teile = Math.ceil(anzahl / GROESSE);
    const trenner = href.includes('?') ? '&' : '?';
    if (teile <= 1) {
        return (
            <a href={href} target="_blank" rel="noopener" className={className ?? 'text-sm underline'}>
                {label}
            </a>
        );
    }

    return (
        <span className="grid gap-1 text-sm">
            <span>
                {label} in Teilen zu {GROESSE}:
            </span>
            <span className="flex flex-wrap gap-x-3 gap-y-1">
                {Array.from({ length: teile }, (_, i) => (
                    <a key={i} href={`${href}${trenner}teil=${i + 1}`} target="_blank" rel="noopener" className="underline">
                        Teil {i + 1} ({i * GROESSE + 1} bis {Math.min(anzahl, (i + 1) * GROESSE)})
                    </a>
                ))}
            </span>
        </span>
    );
}
