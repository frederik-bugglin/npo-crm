import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import OeffentlichLayout from '@/layouts/oeffentlich-layout';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

/** Entry for members with a letter: the short code from the letter opens their personal page. */
export default function Code() {
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/pruefen');
    };

    return (
        <OeffentlichLayout titel="Angaben prüfen">
            <form onSubmit={absenden} noValidate className="grid gap-4">
                <h1 className="text-xl font-semibold">Angaben prüfen</h1>
                <p className="text-muted-foreground">Gib den Code aus deinem Brief ein. Er besteht aus acht Zeichen.</p>
                <FehlerUebersicht fehler={errors} />
                <Textfeld
                    id="code"
                    label="Code aus dem Brief"
                    pflicht
                    wert={data.code}
                    setze={(w) => setData('code', w.toUpperCase())}
                    fehler={errors.code}
                    autoComplete="one-time-code"
                    hinweis="z.B. ABCD 2345"
                />
                <div>
                    <Button type="submit" disabled={processing}>
                        Weiter
                    </Button>
                </div>
            </form>
        </OeffentlichLayout>
    );
}
