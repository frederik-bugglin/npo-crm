import { Belegfeld, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FilePdfIcon, ImageIcon } from '@phosphor-icons/react';

type Zeile = { konto: string; konto_id: number; kostenstelle: string | null; kostenstelle_id: number | null; soll: string; haben: string };
type Verweis = { id: number; nummer: number } | null;
type BelegEintrag = { id: number; dateiname: string; groesse: string; bild: boolean; entfernbar: boolean };
type Buchung = {
    id: number;
    nummer: number;
    datum: string;
    text: string;
    betrag: string;
    jahr: string;
    automatisch: boolean;
    ursprung: { text: string; url: string | null } | null;
    zeilen: Zeile[];
    storno_von: Verweis;
    storniert_durch: Verweis;
    belege: BelegEintrag[];
    offen: boolean;
    stornierbar: boolean;
};

function Belege({ buchung, darf }: { buchung: Buchung; darf: boolean }) {
    const form = useForm({ belege: [] as File[] });
    const fehler = Object.entries(form.errors).find(([k]) => k.startsWith('belege'))?.[1];

    return (
        <section className="grid gap-3" aria-labelledby="belege-titel">
            <h2 id="belege-titel" className="titel-abschnitt">
                Belege
            </h2>
            {buchung.belege.length === 0 ? (
                <p className="text-muted-foreground text-sm">Kein Beleg angehängt.</p>
            ) : (
                <ul className="grid gap-2">
                    {buchung.belege.map((b) => {
                        const Icon = b.bild ? ImageIcon : FilePdfIcon;
                        return (
                            <li key={b.id} className="bg-card flex items-start gap-3 border p-3 text-sm">
                                <Icon className="text-muted-foreground mt-0.5 size-5 shrink-0" aria-hidden="true" />
                                <div className="grid min-w-0 flex-1 gap-1">
                                    <a
                                        href={`/buchhaltung/belege/${b.id}`}
                                        target="_blank"
                                        rel="noopener"
                                        className="break-words underline-offset-4 hover:underline"
                                    >
                                        {b.dateiname}
                                        <span className="sr-only"> (öffnet in neuem Tab)</span>
                                    </a>
                                    <div className="text-muted-foreground flex flex-wrap items-center gap-x-3 text-xs tabular-nums">
                                        <span>{b.groesse}</span>
                                        {darf && b.entfernbar && (
                                            <button
                                                type="button"
                                                className="hover:text-foreground min-h-6 underline-offset-4 hover:underline"
                                                onClick={() => router.delete(`/buchhaltung/belege/${b.id}`, { preserveScroll: true })}
                                            >
                                                Entfernen<span className="sr-only"> {b.dateiname}</span>
                                            </button>
                                        )}
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            {darf && buchung.offen && (
                <form
                    className="grid gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/buchhaltung/buchungen/${buchung.id}/belege`, { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <Belegfeld
                        id="belege"
                        label="Beleg anhängen"
                        dateien={form.data.belege}
                        setze={(w) => form.setData('belege', w)}
                        fehler={fehler}
                        hinweis="PDF oder Foto, bis 10 MB pro Datei. Belege eines abgeschlossenen Jahrs bleiben unverändert."
                    />
                    <div>
                        <Button type="submit" variant="outline" disabled={form.processing || form.data.belege.length === 0}>
                            Hochladen
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

export default function BuchungAnsicht({ buchung }: { buchung: Buchung }) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const { data, setData, post, processing } = useForm({ grund: '' });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Buchhaltung', href: '/buchhaltung' },
        { title: 'Journal', href: '/buchhaltung/journal' },
        { title: `Buchung ${buchung.nummer}`, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Buchung ${buchung.nummer}`} />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{buchung.text}</h1>
                    <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm tabular-nums">
                        Nr. {buchung.nummer} · {buchung.datum} · Geschäftsjahr {buchung.jahr} · {waehrung()} {buchung.betrag}
                        {buchung.automatisch && <Badge variant="secondary">automatisch</Badge>}
                    </p>
                </div>
                <Meldung />
                {buchung.ursprung && (
                    <p className="text-sm">
                        Entsteht automatisch aus:{' '}
                        {buchung.ursprung.url ? (
                            <Link href={buchung.ursprung.url} className="underline">
                                {buchung.ursprung.text}
                            </Link>
                        ) : (
                            buchung.ursprung.text
                        )}
                        . Ändert sich dort etwas, führt die App diese Buchung mit einem Storno nach.
                    </p>
                )}
                {buchung.storno_von && (
                    <p className="rounded-md border p-3 text-sm">
                        Hebt{' '}
                        <Link href={`/buchhaltung/buchungen/${buchung.storno_von.id}`} className="underline">
                            Buchung {buchung.storno_von.nummer}
                        </Link>{' '}
                        auf.
                    </p>
                )}
                {buchung.storniert_durch && (
                    <p className="rounded-md border p-3 text-sm">
                        Aufgehoben durch{' '}
                        <Link href={`/buchhaltung/buchungen/${buchung.storniert_durch.id}`} className="underline">
                            Buchung {buchung.storniert_durch.nummer}
                        </Link>
                        .
                    </p>
                )}
                <table className="w-full text-sm">
                    <caption className="sr-only">Buchungszeilen</caption>
                    <thead>
                        <tr className="border-b text-left">
                            <th scope="col" className="py-2 font-medium">
                                Konto
                            </th>
                            <th scope="col" className="py-2 text-right font-medium">
                                Soll
                            </th>
                            <th scope="col" className="py-2 text-right font-medium">
                                Haben
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {buchung.zeilen.map((z, i) => (
                            <tr key={i} className="border-b">
                                <td className="py-2 pr-2">
                                    <Link href={`/buchhaltung/konten/${z.konto_id}/blatt`} className="underline-offset-4 hover:underline">
                                        {z.konto}
                                    </Link>
                                    {z.kostenstelle && (
                                        <Link
                                            href={`/buchhaltung/kostenstellen/${z.kostenstelle_id}`}
                                            className="text-muted-foreground block text-sm underline-offset-4 hover:underline"
                                        >
                                            Kostenstelle {z.kostenstelle}
                                        </Link>
                                    )}
                                </td>
                                <td className="py-2 text-right tabular-nums">{z.soll}</td>
                                <td className="py-2 pl-2 text-right tabular-nums">{z.haben}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <Belege buchung={buchung} darf={Boolean(darf)} />
                <div>
                    <Button asChild variant="outline">
                        <Link href="/buchhaltung/journal">Zum Journal</Link>
                    </Button>
                </div>

                {darf && buchung.stornierbar && (
                    <section aria-labelledby="storno-titel" className="mt-10 border-t pt-6">
                        <h2 id="storno-titel" className="titel-gruppe">
                            Buchung stornieren
                        </h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Gebuchtes wird nicht geändert. Ein Storno bucht dieselben Beträge in umgekehrter Richtung; danach kannst du richtig neu
                            buchen.
                        </p>
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="outline" className="mt-3">
                                    Buchung stornieren…
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Buchung {buchung.nummer} stornieren?</DialogTitle>
                                    <DialogDescription>
                                        Die Gegenbuchung erhält eine neue Nummer und lässt sich nicht mehr aufheben.
                                    </DialogDescription>
                                </DialogHeader>
                                <Textfeld
                                    id="grund"
                                    label="Grund (optional)"
                                    wert={data.grund}
                                    setze={(w) => setData('grund', w)}
                                    hinweis="z.B. falsches Konto"
                                />
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button variant="outline">Abbrechen</Button>
                                    </DialogClose>
                                    <Button disabled={processing} onClick={() => post(`/buchhaltung/buchungen/${buchung.id}/storno`)}>
                                        Stornieren
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
