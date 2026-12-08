import { usePage } from '@inertiajs/react';

// Shows the flash message of the last action: a confirmation (status) or a refusal (fehler).
// The live region exists before the message, so screen readers announce it.
export function Meldung() {
    const { status, fehler } = usePage<{ status?: string; fehler?: string }>().props;

    return (
        <div role="status" aria-live="polite">
            {status && (
                <p className="rounded-md border border-green-700 bg-green-50 px-3 py-2 text-sm text-green-900 dark:border-green-400 dark:bg-green-950 dark:text-green-100">
                    {status}
                </p>
            )}
            {fehler && (
                <p className="rounded-md border border-red-700 bg-red-50 px-3 py-2 text-sm text-red-900 dark:border-red-400 dark:bg-red-950 dark:text-red-100">
                    {fehler}
                </p>
            )}
        </div>
    );
}
