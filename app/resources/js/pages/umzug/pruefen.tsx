import { Ankreuzfeld, Auswahl } from '@/components/bausteine/felder';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

type Problem = { nr: number; name: string; fehler: string[]; dublette: 'bestand' | 'datei' | null };

type Props = {
    datei: string;
    art: string;
    artName: string;
    kopf: string[];
    beispiel: string[];
    zuordnung: Record<string, string>;
    ziele: Record<string, string>;
    zahlen: { zeilen: number; ok: number; dubletten: number; fehler: number };
    neueTypen: string[];
    probleme: Problem[];
    vorschau: Record<string, string | number>[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Daten importieren', href: '/umzug' }];

export default function UmzugPruefen({ datei, art, artName, kopf, beispiel, zuordnung, ziele, zahlen, neueTypen, probleme, vorschau }: Props) {
    const [spalten, setSpalten] = useState<Record<string, string>>(zuordnung);
    const [dubletten, setDubletten] = useState(false);
    const [laeuft, setLaeuft] = useState(false);
    const geaendert = JSON.stringify(spalten) !== JSON.stringify(zuordnung);
    const anzahl = zahlen.ok + (dubletten ? zahlen.dubletten : 0);
    const was = art === 'kontakte' ? 'Kontakte' : 'Spenden';

    const neuPruefen = () => router.get(`/umzug/${datei}`, { art, zuordnung: spalten }, { preserveScroll: true });
    const importieren = () =>
        router.post(
            `/umzug/${datei}`,
            { art, zuordnung: spalten, dubletten_anlegen: dubletten },
            { onStart: () => setLaeuft(true), onFinish: () => setLaeuft(false) },
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Import prüfen" />
            <div className="grid max-w-4xl grid-cols-1 gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="text-xl font-semibold">{artName} prüfen</h1>
                    <p className="text-muted-foreground">{zahlen.zeilen} Zeilen gelesen. Noch ist nichts importiert.</p>
                </div>

                <section className="grid gap-3" aria-labelledby="spalten-titel">
                    <h2 id="spalten-titel" className="font-semibold">
                        1. Spalten zuordnen
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        Erkannte Spalten sind vorausgewählt. Was du nicht brauchst, lässt du auf «Nicht importieren».
                    </p>
                    <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {kopf.map((name, i) => (
                            <li key={i} className="min-w-0 rounded-lg border p-3">
                                <Auswahl
                                    id={`spalte-${i}`}
                                    label={name || `Spalte ${i + 1}`}
                                    wert={spalten[i] ?? ''}
                                    setze={(w) => setSpalten({ ...spalten, [i]: w })}
                                    optionen={ziele}
                                    leer="Nicht importieren"
                                    hinweis={beispiel[i] ? `z.B. ${beispiel[i]}` : 'leer in der ersten Zeile'}
                                />
                            </li>
                        ))}
                    </ul>
                    {geaendert && (
                        <div>
                            <Button type="button" variant="outline" onClick={neuPruefen}>
                                Mit dieser Zuordnung neu prüfen
                            </Button>
                        </div>
                    )}
                </section>

                <section className="grid gap-3" aria-labelledby="ergebnis-titel">
                    <h2 id="ergebnis-titel" className="font-semibold">
                        2. Ergebnis
                    </h2>
                    <dl className="grid grid-cols-3 gap-2 text-center">
                        <div className="rounded-lg border p-3">
                            <dt className="text-muted-foreground text-sm">Bereit</dt>
                            <dd className="text-xl font-semibold tabular-nums">{zahlen.ok}</dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-muted-foreground text-sm">Mögliche Dubletten</dt>
                            <dd className="text-xl font-semibold tabular-nums">{zahlen.dubletten}</dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-muted-foreground text-sm">Mit Fehlern</dt>
                            <dd className="text-xl font-semibold tabular-nums">{zahlen.fehler}</dd>
                        </div>
                    </dl>
                    {neueTypen.length > 0 && (
                        <p className="text-sm">
                            Neue Mitgliedschaftsarten werden angelegt: {neueTypen.join(', ')}. Den Beitrag legst du danach unter
                            «Mitgliedschaftsarten» fest.
                        </p>
                    )}
                    {vorschau.length > 0 && (
                        <details className="rounded-lg border p-3">
                            <summary className="cursor-pointer font-medium">So sehen die ersten Einträge aus</summary>
                            <ul className="mt-3 grid gap-2 text-sm">
                                {vorschau.map((v, i) => (
                                    <li key={i} className="bg-muted/50 rounded p-2 break-words">
                                        {Object.entries(v)
                                            .map(([feld, wert]) => `${ziele[feld] ?? feld}: ${wert}`)
                                            .join(' · ')}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                    {probleme.length > 0 && (
                        <div className="grid gap-2">
                            <h3 className="font-medium">Zeilen, die nicht oder nur auf Wunsch importiert werden</h3>
                            <ul className="grid gap-2">
                                {probleme.map((p) => (
                                    <li key={p.nr} className="grid gap-1 rounded-lg border p-3 text-sm">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="text-muted-foreground tabular-nums">Zeile {p.nr}</span>
                                            <span className="font-medium">{p.name}</span>
                                            {p.dublette && (
                                                <Badge variant="secondary">
                                                    {p.dublette === 'bestand' ? 'schon im CRM' : 'doppelt in der Datei'}
                                                </Badge>
                                            )}
                                        </span>
                                        {p.fehler.length > 0 && <span className="text-destructive">{p.fehler.join(' · ')}</span>}
                                    </li>
                                ))}
                            </ul>
                            {zahlen.fehler + zahlen.dubletten > probleme.length && (
                                <p className="text-muted-foreground text-sm">Die ersten {probleme.length} sind angezeigt.</p>
                            )}
                        </div>
                    )}
                </section>

                <section className="grid gap-3 border-t pt-6" aria-labelledby="import-titel">
                    <h2 id="import-titel" className="font-semibold">
                        3. Importieren
                    </h2>
                    {zahlen.dubletten > 0 && (
                        <Ankreuzfeld
                            id="dubletten"
                            label={`Mögliche Dubletten trotzdem anlegen (${zahlen.dubletten})`}
                            wert={dubletten}
                            setze={setDubletten}
                            hinweis={
                                art === 'kontakte'
                                    ? 'Sonst werden sie übersprungen. Angelegte Dubletten führst du später unter «Dubletten» zusammen.'
                                    : 'Gleicher Kontakt, gleiches Datum, gleicher Betrag: meist schon importiert. Sonst werden sie übersprungen.'
                            }
                        />
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" onClick={importieren} disabled={laeuft || geaendert || anzahl === 0}>
                            {anzahl} {was} importieren
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.delete(`/umzug/${datei}`)}>
                            Abbrechen und Datei verwerfen
                        </Button>
                    </div>
                    {geaendert && <p className="text-muted-foreground text-sm">Prüf zuerst neu, damit die Zahlen zur Zuordnung passen.</p>}
                </section>
            </div>
        </AppLayout>
    );
}
