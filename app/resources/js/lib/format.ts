// Dates are always 31.12.2026; amounts follow the organisation: 1'250.00 (ch) or 1.250,00 (de).
export interface Region {
    waehrung: string;
    zahlenformat: 'ch' | 'de';
}

let region: Region = { waehrung: 'CHF', zahlenformat: 'ch' };

// Set from the shared Inertia props on start and after every visit (see app.tsx).
export function setzeRegion(neu: Region | null | undefined): void {
    if (neu) region = neu;
}

export function waehrung(): string {
    return region.waehrung;
}

export function datum(iso: string | null | undefined): string {
    if (!iso) return '';
    const [jahr, monat, tag] = iso.slice(0, 10).split('-');
    return `${tag}.${monat}.${jahr}`;
}

export function betrag(wert: number | null | undefined): string {
    if (wert === null || wert === undefined) return '';
    const [ganz, rest] = Math.abs(wert).toFixed(2).split('.');
    const [tausender, dezimal] = region.zahlenformat === 'de' ? ['.', ','] : ["'", '.'];
    return `${wert < 0 ? '-' : ''}${ganz.replace(/\B(?=(\d{3})+(?!\d))/g, tausender)}${dezimal}${rest}`;
}

// Same rules as Betrag::lies on the server: returns cents, or null if the text is no amount.
// The last of "." and "," is the decimal mark; "1.250" means 1250 only in the German format.
export function liesBetrag(text: string): number | null {
    let t = text.replace(/['’\s]/g, '');
    if (t === '') return null;
    const punkt = t.lastIndexOf('.');
    const komma = t.lastIndexOf(',');
    if (punkt >= 0 && komma >= 0) {
        t = t.split(punkt < komma ? '.' : ',').join('');
    } else if (punkt >= 0 && region.zahlenformat === 'de' && /^-?\d{1,3}(\.\d{3})+$/.test(t)) {
        t = t.split('.').join('');
    }
    t = t.replace(',', '.');
    return /^-?\d+(\.\d{1,2})?$/.test(t) ? Math.round(parseFloat(t) * 100) : null;
}

// The main cash box is the empty choice; the others follow. The server books an empty choice on the main box.
export function kassenAuswahl(kassen: Record<string, string>): { optionen: Record<string, string>; leer: string } {
    const [erste, ...rest] = Object.entries(kassen);
    return { optionen: Object.fromEntries(rest), leer: erste?.[1] ?? 'Kasse' };
}
