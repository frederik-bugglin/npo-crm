import OeffentlichLayout, { type OeffentlicheOrganisation } from '@/layouts/oeffentlich-layout';
import { Link } from '@inertiajs/react';

const TEXTE = {
    unbekannt: ['Diesen Link kennen wir nicht', 'Prüf, ob der Link vollständig ist. Mit einem Brief kannst du auch den Code eingeben.'],
    abgelaufen: ['Dieser Link ist abgelaufen', 'Die Frist ist vorbei. Melde dich direkt, wenn sich etwas geändert hat.'],
    erledigt: ['Deine Angaben sind schon übernommen', 'Danke! Wenn sich wieder etwas ändert, melde dich direkt.'],
} as const;

export default function Ungueltig({ grund, organisation }: { grund: keyof typeof TEXTE; organisation: OeffentlicheOrganisation | null }) {
    const [titel, text] = TEXTE[grund];

    return (
        <OeffentlichLayout titel={titel} organisation={organisation}>
            <h1 className="text-xl font-semibold">{titel}</h1>
            <p>{text}</p>
            {grund === 'unbekannt' && (
                <p>
                    <Link href="/pruefen" className="underline">
                        Code aus dem Brief eingeben
                    </Link>
                </p>
            )}
        </OeffentlichLayout>
    );
}
