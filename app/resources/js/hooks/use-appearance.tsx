import { useEffect, useState } from 'react';

export type Appearance = 'light' | 'dark' | 'system';

const SCHLUESSEL = 'appearance';
const WERTE: Appearance[] = ['light', 'dark', 'system'];

const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

// Storage can be blocked (private mode, strict settings) or hold a stale value; both fall back to 'system'.
const gespeichert = (): Appearance => {
    try {
        const wert = localStorage.getItem(SCHLUESSEL);
        return WERTE.includes(wert as Appearance) ? (wert as Appearance) : 'system';
    } catch {
        return 'system';
    }
};

const speichern = (appearance: Appearance) => {
    try {
        localStorage.setItem(SCHLUESSEL, appearance);
    } catch {
        // Not persisted; the choice still applies until the page is left.
    }
};

const applyTheme = (appearance: Appearance) => {
    const isDark = appearance === 'dark' || (appearance === 'system' && mediaQuery.matches);
    document.documentElement.classList.toggle('dark', isDark);
};

// Components showing the choice subscribe here, so a change in another tab or component reaches them too.
const abonnenten = new Set<(appearance: Appearance) => void>();
let aktuell: Appearance = 'system';

const setzen = (appearance: Appearance) => {
    aktuell = appearance;
    applyTheme(appearance);
    abonnenten.forEach((abonnent) => abonnent(appearance));
};

// Registered once for the whole app and never removed: 'system' must follow the OS on every page.
export function initializeTheme() {
    setzen(gespeichert());
    mediaQuery.addEventListener('change', () => applyTheme(aktuell));
    window.addEventListener('storage', (event) => {
        if (event.key === SCHLUESSEL || event.key === null) setzen(gespeichert());
    });
}

export function useAppearance() {
    const [appearance, setAppearance] = useState<Appearance>(() => aktuell);

    useEffect(() => {
        abonnenten.add(setAppearance);
        setAppearance(aktuell);
        return () => {
            abonnenten.delete(setAppearance);
        };
    }, []);

    const updateAppearance = (mode: Appearance) => {
        speichern(mode);
        setzen(mode);
    };

    return { appearance, updateAppearance };
}
