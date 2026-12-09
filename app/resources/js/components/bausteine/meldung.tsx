import { usePage } from '@inertiajs/react';

// Shows the flash message of the last action: a confirmation (status) or a refusal (fehler).
// The live region exists before the message, so screen readers announce it.
export function Meldung() {
    const { status, fehler } = usePage<{ status?: string; fehler?: string }>().props;

    return (
        <div role="status" aria-live="polite">
            {status && <p className="border-erfolg bg-card border-l-2 px-3 py-2 text-sm">{status}</p>}
            {fehler && <p className="border-destructive bg-card border-l-2 px-3 py-2 text-sm">{fehler}</p>}
        </div>
    );
}
