import { EntfernenKnopf } from '@/components/bausteine/entfernen-knopf';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Dateifeld, Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import { router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

export type Zertifikat = {
    name: string;
    aussteller: string;
    selbst: boolean;
    gueltig_bis: string;
    abgelaufen: boolean;
    fingerabdruck: string;
};

function Hochladen({ fertig }: { fertig: () => void }) {
    const { data, setData, post, processing, errors, reset } = useForm({ zertifikat: null as File | null, passwort: '' });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/organisation/signatur/hochladen', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                fertig();
            },
        });
    };

    return (
        <form onSubmit={absenden} noValidate className="grid gap-4 rounded-lg border p-4">
            <FehlerUebersicht fehler={errors} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Dateifeld
                    id="zertifikat"
                    label="Zertifikatsdatei"
                    accept=".p12,.pfx,application/x-pkcs12"
                    setze={(d) => setData('zertifikat', d)}
                    fehler={errors.zertifikat}
                    hinweis="PKCS#12 (.p12 oder .pfx) mit privatem Schlüssel, wie ihr sie vom Anbieter erhaltet."
                    className="col-span-full"
                />
                <Textfeld
                    id="passwort"
                    label="Passwort der Datei"
                    typ="password"
                    autoComplete="off"
                    wert={data.passwort}
                    setze={(w) => setData('passwort', w)}
                    fehler={errors.passwort}
                />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing}>
                    Hochladen
                </Button>
                <Button type="button" variant="ghost" onClick={fertig}>
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}

/** Certificate for signing single donation receipts. Without one, receipts stay unsigned. */
export function Signatur({ zertifikat }: { zertifikat: Zertifikat | null }) {
    const [hochladen, setHochladen] = useState(false);
    const [laeuft, setLaeuft] = useState(false);
    const erzeugen = () =>
        router.post(
            '/organisation/signatur/erzeugen',
            {},
            { preserveScroll: true, onStart: () => setLaeuft(true), onFinish: () => setLaeuft(false) },
        );

    return (
        <section className="grid gap-4 border-t pt-8" aria-labelledby="signatur-titel">
            <div className="grid gap-1">
                <h2 id="signatur-titel" className="titel-abschnitt">
                    Digitale Signatur
                </h2>
                <p className="text-muted-foreground text-sm">
                    Spendenbescheinigungen, die einzeln per Mail oder als Download hinausgehen, werden digital signiert. Im PDF-Leser sieht man dann,
                    dass das Dokument von euch stammt und nicht verändert wurde. Sammel-PDFs zum Drucken bleiben unsigniert.
                </p>
            </div>

            {zertifikat ? (
                <div className="grid gap-3 rounded-lg border p-4">
                    {zertifikat.abgelaufen && (
                        <p className="text-destructive text-sm font-semibold" role="status">
                            Das Zertifikat ist abgelaufen. Bescheinigungen werden nicht mehr signiert, bis du ein neues erzeugst oder hochlädst.
                        </p>
                    )}
                    <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]">
                        <dt className="text-muted-foreground">Ausgestellt für</dt>
                        <dd className="min-w-0">{zertifikat.name}</dd>
                        <dt className="text-muted-foreground">Aussteller</dt>
                        <dd className="min-w-0">{zertifikat.selbst ? 'Selbst ausgestellt' : zertifikat.aussteller}</dd>
                        <dt className="text-muted-foreground">Gültig bis</dt>
                        <dd className="tabular-nums">{zertifikat.gueltig_bis}</dd>
                        <dt className="text-muted-foreground">Fingerabdruck (SHA-256)</dt>
                        <dd className="min-w-0 font-mono text-xs break-all">{zertifikat.fingerabdruck}</dd>
                    </dl>
                    {zertifikat.selbst && (
                        <p className="text-muted-foreground text-sm">
                            Acrobat zeigt bei einem selbst ausgestellten Zertifikat «Gültigkeit unbekannt». Dass das Dokument unverändert ist, lässt
                            sich trotzdem prüfen. Wer nachfragt, vergleicht den Fingerabdruck oben mit dem in der Signatur.
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {!hochladen && (
                            <Button type="button" variant="outline" onClick={() => setHochladen(true)}>
                                Anderes Zertifikat hochladen
                            </Button>
                        )}
                        <EntfernenKnopf was="Das Zertifikat" url="/organisation/signatur" />
                    </div>
                </div>
            ) : (
                <div className="grid gap-3">
                    <p className="text-sm">
                        Noch kein Zertifikat. Ein selbst erzeugtes kostet nichts und ist zehn Jahre gültig. Ein gekauftes Dokumentzertifikat erkennt
                        Acrobat ohne Hinweis als vertrauenswürdig.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" onClick={erzeugen} disabled={laeuft}>
                            Zertifikat erzeugen
                        </Button>
                        {!hochladen && (
                            <Button type="button" variant="outline" onClick={() => setHochladen(true)}>
                                Eigenes Zertifikat hochladen
                            </Button>
                        )}
                    </div>
                </div>
            )}
            {hochladen && <Hochladen fertig={() => setHochladen(false)} />}
        </section>
    );
}
