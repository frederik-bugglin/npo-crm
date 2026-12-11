import { Statusfigur } from '@/components/bausteine/statusfigur';

// Beside the save button, where the eye is after saving; the message at the top announces it.
// Show it while the last save succeeded and nothing has changed since (recentlySuccessful && !isDirty).
export function Gespeichert({ sichtbar }: { sichtbar: boolean }) {
    if (!sichtbar) return null;
    return (
        <span className="inline-flex items-center gap-2 text-sm font-bold">
            <Statusfigur figur="voll" />
            Gespeichert
        </span>
    );
}
