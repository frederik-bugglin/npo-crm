import OeffentlichLayout, { type OeffentlicheOrganisation } from '@/layouts/oeffentlich-layout';
import { type SelbstpflegeTexte } from '@/lib/selbstpflege-texte';
import { Link } from '@inertiajs/react';

type Grund = 'unbekannt' | 'abgelaufen' | 'erledigt';

export default function Ungueltig({
    grund,
    organisation,
    texte: t,
}: {
    grund: Grund;
    organisation: OeffentlicheOrganisation | null;
    texte: SelbstpflegeTexte;
}) {
    const [titel, text] = {
        unbekannt: [t.unbekannt_titel, t.unbekannt_text],
        abgelaufen: [t.abgelaufen_titel, t.abgelaufen_text],
        erledigt: [t.erledigt_titel, t.erledigt_text],
    }[grund];

    return (
        <OeffentlichLayout titel={titel} organisation={organisation} fragen={t.fragen}>
            <h1 className="text-xl font-semibold">{titel}</h1>
            <p>{text}</p>
            {grund === 'unbekannt' && (
                <p>
                    <Link href="/pruefen" className="underline">
                        {t.code_eingeben}
                    </Link>
                </p>
            )}
        </OeffentlichLayout>
    );
}
