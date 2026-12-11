import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Ankreuzfeld, Auswahl, Textbereich, Textfeld } from '@/components/bausteine/felder';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Text = { betreff: string; text: string };

type Empfaenger = {
    email: number;
    post: number;
    couverts: number;
    ohne: { id: number; name: string }[];
    sprachen: Record<string, number>;
};

type Props = {
    rundschreiben: { id: number | null; betreff: string; text: string; uebersetzungen: Record<string, Text>; auswahl: string };
    auswahlen: Record<string, string>;
    empfaenger: Empfaenger | null;
    sprachen: Record<string, string>;
    vorlagen: Record<string, Text>;
    luecken: string[];
    platzhalter: Record<string, string>;
};

const personen = (n: number) => (n === 1 ? '1 Person' : `${n} Personen`);

function wege({ email, post, couverts }: Empfaenger) {
    const brief = `${personen(post)} per Brief${couverts < post ? ` in ${couverts} Couverts` : ''}`;
    return [email > 0 && `${personen(email)} per E-Mail`, post > 0 && brief].filter(Boolean).join(' und ');
}

export default function RundschreibenFormular({ rundschreiben: r, auswahlen, empfaenger, sprachen, vorlagen, luecken, platzhalter }: Props) {
    const neu = r.id === null;
    const form = useForm({ auswahl: r.auswahl, betreff: r.betreff, text: r.text, uebersetzungen: r.uebersetzungen });
    const { data, setData, post, put, processing, isDirty, setDefaults } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const [laedt, setLaedt] = useState(false);
    const titel = neu ? 'Neues Rundschreiben' : r.betreff;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Versand', href: '/versand' },
        { title: 'Rundschreiben', href: '/rundschreiben' },
        { title: neu ? 'Neu' : titel, href: '#' },
    ];

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (neu) post('/rundschreiben', { onSuccess: () => setDefaults() });
        else put(`/rundschreiben/${r.id}`, { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const waehleGruppe = (auswahl: string) => {
        setData('auswahl', auswahl);
        router.reload({ data: { auswahl }, only: ['empfaenger'], onStart: () => setLaedt(true), onFinish: () => setLaedt(false) });
    };

    const setzeText = (sprache: string, text: Text | null) => {
        const rest = Object.fromEntries(Object.entries(data.uebersetzungen).filter(([s]) => s !== sprache));
        setData('uebersetzungen', text ? { ...rest, [sprache]: text } : rest);
    };

    // A language is offered once somebody in the group speaks it, or a text in it already exists.
    const angebot = Object.entries(sprachen).filter(([s]) => (empfaenger?.sprachen[s] ?? 0) > 0 || data.uebersetzungen[s]);
    const erreichbar = empfaenger ? empfaenger.email + empfaenger.post : 0;
    const hindernis = isDirty
        ? 'Speichere zuerst den Entwurf.'
        : luecken.length > 0
          ? `Ersetze im Text zuerst: ${luecken.join(', ')}.`
          : erreichbar === 0
            ? 'In dieser Gruppe ist niemand erreichbar.'
            : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="seite gap-abstand-m flex flex-col">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    <p className="text-muted-foreground text-sm">Wer E-Mail hat, bekommt den Text als E-Mail, alle anderen als Brief.</p>
                </div>
                <Meldung />
                <form onSubmit={absenden} noValidate className="gap-abstand-m grid">
                    <FehlerUebersicht fehler={form.errors} />
                    <div className="grid gap-2">
                        <Auswahl
                            id="auswahl"
                            label="Empfänger"
                            pflicht
                            optionen={auswahlen}
                            leer={data.auswahl === '' ? 'Bitte wählen' : undefined}
                            wert={data.auswahl}
                            setze={waehleGruppe}
                            fehler={errors.auswahl}
                        />
                        <div aria-live="polite" aria-busy={laedt} className="grid gap-1 text-sm">
                            {empfaenger && (
                                <p>
                                    {erreichbar > 0 ? `${wege(empfaenger)}.` : 'In dieser Gruppe ist niemand per E-Mail oder Post erreichbar.'}
                                    {empfaenger.couverts < empfaenger.post && ' Personen im selben Haushalt bekommen einen gemeinsamen Brief.'}
                                </p>
                            )}
                            {empfaenger && empfaenger.ohne.length > 0 && (
                                <details>
                                    <summary className="cursor-pointer">{personen(empfaenger.ohne.length)} nicht erreichbar</summary>
                                    <p className="text-muted-foreground mt-1">Ohne gültige E-Mail und Adresse, oder die Person will keine Post.</p>
                                    <ul className="mt-1 grid gap-1">
                                        {empfaenger.ohne.map((k) => (
                                            <li key={k.id}>
                                                <Link href={`/kontakte/${k.id}/edit`} className="underline">
                                                    {k.name}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </div>
                    </div>

                    <Textfeld id="betreff" label="Betreff" pflicht wert={data.betreff} setze={(w) => setData('betreff', w)} fehler={errors.betreff} />
                    <Textbereich
                        id="text"
                        label="Text"
                        pflicht
                        zeilen={16}
                        wert={data.text}
                        setze={(w) => setData('text', w)}
                        fehler={errors.text}
                        hinweis="Eine Leerzeile beginnt einen neuen Absatz. Derselbe Text geht auch an mehrere Personen eines Haushalts, schreib darum «euch» oder «Sie»."
                    />

                    {angebot.map(([s, name]) => {
                        const text = data.uebersetzungen[s];
                        const anzahl = empfaenger?.sprachen[s] ?? 0;
                        return (
                            <div key={s} className="grid gap-4">
                                <Ankreuzfeld
                                    id={`eigen_${s}`}
                                    label={`Eigener Text auf ${name}`}
                                    wert={Boolean(text)}
                                    setze={(an) => setzeText(s, an ? (r.uebersetzungen[s] ?? vorlagen[s]) : null)}
                                    hinweis={
                                        anzahl > 0
                                            ? text
                                                ? `Für ${personen(anzahl)} mit dieser Sprache.`
                                                : `${personen(anzahl)} mit dieser Sprache: Ohne eigenen Text kommt der deutsche.`
                                            : 'In dieser Gruppe spricht niemand diese Sprache.'
                                    }
                                />
                                {text && (
                                    <div lang={s} className="grid gap-4">
                                        <Textfeld
                                            id={`betreff_${s}`}
                                            label={`Betreff (${name})`}
                                            pflicht
                                            wert={text.betreff}
                                            setze={(w) => setzeText(s, { ...text, betreff: w })}
                                            fehler={errors[`uebersetzungen.${s}.betreff`]}
                                        />
                                        <Textbereich
                                            id={`text_${s}`}
                                            label={`Text (${name})`}
                                            pflicht
                                            zeilen={14}
                                            wert={text.text}
                                            setze={(w) => setzeText(s, { ...text, text: w })}
                                            fehler={errors[`uebersetzungen.${s}.text`]}
                                        />
                                    </div>
                                )}
                            </div>
                        );
                    })}

                    <details className="text-sm">
                        <summary className="cursor-pointer">Platzhalter für den Text</summary>
                        <dl className="mt-2 grid gap-x-4 gap-y-1 @xl:grid-cols-[max-content_1fr]">
                            {Object.entries(platzhalter).map(([name, text]) => (
                                <div key={name} className="contents">
                                    <dt className="font-semibold">{`{${name}}`}</dt>
                                    <dd className="text-muted-foreground mb-1 @xl:mb-0">{text}</dd>
                                </div>
                            ))}
                        </dl>
                    </details>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" variant={neu || isDirty ? 'default' : 'outline'} disabled={processing || (!neu && !isDirty)}>
                            Entwurf speichern
                        </Button>
                        {!neu && (
                            <Button variant="outline" asChild>
                                <a href={`/rundschreiben/${r.id}/vorschau`} target="_blank" rel="noopener">
                                    Vorschau als PDF
                                </a>
                            </Button>
                        )}
                    </div>
                </form>

                {!neu && (
                    <section aria-labelledby="versenden-titel" className="pt-abstand-m grid gap-3 border-t">
                        <h2 id="versenden-titel" className="titel-abschnitt">
                            Versenden
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Die E-Mails gehen in die Warteschlange, die Briefe druckst du unter «Versand». Für eine Einladung zur Vereinsversammlung
                            regeln eure Statuten Form und Frist: Prüf, ob E-Mail erlaubt ist.
                        </p>
                        {hindernis && (
                            <p id="versenden-hindernis" className="text-sm font-semibold">
                                {hindernis}
                            </p>
                        )}
                        <div>
                            <Bestaetigen
                                variante="default"
                                knopf="Versenden…"
                                titel="Rundschreiben versenden?"
                                text={`«${r.betreff}» geht an ${empfaenger ? wege(empfaenger) : ''}. Danach lässt sich der Text nicht mehr ändern.`}
                                ja="Jetzt versenden"
                                deaktiviert={hindernis !== null || laedt}
                                ausfuehren={(fertig) => router.post(`/rundschreiben/${r.id}/versenden`, {}, { onFinish: fertig })}
                            />
                        </div>
                    </section>
                )}
                {!neu && <Loeschbereich art="Entwurf" bezeichnung={`«${r.betreff}»`} url={`/rundschreiben/${r.id}`} />}
            </div>
        </AppLayout>
    );
}
