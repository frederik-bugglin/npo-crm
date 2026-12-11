// Phone numbers: one country code from a short list plus the national number, grouped while typing.
// Stored as "+41 79 123 45 67": always international, always the same grouping, readable as is.
// Same rules as app/Support/Telefon.php.

type Land = { code: string; vorwahl: string; null?: boolean; gruppen?: (nummer: string) => number[] };

export const LAENDER: Land[] = [
    // 0800/0900 numbers are grouped 3-3-3, all others 2-3-2-2 (79 123 45 67).
    { code: 'CH', vorwahl: '41', null: true, gruppen: (n) => (/^[89]/.test(n) ? [3, 3, 3] : [2, 3, 2, 2]) },
    { code: 'LI', vorwahl: '423', gruppen: () => [3, 2, 2] },
    { code: 'DE', vorwahl: '49', null: true },
    { code: 'AT', vorwahl: '43', null: true },
    { code: 'FR', vorwahl: '33', null: true, gruppen: () => [1, 2, 2, 2, 2] },
    { code: 'IT', vorwahl: '39' },
    { code: 'LU', vorwahl: '352' },
    { code: 'BE', vorwahl: '32', null: true },
    { code: 'NL', vorwahl: '31', null: true },
    { code: 'ES', vorwahl: '34' },
    { code: 'PT', vorwahl: '351' },
    { code: 'GB', vorwahl: '44', null: true },
    { code: 'US', vorwahl: '1', gruppen: () => [3, 3, 4] },
];

/** Any other country: the code is typed into the field together with the number. */
export const ANDERE = 'XX';
export const STANDARD = 'CH';

const land = (code: string) => LAENDER.find((l) => l.code === code);

/** Groups of three, the last four digits as two pairs: 301 234 56 78. */
function allgemein(n: string): number[] {
    const gruppen: number[] = [];
    let rest = n.length;
    while (rest > 4) {
        gruppen.push(3);
        rest -= 3;
    }
    return rest === 4 ? [...gruppen, 2, 2] : [...gruppen, rest];
}

function gruppiere(ziffern: string, gruppen: number[]): string {
    const teile: string[] = [];
    let i = 0;
    for (const g of gruppen) {
        if (i >= ziffern.length) break;
        teile.push(ziffern.slice(i, i + g));
        i += g;
    }
    if (i < ziffern.length) teile.push(ziffern.slice(i));
    return teile.join(' ');
}

/** The national number grouped; a typed leading 0 stays in front of the first group (079 123 45 67). */
export function formatiere(code: string, ziffern: string): string {
    if (code === ANDERE) return ziffern ? '+' + gruppiere(ziffern, allgemein(ziffern)) : '';
    const l = land(code);
    const null0 = l?.null && ziffern.startsWith('0') ? '0' : '';
    const nummer = ziffern.slice(null0.length);
    return null0 + gruppiere(nummer, l?.gruppen?.(nummer) ?? allgemein(nummer));
}

/** Splits any input ("079 123 45 67", "+41 79…", "0041 79…") into country and national digits. */
export function zerlege(text: string, standard = STANDARD): { code: string; ziffern: string } {
    const roh = text.trim();
    const ziffern = roh.replace(/\D/g, '');
    if (!roh.startsWith('+') && !roh.startsWith('00')) return { code: standard, ziffern };
    const international = roh.startsWith('+') ? ziffern : ziffern.slice(2);
    const treffer = [...LAENDER].sort((a, b) => b.vorwahl.length - a.vorwahl.length).find((l) => international.startsWith(l.vorwahl));
    if (!treffer) return { code: ANDERE, ziffern: international };
    let rest = international.slice(treffer.vorwahl.length);
    // "+41 (0)79 …"
    if (treffer.null && rest.startsWith('0')) rest = rest.slice(1);
    return { code: treffer.code, ziffern: rest };
}

/** The stored form: "+41 79 123 45 67", or "" without a number. */
export function normalisiere(code: string, ziffern: string): string {
    const l = land(code);
    const nummer = l?.null ? ziffern.replace(/^0+/, '') : ziffern;
    if (!nummer) return '';
    if (!l) return formatiere(ANDERE, nummer);
    return `+${l.vorwahl} ${formatiere(code, nummer)}`;
}
