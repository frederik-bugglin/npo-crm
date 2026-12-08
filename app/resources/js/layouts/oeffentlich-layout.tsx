import { Head } from '@inertiajs/react';
import { ReactNode } from 'react';

export type OeffentlicheOrganisation = { name: string; email: string | null; telefon: string | null };

/** Public pages for members: no app navigation, only the organisation's name and a way to reach it. */
export default function OeffentlichLayout({
    titel,
    organisation,
    fragen = 'Fragen?',
    children,
}: {
    titel: string;
    organisation?: OeffentlicheOrganisation | null;
    // Wording of the footer in the member's language.
    fragen?: string;
    children: ReactNode;
}) {
    return (
        <div className="bg-background min-h-svh">
            <Head title={titel}>
                <meta name="robots" content="noindex, nofollow" />
                <meta name="referrer" content="no-referrer" />
            </Head>
            <header className="border-b">
                <div className="mx-auto max-w-xl px-4 py-4">
                    <p className="font-semibold">{organisation?.name ?? titel}</p>
                </div>
            </header>
            <main className="mx-auto grid max-w-xl grid-cols-1 gap-6 px-4 py-6">{children}</main>
            {organisation && (organisation.email || organisation.telefon) && (
                <footer className="text-muted-foreground mx-auto max-w-xl px-4 pb-8 text-sm">
                    {fragen}{' '}
                    {organisation.email && (
                        <a href={`mailto:${organisation.email}`} className="underline">
                            {organisation.email}
                        </a>
                    )}
                    {organisation.email && organisation.telefon && ' · '}
                    {organisation.telefon && (
                        <a href={`tel:${organisation.telefon.replace(/\s/g, '')}`} className="underline">
                            {organisation.telefon}
                        </a>
                    )}
                </footer>
            )}
        </div>
    );
}
