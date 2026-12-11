import { Ankreuzfeld } from '@/components/bausteine/felder';
import { Gespeichert } from '@/components/bausteine/gespeichert';
import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';
import { FormEvent } from 'react';

type Jahr = { id: number; bezeichnung: string; zeitraum: string; abgeschlossen: boolean };
type Naechstes = { href: string; anzahl: number | null; dringend: boolean; titel: string; text: string };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Buchhaltung', href: '/buchhaltung' }];

function Eintrag({ href, titel, text }: { href: string; titel: string; text: string }) {
    return (
        <li className="hover:bg-muted/50 focus-within:ring-ring relative rounded-md border p-3 pr-10 focus-within:ring-2">
            <Link href={href} className="font-medium after:absolute after:inset-0 after:content-[''] focus:outline-hidden">
                {titel}
            </Link>
            <span className="text-muted-foreground mt-1 block text-sm">{text}</span>
            <ChevronRight className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2" aria-hidden="true" />
        </li>
    );
}

function AlsNaechstes({ eintraege }: { eintraege: Naechstes[] }) {
    return (
        <section className="grid gap-2" aria-labelledby="naechstes">
            <h2 id="naechstes" className="titel-abschnitt">
                Als Nächstes
            </h2>
            {eintraege.length === 0 ? (
                <p className="text-muted-foreground text-sm">Nichts offen: keine Rechnungen, Spesen oder Zahlungen, die auf dich warten.</p>
            ) : (
                <ul className="grid gap-2">
                    {eintraege.map((e) => (
                        <li
                            key={e.titel}
                            className={cn(
                                'bg-card hover:bg-muted/50 focus-within:ring-ring relative flex items-start gap-3 rounded-md border p-3 pr-10 focus-within:ring-2',
                                e.dringend && 'border-destructive',
                            )}
                        >
                            {e.anzahl !== null && (
                                <span className={cn('min-w-8 text-2xl leading-7 font-semibold tabular-nums', e.dringend && 'text-destructive')}>
                                    {e.anzahl}
                                </span>
                            )}
                            <span className="grid gap-1">
                                <Link href={e.href} className="font-medium after:absolute after:inset-0 after:content-[''] focus:outline-hidden">
                                    {e.titel}
                                </Link>
                                <span className="text-muted-foreground text-sm">{e.text}</span>
                            </span>
                            <ChevronRight className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2" aria-hidden="true" />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function Einstellungen({ debitoren, freigabeZwei, verwalten }: { debitoren: boolean; freigabeZwei: boolean; verwalten: boolean }) {
    const { data, setData, setDefaults, put, transform, processing, isDirty, recentlySuccessful } = useForm({
        debitoren,
        freigabe_zwei: freigabeZwei,
    });
    const speichern = (e: FormEvent) => {
        e.preventDefault();
        // Only the administration may send the release setting; the server refuses it from anyone else.
        transform((d) => (verwalten ? d : { debitoren: d.debitoren }));
        // The saved values become the new baseline, so the button disables again and a change back counts as a change.
        put('/buchhaltung/einstellungen', { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    return (
        <form onSubmit={speichern} className="grid gap-3" aria-labelledby="einstellungen">
            <h3 id="einstellungen" className="font-semibold">
                Einstellungen
            </h3>
            <Ankreuzfeld
                id="debitoren"
                label="Offene Beiträge als Debitoren führen"
                wert={data.debitoren}
                setze={(w) => setData('debitoren', w)}
                hinweis="Bucht Beiträge schon bei der Rechnung statt erst bei der Zahlung. Nötig, wenn offene Beiträge in der Bilanz stehen sollen, etwa für Swiss GAAP FER 21. Beim Speichern bucht die App die Beiträge offener Jahre neu."
            />
            {verwalten && (
                <Ankreuzfeld
                    id="freigabe_zwei"
                    label="Rechnungen und Spesen von zwei Personen freigeben"
                    wert={data.freigabe_zwei}
                    setze={(w) => setData('freigabe_zwei', w)}
                    hinweis="Vier-Augen-Prinzip: Zwei verschiedene Personen geben jede Zahlung frei, wie es etwa die ZEWO verlangt. Sonst genügt eine."
                />
            )}
            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" variant="outline" disabled={processing || !isDirty}>
                    Einstellungen speichern
                </Button>
                <Gespeichert sichtbar={recentlySuccessful && !isDirty} />
            </div>
        </form>
    );
}

export default function Buchhaltung({
    jahre,
    konten,
    eroeffnung,
    debitoren,
    freigabeZwei,
    naechstes,
}: {
    jahre: Jahr[];
    konten: number;
    eroeffnung: boolean;
    debitoren: boolean;
    freigabeZwei: boolean;
    naechstes: Naechstes[];
}) {
    const { auth } = usePage<SharedData>().props;
    const darf = auth.darf?.bearbeiten;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buchhaltung" />
            <div className="flex max-w-3xl flex-col gap-8 p-4">
                <h1 className="titel-seite">Buchhaltung</h1>
                <Meldung />
                {auth.revisionBis && (
                    <p className="-mt-4 max-w-prose text-sm">
                        Lesezugang für die Revision bis {auth.revisionBis}. Du siehst alle Buchungen, Konten, Spenden und Berichte und kannst sie als
                        PDF oder CSV herunterladen; ändern lässt sich nichts.
                    </p>
                )}

                {darf && <AlsNaechstes eintraege={naechstes} />}

                <section className="grid gap-2" aria-labelledby="bereiche">
                    <h2 id="bereiche" className="titel-abschnitt">
                        Bereiche
                    </h2>
                    <ul className="grid gap-2 sm:grid-cols-2">
                        <Eintrag
                            href="/buchhaltung/journal"
                            titel="Journal"
                            text={darf ? 'Alle Buchungen eines Geschäftsjahrs, neue Buchung erfassen.' : 'Alle Buchungen eines Geschäftsjahrs.'}
                        />
                        <Eintrag
                            href="/buchhaltung/rechnungen"
                            titel="Rechnungen"
                            text="Rechnungen und Spesen zum Bezahlen, mit Beleg und Fälligkeit."
                        />
                        <Eintrag
                            href="/buchhaltung/kassen"
                            titel="Kassenbuch"
                            text="Bargeld in Handkasse und Anlasskassen, mit Bestand und Belegen."
                        />
                        <Eintrag
                            href="/buchhaltung/spenden"
                            titel="Spenden"
                            text="Alle Spenden eines Jahres mit Summe, nach Kostenstelle und Zahlungsart."
                        />
                        <Eintrag href="/buchhaltung/berichte" titel="Jahresrechnung" text="Bilanz, Erfolgsrechnung, Fonds, Abschluss und Export." />
                        {darf && (
                            <Eintrag
                                href="/buchhaltung/spesen"
                                titel="Spesen"
                                text="Persönliche Links, über die Helferinnen und Helfer Spesen einreichen."
                            />
                        )}
                    </ul>
                </section>

                <section className="grid gap-4 border-t pt-6" aria-labelledby="einrichtung">
                    <h2 id="einrichtung" className="titel-abschnitt">
                        Einrichtung
                    </h2>
                    <ul className="grid gap-2 sm:grid-cols-2">
                        <Eintrag href="/buchhaltung/konten" titel="Kontenplan" text={`${konten} Konten`} />
                        <Eintrag
                            href="/buchhaltung/kostenstellen"
                            titel="Kostenstellen"
                            text="Projekte, Bereiche, Anlässe und zweckgebundene Fonds."
                        />
                        {darf && (
                            <Eintrag
                                href="/buchhaltung/eroeffnung"
                                titel="Anfangsbestände"
                                text={
                                    eroeffnung
                                        ? 'Erfasst. Lässt sich bis zum ersten Abschluss ändern.'
                                        : 'Noch nicht erfasst: Bank, Kasse und weitere Bestände zu Beginn.'
                                }
                            />
                        )}
                        {auth.darf?.verwalten && (
                            <Eintrag href="/revisionszugang" titel="Revisionszugang" text="Lesezugang auf Zeit für die Revisionsstelle." />
                        )}
                    </ul>

                    <div className="grid gap-2">
                        <h3 className="font-semibold">Geschäftsjahre</h3>
                        <ul className="grid gap-2">
                            {jahre.map((j) => (
                                <li key={j.id} className="flex flex-wrap items-center gap-2 rounded-md border p-3 text-sm">
                                    <span className="font-medium">{j.bezeichnung}</span>
                                    <span className="text-muted-foreground tabular-nums">{j.zeitraum}</span>
                                    <span className="inline-flex items-center gap-2">
                                        <Statusfigur figur={j.abgeschlossen ? 'voll' : 'leer'} />
                                        {j.abgeschlossen ? 'abgeschlossen' : 'offen'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <div className="grid gap-2">
                        <h3 className="font-semibold">Automatische Buchungen</h3>
                        <p className="text-muted-foreground max-w-prose text-sm">
                            Spenden, Beiträge, Guthaben, Online-Spenden und der Kontoauszug buchen sich selbst. Was noch keinem Zweck zugeordnet ist,
                            steht auf «Ungeklärte Zahlungen». Jede Nacht prüft die App, ob alles verbucht ist.
                        </p>
                        {darf && (
                            <div>
                                <Button variant="outline" onClick={() => router.post('/buchhaltung/nachfuehren', {}, { preserveScroll: true })}>
                                    Jetzt nachführen
                                </Button>
                            </div>
                        )}
                    </div>

                    {darf && <Einstellungen debitoren={debitoren} freigabeZwei={freigabeZwei} verwalten={!!auth.darf?.verwalten} />}
                </section>
            </div>
        </AppLayout>
    );
}
