import { Ankreuzfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Jahr = { id: number; bezeichnung: string; zeitraum: string; abgeschlossen: boolean };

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

export default function Buchhaltung({
    jahre,
    konten,
    eroeffnung,
    debitoren,
    freigabeZwei,
}: {
    jahre: Jahr[];
    konten: number;
    eroeffnung: boolean;
    debitoren: boolean;
    freigabeZwei: boolean;
}) {
    const { auth } = usePage<SharedData>().props;
    const darf = auth.darf?.bearbeiten;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buchhaltung" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <h1 className="titel-seite">Buchhaltung</h1>
                <Meldung />
                {auth.revisionBis && (
                    <p className="max-w-prose text-sm">
                        Lesezugang für die Revision bis {auth.revisionBis}. Du siehst alle Buchungen, Konten, Spenden und Berichte und kannst sie als
                        PDF oder CSV herunterladen; ändern lässt sich nichts.
                    </p>
                )}
                <ul className="grid gap-2">
                    <Eintrag
                        href="/buchhaltung/journal"
                        titel="Journal"
                        text={darf ? 'Alle Buchungen eines Geschäftsjahrs, neue Buchung erfassen.' : 'Alle Buchungen eines Geschäftsjahrs.'}
                    />
                    <Eintrag href="/buchhaltung/berichte" titel="Jahresrechnung" text="Bilanz, Erfolgsrechnung, Fonds, Abschluss und Export." />
                    <Eintrag href="/buchhaltung/rechnungen" titel="Rechnungen" text="Rechnungen und Spesen zum Bezahlen, mit Beleg und Fälligkeit." />
                    <Eintrag href="/buchhaltung/kassen" titel="Kassenbuch" text="Bargeld in Handkasse und Anlasskassen, mit Bestand und Belegen." />
                    <Eintrag
                        href="/buchhaltung/spenden"
                        titel="Spenden"
                        text="Alle Spenden eines Jahres mit Summe, nach Kostenstelle und Zahlungsart."
                    />
                    {darf && (
                        <Eintrag
                            href="/buchhaltung/spesen"
                            titel="Spesen"
                            text="Persönliche Links, über die Helferinnen und Helfer Spesen einreichen."
                        />
                    )}
                    <Eintrag href="/buchhaltung/konten" titel="Kontenplan" text={`${konten} Konten`} />
                    <Eintrag href="/buchhaltung/kostenstellen" titel="Kostenstellen" text="Projekte, Bereiche, Anlässe und zweckgebundene Fonds." />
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

                <section className="grid gap-2" aria-labelledby="jahre">
                    <h2 id="jahre" className="titel-abschnitt">
                        Geschäftsjahre
                    </h2>
                    <ul className="grid gap-2">
                        {jahre.map((j) => (
                            <li key={j.id} className="flex flex-wrap items-center gap-2 rounded-md border p-3 text-sm">
                                <span className="font-medium">{j.bezeichnung}</span>
                                <span className="text-muted-foreground tabular-nums">{j.zeitraum}</span>
                                <Badge variant={j.abgeschlossen ? 'secondary' : 'outline'}>{j.abgeschlossen ? 'abgeschlossen' : 'offen'}</Badge>
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="grid gap-2" aria-labelledby="automatisch">
                    <h2 id="automatisch" className="titel-abschnitt">
                        Automatische Buchungen
                    </h2>
                    <p className="text-muted-foreground text-sm">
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
                </section>

                {darf && (
                    <section className="grid gap-2 border-t pt-4" aria-labelledby="einstellungen">
                        <h2 id="einstellungen" className="titel-abschnitt">
                            Einstellungen
                        </h2>
                        <Ankreuzfeld
                            id="debitoren"
                            label="Offene Beiträge als Debitoren führen"
                            wert={debitoren}
                            setze={(w) => router.put('/buchhaltung/einstellungen', { debitoren: w }, { preserveScroll: true })}
                            hinweis="Bucht Beiträge schon bei der Rechnung statt erst bei der Zahlung. Nötig, wenn offene Beiträge in der Bilanz stehen sollen, etwa für Swiss GAAP FER 21."
                        />
                        {auth.darf?.verwalten && (
                            <Ankreuzfeld
                                id="freigabe_zwei"
                                label="Rechnungen und Spesen von zwei Personen freigeben"
                                wert={freigabeZwei}
                                setze={(w) => router.put('/buchhaltung/einstellungen', { freigabe_zwei: w }, { preserveScroll: true })}
                                hinweis="Vier-Augen-Prinzip: Zwei verschiedene Personen geben jede Zahlung frei, wie es etwa die ZEWO verlangt. Sonst genügt eine."
                            />
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
