import { cn } from '@/lib/utils';

// Status as a figure: a square, full, half, empty or struck through. It stands beside its word,
// never alone, so the state reads without colour and without the figure.
export type Figur = 'voll' | 'halb' | 'leer' | 'gestrichen';

const figuren: Record<Figur, string> = {
    voll: 'bg-current',
    halb: 'border-2 border-current bg-[linear-gradient(to_right,currentColor_50%,transparent_50%)]',
    leer: 'border-2 border-current',
    gestrichen: 'border-2 border-current bg-[linear-gradient(45deg,transparent_44%,currentColor_44%_56%,transparent_56%)]',
};

export function Statusfigur({ figur, className }: { figur: Figur; className?: string }) {
    return <span aria-hidden="true" className={cn('inline-block size-3.5 shrink-0', figuren[figur], className)} />;
}

// Membership fees: paid, partly paid, open, waived.
const beitragsfiguren: Record<string, Figur> = { bezahlt: 'voll', teilweise: 'halb', offen: 'leer', erlassen: 'gestrichen' };

export function figurFuerBeitrag(status: string): Figur {
    return beitragsfiguren[status] ?? 'leer';
}

// Incoming invoices: to check and open are empty, released and in a payment run half, paid full, cancelled struck.
const rechnungsfiguren: Record<string, Figur> = {
    eingereicht: 'leer',
    offen: 'leer',
    freigegeben: 'halb',
    in_zahlung: 'halb',
    bezahlt: 'voll',
    storniert: 'gestrichen',
};

export function figurFuerRechnung(status: string): Figur {
    return rechnungsfiguren[status] ?? 'leer';
}

// Bank entries: to check is empty, matched or confirmed full, debits full (nothing left to do), no match struck.
const zahlungsfiguren: Record<string, Figur> = {
    vorgeschlagen: 'leer',
    automatisch: 'voll',
    bestaetigt: 'voll',
    belastung: 'voll',
    ignoriert: 'gestrichen',
};

export function figurFuerZahlung(status: string): Figur {
    return zahlungsfiguren[status] ?? 'leer';
}
