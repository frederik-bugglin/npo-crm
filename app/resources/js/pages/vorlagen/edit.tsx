import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Props = {
    art: string;
    titel: string;
    beschreibung: string;
    vorlage: { betreff: string; text: string; mail_zusatz: string };
    perMail: boolean;
    form: 'du' | 'sie';
    formStandard: string;
    sprache: string;
    sprachen: Record<string, string>;
    angepassteFassungen: string[];
    angepasst: boolean;
    platzhalter: Record<string, string>;
    unterzeichnende: { id: number; name: string; funktion: string | null; hat_foto: boolean }[];
    gewaehlt: number[];
    fotoPlatz: string;
    fotoPlaetze: Record<string, string>;
    maxUnterzeichnende: number;
};

function csrf(): string {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export default function VorlageBearbeiten({
    art,
    titel,
    beschreibung,
    vorlage,
    perMail,
    form,
    formStandard,
    sprache,
    sprachen,
    angepassteFassungen,
    angepasst,
    platzhalter,
    unterzeichnende,
    gewaehlt,
    fotoPlatz,
    fotoPlaetze,
    maxUnterzeichnende,
}: Props) {
    const { data, setData, put, processing, errors, isDirty, setDefaults, recentlySuccessful } = useForm({
        ...vorlage,
        form,
        sprache,
        unterzeichnende: gewaehlt,
        foto_platz: fotoPlatz,
    });
    const mitFoto = unterzeichnende.filter((u) => data.unterzeichnende.includes(u.id) && u.hat_foto).length;
    const waehle = (id: number, an: boolean) =>
        setData('unterzeichnende', an ? [...data.unterzeichnende, id] : data.unterzeichnende.filter((x) => x !== id));
    const [vorschauFehler, setVorschauFehler] = useState('');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Vorlagen', href: '/vorlagen' },
        { title: titel, href: `/vorlagen/${art}` },
    ];

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        put(`/vorlagen/${art}`, { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    // Opens the PDF of the unsaved text in a new tab; the tab is opened first so pop-up blockers allow it.
    const vorschau = async () => {
        setVorschauFehler('');
        const fenster = window.open('', '_blank');
        const antwort = await fetch(`/vorlagen/${art}/vorschau`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/pdf', 'X-XSRF-TOKEN': csrf() },
            body: JSON.stringify(data),
        });
        if (!antwort.ok) {
            fenster?.close();
            setVorschauFehler('Die Vorschau konnte nicht erstellt werden.');
            return;
        }
        const url = URL.createObjectURL(await antwort.blob());
        if (fenster) fenster.location.href = url;
        else window.location.href = url;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    <p className="text-muted-foreground text-sm">{beschreibung}</p>
                </div>
                <nav aria-label="Sprache und Anrede" className="grid gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(sprachen).flatMap(([s, name]) =>
                            (['du', 'sie'] as const).map((f) => {
                                const aktiv = sprache === s && form === f;
                                const angepasst = angepassteFassungen.includes(`${s}-${f}`);
                                return (
                                    <Link
                                        key={`${s}-${f}`}
                                        href={`/vorlagen/${art}?sprache=${s}&form=${f}`}
                                        aria-current={aktiv ? 'page' : undefined}
                                        aria-label={`${name}, ${f === 'du' ? 'du' : 'Sie'}${angepasst ? ', angepasst' : ''}`}
                                        className={cn(
                                            'rounded-none border px-3 py-1 text-sm',
                                            aktiv ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                                        )}
                                    >
                                        {s.toUpperCase()} {f === 'du' ? 'du' : 'Sie'}
                                        {angepasst && <span aria-hidden="true"> ·</span>}
                                    </Link>
                                );
                            }),
                        )}
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Jeder Brief nimmt die Sprache und die Anrede, die beim Kontakt eingestellt sind. Ohne Angabe gilt die Anrede der Organisation
                        ({formStandard === 'sie' ? 'Sie' : 'du'}). Kontakte mit einer anderen Sprache erhalten den deutschen Text. Angepasste
                        Fassungen sind mit einem Punkt markiert.
                    </p>
                </nav>
                <Meldung />
                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-4">
                    <Textfeld id="betreff" label="Betreff" wert={data.betreff} setze={(w) => setData('betreff', w)} fehler={errors.betreff} pflicht />
                    <Textbereich
                        id="text"
                        label="Text"
                        zeilen={14}
                        wert={data.text}
                        setze={(w) => setData('text', w)}
                        fehler={errors.text}
                        pflicht
                        hinweis="Eine Leerzeile beginnt einen neuen Absatz."
                    />
                    {perMail && (
                        <Textbereich
                            id="mail_zusatz"
                            label="Zusatz in der E-Mail"
                            zeilen={3}
                            wert={data.mail_zusatz}
                            setze={(w) => setData('mail_zusatz', w)}
                            fehler={errors.mail_zusatz}
                            hinweis="Steht in der E-Mail nach dem Text und vor der Unterschrift, z.B. ein Hinweis auf den Anhang. Im Brief erscheint er nicht. Leer lassen, wenn es keinen braucht."
                        />
                    )}
                    <fieldset className="grid gap-2" aria-describedby="unterzeichnende-hinweis">
                        <legend className="beschriftung mb-1.5">Unterschrift</legend>
                        {unterzeichnende.length === 0 ? (
                            <p id="unterzeichnende-hinweis" className="text-muted-foreground text-sm">
                                Der Brief endet mit dem Vereinsnamen. Personen, die unterschreiben, erfasst du unter{' '}
                                <Link href="/organisation" className="underline">
                                    Organisation
                                </Link>
                                .
                            </p>
                        ) : (
                            <>
                                {unterzeichnende.map((u) => {
                                    const an = data.unterzeichnende.includes(u.id);
                                    return (
                                        <Ankreuzfeld
                                            key={u.id}
                                            id={`unterzeichnende_${u.id}`}
                                            label={u.funktion ? `${u.name}, ${u.funktion}` : u.name}
                                            wert={an}
                                            setze={(w) =>
                                                w && !an && data.unterzeichnende.length >= maxUnterzeichnende ? undefined : waehle(u.id, w)
                                            }
                                        />
                                    );
                                })}
                                <p id="unterzeichnende-hinweis" className="text-muted-foreground text-sm">
                                    Höchstens {maxUnterzeichnende} Personen. Ohne Auswahl endet der Brief mit dem Vereinsnamen.
                                </p>
                                <Auswahl
                                    id="foto_platz"
                                    label="Foto im Brief"
                                    optionen={fotoPlaetze}
                                    wert={data.foto_platz}
                                    setze={(w) => setData('foto_platz', w)}
                                    fehler={errors.foto_platz}
                                    hinweis={
                                        data.foto_platz !== 'keins' && mitFoto === 0
                                            ? 'Keine der gewählten Personen hat ein Foto. Fotos lädst du unter «Organisation» hoch.'
                                            : 'Zeigt das Foto der unterzeichnenden Personen.'
                                    }
                                />
                                {errors.unterzeichnende && (
                                    <p role="alert" className="text-destructive text-sm">
                                        {errors.unterzeichnende}
                                    </p>
                                )}
                            </>
                        )}
                    </fieldset>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="submit" disabled={processing || !isDirty}>
                            Speichern
                        </Button>
                        <Button type="button" variant="outline" onClick={vorschau}>
                            Vorschau als PDF
                        </Button>
                        <Button asChild variant="ghost">
                            <Link href="/vorlagen">Zurück</Link>
                        </Button>
                        <Gespeichert sichtbar={recentlySuccessful && !isDirty} />
                    </div>
                    {vorschauFehler && (
                        <p role="alert" className="text-destructive text-sm">
                            {vorschauFehler}
                        </p>
                    )}
                </form>

                <section className="grid gap-2 border-t pt-4" aria-labelledby="platzhalter">
                    <h2 id="platzhalter" className="titel-abschnitt">
                        Platzhalter
                    </h2>
                    <p className="text-muted-foreground text-sm">Werden beim Erstellen durch die Angaben ersetzt.</p>
                    <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                        {Object.entries(platzhalter).map(([name, text]) => (
                            <div key={name} className="contents">
                                <dt className="font-mono">{`{${name}}`}</dt>
                                <dd className="text-muted-foreground mb-1 sm:mb-0">{text}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                {angepasst && (
                    <section className="grid gap-2 border-t pt-4">
                        <p className="text-muted-foreground text-sm">Du hast diesen Text angepasst.</p>
                        <div>
                            <Button
                                variant="outline"
                                onClick={() => router.delete(`/vorlagen/${art}?form=${form}&sprache=${sprache}`, { preserveScroll: true })}
                            >
                                Standardtext wiederherstellen
                            </Button>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
