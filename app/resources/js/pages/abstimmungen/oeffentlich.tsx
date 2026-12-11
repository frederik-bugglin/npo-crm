import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import OeffentlichLayout, { type OeffentlicheOrganisation } from '@/layouts/oeffentlich-layout';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Frage = { id: number; text: string; erlaeuterung: string | null };

export default function Abstimmen({
    organisation,
    titel,
    sitzung,
    frist,
    stand,
    fragen,
    antworten,
}: {
    organisation: OeffentlicheOrganisation;
    titel: string;
    sitzung: string;
    frist: string;
    stand: 'offen' | 'abgestimmt' | 'beendet';
    fragen: Frage[];
    antworten: Record<string, string>;
}) {
    const { data, setData, post, processing, errors } = useForm<{ antworten: Record<number, string> }>({ antworten: {} });
    const fehler = errors as Record<string, string | undefined>;
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(window.location.pathname, { preserveScroll: true });
    };

    return (
        <OeffentlichLayout titel={titel} organisation={organisation}>
            <div className="grid gap-1">
                <h1 className="titel-seite">{titel}</h1>
                <p className="text-muted-foreground text-sm">
                    {sitzung}. Abstimmen bis {frist}.
                </p>
            </div>
            <Meldung />
            {stand === 'abgestimmt' && <p>Mit diesem Link wurde abgestimmt. Danke für deine Teilnahme. Das Resultat erfährst du an der Sitzung.</p>}
            {stand === 'beendet' && <p>Die Abstimmung ist beendet. Das Resultat erfährst du an der Sitzung.</p>}
            {stand === 'offen' && (
                <form onSubmit={absenden} noValidate className="grid gap-6">
                    <p className="text-sm">
                        Die Abstimmung ist geheim: Der Verein sieht, dass du abgestimmt hast, aber nicht wie. Du kannst einmal abstimmen, danach lässt
                        sich nichts mehr ändern.
                    </p>
                    <FehlerUebersicht fehler={errors} />
                    {fragen.map((f, i) => (
                        <fieldset
                            key={f.id}
                            className="grid gap-3 rounded-md border p-3"
                            aria-describedby={f.erlaeuterung ? `frage-${f.id}-text` : undefined}
                        >
                            <legend className="px-1 font-semibold">
                                {i + 1}. {f.text}
                            </legend>
                            {f.erlaeuterung && (
                                <p id={`frage-${f.id}-text`} className="text-muted-foreground text-sm whitespace-pre-line">
                                    {f.erlaeuterung}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-x-6 gap-y-2">
                                {Object.entries(antworten).map(([wert, text]) => (
                                    <label key={wert} className="flex min-h-11 items-center gap-2">
                                        <input
                                            type="radio"
                                            name={`frage-${f.id}`}
                                            value={wert}
                                            checked={data.antworten[f.id] === wert}
                                            onChange={() => setData('antworten', { ...data.antworten, [f.id]: wert })}
                                            className="accent-primary size-5"
                                        />
                                        {text}
                                    </label>
                                ))}
                            </div>
                            {fehler[`antworten.${f.id}`] && <p className="text-destructive text-sm">{fehler[`antworten.${f.id}`]}</p>}
                        </fieldset>
                    ))}
                    <div>
                        <Button type="submit" disabled={processing}>
                            Stimme abgeben
                        </Button>
                    </div>
                </form>
            )}
        </OeffentlichLayout>
    );
}
