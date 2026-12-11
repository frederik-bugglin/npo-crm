import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerRechnung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CaretRightIcon as ChevronRight } from '@phosphor-icons/react';

type Eintrag = {
    id: number;
    lieferant: string;
    text: string;
    betrag: string;
    fremd: string | null;
    faellig: string;
    status: string;
    statusText: string;
    ueberfaellig: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Rechnungen', href: '/buchhaltung/rechnungen' },
];

type Zahlbar = { anzahl: number; summe: string; ohneIban: number; kontoFehlt: boolean };
type Lauf = { id: number; datum: string; anzahl: number; summe: string };

function Zahlen({ zahlbar, laeufe, heute, darf }: { zahlbar: Zahlbar; laeufe: Lauf[]; heute: string; darf: boolean }) {
    const form = useForm({ ausfuehrung_am: heute });
    if (zahlbar.anzahl === 0 && zahlbar.ohneIban === 0 && laeufe.length === 0) {
        return null;
    }

    return (
        <section className="bg-card grid gap-3 border p-4" aria-labelledby="zahlen-titel">
            <h2 id="zahlen-titel" className="titel-gruppe">
                Bezahlen
            </h2>
            <p className="text-sm tabular-nums">
                {zahlbar.anzahl === 0
                    ? 'Keine freigegebene Rechnung zum Bezahlen.'
                    : `${zahlbar.anzahl} freigegeben, total ${waehrung()} ${zahlbar.summe}. Die Zahlungsdatei lädst du im E-Banking hoch und gibst sie dort frei.`}
            </p>
            {zahlbar.ohneIban > 0 && (
                <p className="text-muted-foreground text-sm">
                    {zahlbar.ohneIban === 1 ? '1 freigegebene Rechnung hat' : `${zahlbar.ohneIban} freigegebene Rechnungen haben`} keine IBAN und
                    {zahlbar.ohneIban === 1 ? ' bleibt' : ' bleiben'} draussen.
                </p>
            )}
            {darf && zahlbar.anzahl > 0 && (
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/buchhaltung/rechnungen/zahlen', { preserveScroll: true });
                    }}
                >
                    <Textfeld
                        id="ausfuehrung_am"
                        label="Ausführen am"
                        typ="date"
                        wert={form.data.ausfuehrung_am}
                        setze={(w) => form.setData('ausfuehrung_am', w)}
                        fehler={form.errors.ausfuehrung_am}
                        className="w-44"
                    />
                    <Button type="submit" disabled={form.processing || zahlbar.kontoFehlt}>
                        Zahlungsdatei erstellen
                    </Button>
                </form>
            )}
            {zahlbar.kontoFehlt && zahlbar.anzahl > 0 && (
                <p className="text-sm">
                    Es fehlt die IBAN der Organisation.{' '}
                    <Link href="/organisation" className="underline underline-offset-4">
                        Unter Organisation eintragen
                    </Link>
                </p>
            )}
            {laeufe.length > 0 && (
                <div className="grid gap-1">
                    <h3 className="text-muted-foreground text-sm">Letzte Zahlungsdateien</h3>
                    <ul className="grid gap-1 text-sm tabular-nums">
                        {laeufe.map((l) => (
                            <li key={l.id}>
                                <a href={`/buchhaltung/zahlungslaeufe/${l.id}/datei`} className="underline underline-offset-4">
                                    {l.datum}: {l.anzahl} {l.anzahl === 1 ? 'Zahlung' : 'Zahlungen'}, {waehrung()} {l.summe}
                                </a>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

export default function Rechnungen({
    rechnungen,
    summe,
    anzahl,
    alle,
    zahlbar,
    laeufe,
    heute,
}: {
    rechnungen: Eintrag[];
    summe: string;
    anzahl: number;
    alle: boolean;
    zahlbar: Zahlbar;
    laeufe: Lauf[];
    heute: string;
}) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rechnungen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3 border-b pb-3">
                    <div className="grid gap-1">
                        <h1 className="titel-seite">Rechnungen</h1>
                        <p className="text-muted-foreground text-sm tabular-nums">
                            {anzahl === 0 ? 'Keine offene Rechnung.' : `${anzahl} offen, total ${waehrung()} ${summe}`}
                        </p>
                    </div>
                    {darf && (
                        <Button asChild>
                            <Link href="/buchhaltung/rechnungen/neu">Rechnung erfassen</Link>
                        </Button>
                    )}
                </div>
                <Meldung />
                <Zahlen zahlbar={zahlbar} laeufe={laeufe} heute={heute} darf={Boolean(darf)} />
                <nav aria-label="Auswahl" className="flex gap-4 text-sm">
                    <Link
                        href="/buchhaltung/rechnungen"
                        aria-current={!alle ? 'page' : undefined}
                        className={!alle ? 'font-semibold' : 'underline-offset-4 hover:underline'}
                    >
                        Offene
                    </Link>
                    <Link
                        href="/buchhaltung/rechnungen?status=alle"
                        aria-current={alle ? 'page' : undefined}
                        className={alle ? 'font-semibold' : 'underline-offset-4 hover:underline'}
                    >
                        Alle
                    </Link>
                </nav>
                {rechnungen.length === 0 ? (
                    <p className="bg-card border px-3 py-6 text-center text-sm">
                        {alle ? 'Noch keine Rechnung erfasst.' : 'Alles bezahlt oder noch nichts erfasst.'}
                    </p>
                ) : (
                    <ul className="grid gap-2">
                        {rechnungen.map((r) => (
                            <li
                                key={r.id}
                                className="bg-card focus-within:ring-ring relative grid gap-1 border p-3 pr-10 text-sm focus-within:ring-2 [&:hover_a]:underline"
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <Link
                                        href={`/buchhaltung/rechnungen/${r.id}`}
                                        className="font-semibold underline-offset-4 after:absolute after:inset-0 after:content-[''] focus:outline-hidden"
                                    >
                                        {r.lieferant}
                                    </Link>
                                    <span className="tabular-nums">
                                        {r.fremd ? (
                                            <>
                                                {r.fremd}{' '}
                                                <span className="text-muted-foreground">
                                                    (gebucht {waehrung()} {r.betrag})
                                                </span>
                                            </>
                                        ) : (
                                            `${waehrung()} ${r.betrag}`
                                        )}
                                    </span>
                                </div>
                                <span className="text-muted-foreground">{r.text}</span>
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="tabular-nums">fällig {r.faellig}</span>
                                    {r.ueberfaellig && <Badge variant="destructive">überfällig</Badge>}
                                    {r.status !== 'offen' && (
                                        <Badge variant="secondary">
                                            <Statusfigur figur={figurFuerRechnung(r.status)} />
                                            {r.statusText}
                                        </Badge>
                                    )}
                                </div>
                                <ChevronRight className="text-muted-foreground absolute top-1/2 right-3 size-5 -translate-y-1/2" aria-hidden="true" />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
