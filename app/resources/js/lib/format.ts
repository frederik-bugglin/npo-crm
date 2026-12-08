// Swiss formats: 31.12.2026 and 1'250.00.
export function datum(iso: string | null | undefined): string {
    if (!iso) return '';
    const [jahr, monat, tag] = iso.slice(0, 10).split('-');
    return `${tag}.${monat}.${jahr}`;
}

export function betrag(wert: number | null | undefined): string {
    if (wert === null || wert === undefined) return '';
    return new Intl.NumberFormat('de-CH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(wert);
}
