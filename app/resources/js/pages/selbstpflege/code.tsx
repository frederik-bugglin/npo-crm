import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import OeffentlichLayout from '@/layouts/oeffentlich-layout';
import { type SelbstpflegeTexte } from '@/lib/selbstpflege-texte';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

/** Entry for members with a letter: the short code from the letter opens their personal page. */
export default function Code({ texte: t }: { texte: SelbstpflegeTexte }) {
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/pruefen');
    };

    return (
        <OeffentlichLayout titel={t.titel} fragen={t.fragen}>
            <form onSubmit={absenden} noValidate className="grid gap-4">
                <h1 className="text-xl font-semibold">{t.titel}</h1>
                <p className="text-muted-foreground">{t.code_text}</p>
                <FehlerUebersicht fehler={errors} texte={{ eins: t.fehler_eins, mehrere: t.fehler_mehrere }} />
                <Textfeld
                    id="code"
                    label={t.code_label}
                    pflicht
                    wert={data.code}
                    setze={(w) => setData('code', w.toUpperCase())}
                    fehler={errors.code}
                    autoComplete="one-time-code"
                    hinweis={t.code_hinweis}
                />
                <div>
                    <Button type="submit" disabled={processing}>
                        {t.weiter}
                    </Button>
                </div>
            </form>
        </OeffentlichLayout>
    );
}
