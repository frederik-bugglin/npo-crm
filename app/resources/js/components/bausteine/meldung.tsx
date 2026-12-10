import { usePage } from '@inertiajs/react';

import { Statusfigur } from '@/components/bausteine/statusfigur';

// Shows the flash message of the last action: a confirmation (status) or a refusal (fehler).
// The live region exists before the message, so screen readers announce it.
export function Meldung() {
    const { status, fehler } = usePage<{ status?: string; fehler?: string }>().props;

    return (
        <div role="status" aria-live="polite">
            {status && (
                <p className="border-erfolg bg-card flex items-center gap-3 border-2 px-4 py-3 text-sm font-bold">
                    <Statusfigur figur="voll" />
                    {status}
                </p>
            )}
            {fehler && (
                <p className="border-destructive bg-card text-foreground flex items-center gap-3 border-2 px-4 py-3 text-sm font-bold">
                    <Statusfigur figur="gestrichen" className="text-destructive" />
                    {fehler}
                </p>
            )}
        </div>
    );
}
