import { Bestaetigen } from '@/components/bausteine/bestaetigen';
import { EntfernenKnopf } from '@/components/bausteine/entfernen-knopf';
import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Belegfeld, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerRechnung, Statusfigur } from '@/components/bausteine/statusfigur';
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
import { betrag, datum, liesBetrag, waehrung } from '@/lib/format';
import { qrLesen } from '@/lib/qr-lesen';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FilePdfIcon, ImageIcon } from '@phosphor-icons/react';
import { FormEvent, useState } from 'react';

type Liste = Record<string, string>;
type BelegEintrag = { id: number; dateiname: string; bild: boolean; entfernbar: boolean };
type Rechnung = {
    id: number;
    lieferant: string;
    iban: string;
    referenz: string;
    mitteilung: string;
    strasse: string;
    hausnummer: string;
    plz: string;
    ort: string;
    land: string;
    betrag: string;
    waehrung: string;
    kurs: string;
    buchwert: string;
    rechnungsdatum: string;
    faellig_am: string;
    text: string;
    konto: string;
    kostenstelle: string;
    status: string;
    veraenderbar: boolean;
    stornierbar: boolean;
    stand: number;
    positionen: { datum: string; text: string; betrag_rappen: number; konto_id?: number | null }[] | null;
    spesen: boolean;
    statusText: string;
    bezahltAm: string | null;
    imZahlungslauf: boolean;
    perKarte: boolean;
    zahlbar: boolean;
    barzahlung: { id: number; nummer: number; aufhebbar: boolean } | null;
    freigabe: { benoetigt: number; erteilt: { name: string; am: string }[]; darf: boolean; zuruecknehmbar: boolean };
    buchung: { id: number; nummer: number } | null;
    belege: BelegEintrag[];
};
type Props = {
    rechnung: Rechnung | null;
    konten: Liste;
    pflichtKonten: string[];
    kostenstellen: Liste;
    heute: string;
    kassen: Liste;
    waehrungen: string[];
    letzterKurs: string;
};

type QrAntwort = {
    iban: string;
    lieferant: string;
    betrag: string | null;
    waehrung: string;
    referenz: string | null;
    mitteilung: string | null;
    adresse: { strasse: string; hausnummer: string; plz: string; ort: string; land: string };
    vorschlag: { konto: string; kostenstelle: string; text: string } | null;
    fehler?: string;
};

function xsrf(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
}

const WEGE = { bar: 'Bar aus der Kasse', bank: 'Per Karte oder E-Banking' } as const;

// Paid without a payment file: in cash it is booked at once, by card it waits for the debit in the bank statement.
function VonHandBezahlt({ rechnung, kassen, heute }: { rechnung: Rechnung; kassen: Liste; heute: string }) {
    const [offen, setOffen] = useState(false);
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        weg: 'bar' as keyof typeof WEGE,
        datum: heute,
        kasse: Object.keys(kassen)[0] ?? '',
    });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post(`/buchhaltung/rechnungen/${rechnung.id}/bezahlt`, { preserveScroll: true, onSuccess: () => setOffen(false) });
    };

    return (
        <Dialog
            open={offen}
            onOpenChange={(o) => {
                setOffen(o);
                clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button variant={rechnung.iban ? 'ghost' : 'default'} className="justify-self-start">
                    Als bezahlt erfassen…
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={absenden} noValidate className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Rechnung als bezahlt erfassen</DialogTitle>
                        <DialogDescription>
                            Für Rechnungen, die nicht über die Zahlungsdatei laufen, zum Beispiel eine Quittung aus dem Laden.
                        </DialogDescription>
                    </DialogHeader>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1.5 text-xs font-semibold tracking-wide uppercase">Bezahlt</legend>
                        <div className="flex flex-wrap gap-2">
                            {Object.entries(WEGE).map(([weg, name]) => (
                                <label
                                    key={weg}
                                    className={cn(
                                        'focus-within:ring-ring cursor-pointer rounded-none border px-3 py-1 text-sm focus-within:ring-2',
                                        data.weg === weg ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="weg"
                                        value={weg}
                                        checked={data.weg === weg}
                                        onChange={() => setData('weg', weg as keyof typeof WEGE)}
                                        className="sr-only"
                                    />
                                    {name}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    {data.weg === 'bar' ? (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Textfeld
                                id="bar_datum"
                                label="Bezahlt am"
                                typ="date"
                                pflicht
                                wert={data.datum}
                                setze={(w) => setData('datum', w)}
                                fehler={errors.datum}
                            />
                            {Object.keys(kassen).length > 1 && (
                                <Auswahl
                                    id="bar_kasse"
                                    label="Kasse"
                                    pflicht
                                    optionen={kassen}
                                    wert={data.kasse}
                                    setze={(w) => setData('kasse', w)}
                                    fehler={errors.kasse}
                                />
                            )}
                            <p className="text-muted-foreground col-span-full text-sm">
                                Die App bucht {rechnung.buchwert} aus der Kasse. Danach ist die Rechnung bezahlt.
                            </p>
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            Die Rechnung gilt als bezahlt, sobald die Belastung im Kontoauszug erscheint. Die App erkennt sie am Betrag.
                        </p>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Abbrechen
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={processing}>
                            Als bezahlt erfassen
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Freigabe({ rechnung, bearbeiten, kassen, heute }: { rechnung: Rechnung; bearbeiten: boolean; kassen: Liste; heute: string }) {
    const { benoetigt, erteilt, darf, zuruecknehmbar } = rechnung.freigabe;
    const fertig = rechnung.status !== 'offen';
    const stand =
        rechnung.status === 'bezahlt'
            ? rechnung.barzahlung
                ? `Bar bezahlt am ${rechnung.bezahltAm}.`
                : `Bezahlt am ${rechnung.bezahltAm}.`
            : rechnung.perKarte
              ? 'Per Karte oder E-Banking bezahlt. Sobald die Belastung im Kontoauszug erscheint, gilt die Rechnung als bezahlt.'
              : rechnung.imZahlungslauf
                ? 'In der Zahlungsdatei. Sobald die Belastung im Kontoauszug erscheint, gilt die Rechnung als bezahlt.'
                : fertig
                  ? rechnung.iban
                      ? 'Freigegeben, kommt in die nächste Zahlungsdatei.'
                      : 'Freigegeben. Ohne IBAN kommt sie nicht in die Zahlungsdatei: Erfasse hier, wie sie bezahlt wurde.'
                  : erteilt.length === 0
                    ? benoetigt === 2
                        ? 'Noch nicht freigegeben. Es braucht zwei verschiedene Personen.'
                        : 'Noch nicht freigegeben.'
                    : `${erteilt.length} von ${benoetigt} Freigaben erteilt.`;

    return (
        <section className="bg-card grid gap-3 border p-4" aria-labelledby="freigabe-titel">
            <h2 id="freigabe-titel" className="titel-gruppe">
                Freigabe
            </h2>
            <p className="text-sm">{stand}</p>
            {erteilt.length > 0 && (
                <ul className="text-muted-foreground grid gap-1 text-sm tabular-nums">
                    {erteilt.map((f, i) => (
                        <li key={i}>
                            {f.name}, {f.am}
                        </li>
                    ))}
                </ul>
            )}
            {rechnung.imZahlungslauf && bearbeiten && (
                <p className="text-muted-foreground text-sm">
                    {rechnung.perKarte
                        ? 'Kommt keine Belastung, weil die Zahlung nicht geklappt hat? Dann ist die Rechnung wieder freigegeben und offen.'
                        : 'Hat die Bank die Zahlung abgelehnt? Dann kommt die Rechnung wieder in die nächste Zahlungsdatei, nach einer neuen Freigabe.'}
                </p>
            )}
            {rechnung.imZahlungslauf && bearbeiten && (
                <button
                    type="button"
                    className="text-muted-foreground hover:text-foreground min-h-6 justify-self-start text-sm underline-offset-4 hover:underline"
                    onClick={() => router.post(`/buchhaltung/rechnungen/${rechnung.id}/nicht-bezahlt`, {}, { preserveScroll: true })}
                >
                    {rechnung.perKarte ? 'Doch nicht bezahlt' : 'Bank hat nicht bezahlt'}
                </button>
            )}
            {rechnung.barzahlung && (
                <p className="text-sm">
                    Gebucht mit{' '}
                    <Link href={`/buchhaltung/buchungen/${rechnung.barzahlung.id}`} className="underline underline-offset-4">
                        Buchung {rechnung.barzahlung.nummer}
                    </Link>
                    .
                </p>
            )}
            {rechnung.barzahlung?.aufhebbar && (
                <div>
                    <Bestaetigen
                        knopf="Barzahlung aufheben…"
                        variante="ghost"
                        titel="Barzahlung aufheben?"
                        text={`Die Buchung ${rechnung.barzahlung.nummer} wird storniert, das Geld zählt wieder zum Kassenbestand. Die Rechnung ist danach wieder freigegeben und offen.`}
                        ja="Aufheben"
                        ausfuehren={(fertig) =>
                            router.delete(`/buchhaltung/rechnungen/${rechnung.id}/bezahlt`, { preserveScroll: true, onFinish: fertig })
                        }
                    />
                </div>
            )}
            {rechnung.zahlbar && <VonHandBezahlt rechnung={rechnung} kassen={kassen} heute={heute} />}
            {(darf || zuruecknehmbar) && (
                <div className="flex flex-wrap items-center gap-3">
                    {darf && (
                        <Button
                            onClick={() =>
                                router.post(`/buchhaltung/rechnungen/${rechnung.id}/freigabe`, { stand: rechnung.stand }, { preserveScroll: true })
                            }
                        >
                            Freigeben
                        </Button>
                    )}
                    {zuruecknehmbar && (
                        <button
                            type="button"
                            className="text-muted-foreground hover:text-foreground min-h-6 text-sm underline-offset-4 hover:underline"
                            onClick={() => router.delete(`/buchhaltung/rechnungen/${rechnung.id}/freigabe`, { preserveScroll: true })}
                        >
                            Freigabe zurücknehmen
                        </button>
                    )}
                </div>
            )}
            {!fertig && rechnung.veraenderbar && erteilt.length > 0 && (
                <p className="text-muted-foreground text-sm">Wird die Rechnung geändert, braucht es eine neue Freigabe.</p>
            )}
        </section>
    );
}

export default function RechnungFormular({ rechnung, konten, pflichtKonten, kostenstellen, heute, kassen, waehrungen, letzterKurs }: Props) {
    const darf = usePage<SharedData>().props.auth.darf?.bearbeiten;
    const bearbeitbar = Boolean(darf) && (rechnung === null || rechnung.veraenderbar);
    const titel = rechnung ? `Rechnung von ${rechnung.lieferant}` : 'Rechnung erfassen';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Buchhaltung', href: '/buchhaltung' },
        { title: 'Rechnungen', href: '/buchhaltung/rechnungen' },
        { title: rechnung ? rechnung.lieferant : 'Neu', href: '#' },
    ];
    const { data, setData, post, transform, processing, errors } = useForm({
        lieferant: rechnung?.lieferant ?? '',
        iban: rechnung?.iban ?? '',
        referenz: rechnung?.referenz ?? '',
        mitteilung: rechnung?.mitteilung ?? '',
        strasse: rechnung?.strasse ?? '',
        hausnummer: rechnung?.hausnummer ?? '',
        plz: rechnung?.plz ?? '',
        ort: rechnung?.ort ?? '',
        land: rechnung?.land ?? '',
        betrag: rechnung?.betrag ?? '',
        waehrung: rechnung?.waehrung ?? waehrung(),
        kurs: rechnung?.kurs ?? '',
        rechnungsdatum: rechnung?.rechnungsdatum ?? heute,
        faellig_am: rechnung?.faellig_am ?? '',
        text: rechnung?.text ?? '',
        konto: rechnung?.konto ?? '',
        kostenstelle: rechnung?.kostenstelle ?? '',
        belege: [] as File[],
        positionen_konten: (rechnung?.positionen ?? []).map((p) => (p.konto_id ? String(p.konto_id) : '')),
    });
    const [qrStatus, setQrStatus] = useState('');
    // Open by the person's choice, not by the field content: clearing the IBAN to retype it must not fold the section away.
    const [zahlungOffen, setZahlungOffen] = useState(rechnung === null || Boolean(rechnung.iban));
    const belegFehler = Object.entries(errors).find(([k]) => k.startsWith('belege'))?.[1];
    const kostenstellePflicht = pflichtKonten.includes(data.konto);
    // A foreign-currency invoice is booked at the rate entered; the preview shows that book value.
    const fremd = data.waehrung !== waehrung();
    const fremdRappen = liesBetrag(data.betrag);
    const kurs = Number(data.kurs.replace(',', '.'));
    const buchwert = fremd && fremdRappen !== null && kurs > 0 ? Math.round(fremdRappen * kurs) / 100 : null;

    // Reads the QR code of the first chosen file and fills in what it finds; nothing is sent until saved.
    const waehleBelege = async (dateien: File[]) => {
        setData('belege', dateien);
        if (!dateien[0] || rechnung) return;
        setQrStatus('QR-Code wird gesucht …');
        try {
            const text = await qrLesen(dateien[0]);
            if (!text) {
                setQrStatus('Kein QR-Code gefunden. Bitte die Angaben von Hand eintragen.');
                return;
            }
            const antwort = await fetch('/buchhaltung/rechnungen/qr', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
                body: JSON.stringify({ text }),
            });
            const qr: QrAntwort = await antwort.json();
            if (!antwort.ok) {
                setQrStatus(qr.fehler ?? 'Der QR-Code liess sich nicht lesen.');
                return;
            }
            setZahlungOffen(true);
            setData((d) => ({
                ...d,
                belege: dateien,
                lieferant: qr.lieferant || d.lieferant,
                iban: qr.iban,
                betrag: qr.betrag ?? d.betrag,
                waehrung: qr.waehrung,
                kurs: qr.waehrung === waehrung() ? '' : d.kurs || letzterKurs,
                referenz: qr.referenz ?? '',
                mitteilung: qr.mitteilung ?? '',
                ...qr.adresse,
                text: d.text || qr.vorschlag?.text || qr.mitteilung || '',
                konto: d.konto || qr.vorschlag?.konto || '',
                kostenstelle: d.kostenstelle || qr.vorschlag?.kostenstelle || '',
            }));
            setQrStatus(
                qr.vorschlag
                    ? 'QR-Code gelesen. Kategorie wie bei der letzten Rechnung vorgeschlagen, bitte prüfen.'
                    : 'QR-Code gelesen. Bitte Kategorie und Fälligkeit ergänzen.',
            );
        } catch {
            setQrStatus('Die Datei liess sich nicht lesen. Bitte die Angaben von Hand eintragen.');
        }
    };

    const absenden = (e: FormEvent) => {
        e.preventDefault();
        if (rechnung) {
            transform((d) => ({ ...d, _method: 'put' }));
            post(`/buchhaltung/rechnungen/${rechnung.id}`, { forceFormData: true, preserveScroll: true, onSuccess: () => setData('belege', []) });
        } else {
            post('/buchhaltung/rechnungen');
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    {rechnung && (
                        <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm">
                            <Badge variant={rechnung.status === 'offen' ? 'default' : 'secondary'}>
                                <Statusfigur figur={figurFuerRechnung(rechnung.status)} />
                                {rechnung.statusText}
                            </Badge>
                            {rechnung.buchung && (
                                <Link href={`/buchhaltung/buchungen/${rechnung.buchung.id}`} className="underline underline-offset-4">
                                    Buchung {rechnung.buchung.nummer}
                                </Link>
                            )}
                        </p>
                    )}
                </div>
                <Meldung />
                <FehlerUebersicht fehler={errors} />

                {rechnung && rechnung.status === 'eingereicht' && (
                    <p className="bg-card border-l-primary border-l-2 p-3 text-sm">
                        Eingereicht über den Spesenlink. Prüfe Quittungen und Beträge, wähle eine Kategorie und speichere: Dann ist die Abrechnung
                        gebucht und kann freigegeben werden.
                    </p>
                )}

                {rechnung?.positionen && rechnung.positionen.length > 0 && (
                    <section className="grid gap-2" aria-labelledby="positionen-titel">
                        <h2 id="positionen-titel" className="titel-abschnitt">
                            Positionen
                        </h2>
                        <ul id="positionen_konten" className="bg-card divide-y border text-sm">
                            {rechnung.positionen.map((p, i) => (
                                <li key={i} className="grid gap-2 p-3">
                                    <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                                        <span>
                                            <span className="text-muted-foreground tabular-nums">{datum(p.datum)}</span> {p.text}
                                        </span>
                                        <span className="tabular-nums">
                                            {waehrung()} {betrag(p.betrag_rappen / 100)}
                                        </span>
                                    </span>
                                    {bearbeitbar && rechnung.positionen!.length > 1 && (
                                        <Auswahl
                                            id={`position-konto-${i}`}
                                            label="Kategorie"
                                            optionen={konten}
                                            leer="Wie die ganze Abrechnung"
                                            wert={data.positionen_konten[i] ?? ''}
                                            setze={(w) =>
                                                setData(
                                                    'positionen_konten',
                                                    data.positionen_konten.map((k, j) => (j === i ? w : k)),
                                                )
                                            }
                                            fehler={(errors as Record<string, string>)[`positionen_konten.${i}`]}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {rechnung && !['storniert', 'eingereicht'].includes(rechnung.status) && (
                    <Freigabe rechnung={rechnung} bearbeiten={Boolean(darf)} kassen={kassen} heute={heute} />
                )}

                {rechnung && rechnung.belege.length > 0 && (
                    <section className="grid gap-2" aria-labelledby="belege-titel">
                        <h2 id="belege-titel" className="titel-abschnitt">
                            Belege
                        </h2>
                        <ul className="grid gap-2">
                            {rechnung.belege.map((b) => {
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
                                            {bearbeitbar && b.entfernbar && (
                                                <span className="justify-self-start">
                                                    <EntfernenKnopf was={b.dateiname} url={`/buchhaltung/belege/${b.id}`} />
                                                </span>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}

                <form onSubmit={absenden} className="grid gap-4">
                    <fieldset disabled={!bearbeitbar} className="grid gap-4">
                        {bearbeitbar && (
                            <div className="grid gap-2">
                                <Belegfeld
                                    id="belege"
                                    label={rechnung ? 'Weiteren Beleg anhängen' : 'Rechnung (PDF oder Foto)'}
                                    dateien={data.belege}
                                    setze={waehleBelege}
                                    fehler={belegFehler}
                                    hinweis={
                                        rechnung
                                            ? 'PDF oder Foto, bis 10 MB pro Datei.'
                                            : 'Bei einer QR-Rechnung füllt die App die Angaben aus dem QR-Code aus.'
                                    }
                                />
                                <p role="status" aria-live="polite" className="text-sm">
                                    {qrStatus}
                                </p>
                            </div>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Textfeld
                                id="lieferant"
                                label="Rechnungssteller"
                                pflicht
                                wert={data.lieferant}
                                setze={(w) => setData('lieferant', w)}
                                fehler={errors.lieferant}
                            />
                            <Textfeld
                                id="betrag"
                                label={`Betrag (${data.waehrung})`}
                                pflicht
                                inputMode="decimal"
                                wert={data.betrag}
                                setze={(w) => setData('betrag', w)}
                                fehler={errors.betrag}
                            />
                            {waehrungen.length > 1 && (
                                <Auswahl
                                    id="waehrung"
                                    label="Währung"
                                    optionen={Object.fromEntries(waehrungen.map((w) => [w, w]))}
                                    wert={data.waehrung}
                                    setze={(w) => setData((d) => ({ ...d, waehrung: w, kurs: w === waehrung() ? '' : d.kurs || letzterKurs }))}
                                    fehler={errors.waehrung}
                                />
                            )}
                            {fremd && (
                                <Textfeld
                                    id="kurs"
                                    label={`Kurs (${waehrung()} je ${data.waehrung})`}
                                    pflicht
                                    inputMode="decimal"
                                    wert={data.kurs}
                                    setze={(w) => setData('kurs', w)}
                                    fehler={errors.kurs}
                                    hinweis={
                                        buchwert !== null
                                            ? `Gebucht als ${waehrung()} ${betrag(buchwert)}. Was die Bank am Ende belastet, gleicht die App als Kursdifferenz aus.`
                                            : 'Kurs des Tages, z.B. aus dem E-Banking.'
                                    }
                                />
                            )}
                            <Textfeld
                                id="rechnungsdatum"
                                label="Rechnungsdatum"
                                typ="date"
                                pflicht
                                wert={data.rechnungsdatum}
                                setze={(w) => setData('rechnungsdatum', w)}
                                fehler={errors.rechnungsdatum}
                            />
                            <Textfeld
                                id="faellig_am"
                                label="Zahlbar bis"
                                typ="date"
                                wert={data.faellig_am}
                                setze={(w) => setData('faellig_am', w)}
                                fehler={errors.faellig_am}
                                hinweis="Leer: 30 Tage nach Rechnungsdatum."
                            />
                        </div>
                        <Textfeld
                            id="text"
                            label="Wofür"
                            pflicht
                            wert={data.text}
                            setze={(w) => setData('text', w)}
                            fehler={errors.text}
                            hinweis="z.B. Saalmiete Jahreskonzert"
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Auswahl
                                id="konto"
                                label="Kategorie"
                                pflicht
                                optionen={konten}
                                leer="Bitte wählen"
                                wert={data.konto}
                                setze={(w) => setData('konto', w)}
                                fehler={errors.konto}
                            />
                            {Object.keys(kostenstellen).length > 0 && (
                                <Auswahl
                                    id="kostenstelle"
                                    label="Kostenstelle"
                                    optionen={kostenstellen}
                                    leer={kostenstellePflicht ? 'Bitte wählen' : 'Keine'}
                                    pflicht={kostenstellePflicht}
                                    wert={data.kostenstelle}
                                    setze={(w) => setData('kostenstelle', w)}
                                    fehler={errors.kostenstelle}
                                />
                            )}
                        </div>
                        <details
                            className="text-sm"
                            open={zahlungOffen || Boolean(errors.iban || errors.referenz || errors.ort || errors.land)}
                            onToggle={(e) => setZahlungOffen(e.currentTarget.open)}
                        >
                            <summary className="cursor-pointer py-1 font-medium">Zahlungsangaben</summary>
                            <div className="mt-3 grid gap-4 sm:grid-cols-2">
                                <Textfeld
                                    id="iban"
                                    hinweis="Ohne IBAN kommt die Rechnung nicht in die Zahlungsdatei."
                                    label="IBAN"
                                    wert={data.iban}
                                    setze={(w) => setData('iban', w)}
                                    fehler={errors.iban}
                                    autoComplete="off"
                                />
                                <Textfeld
                                    id="referenz"
                                    label="Referenz"
                                    wert={data.referenz}
                                    setze={(w) => setData('referenz', w)}
                                    fehler={errors.referenz}
                                />
                                <Textfeld
                                    id="mitteilung"
                                    label="Mitteilung"
                                    className="col-span-full"
                                    wert={data.mitteilung}
                                    setze={(w) => setData('mitteilung', w)}
                                    fehler={errors.mitteilung}
                                />
                            </div>
                            <fieldset className="mt-4 grid gap-4">
                                <legend className="mb-1.5 text-sm font-medium">Adresse des Rechnungsstellers</legend>
                                <div className="grid grid-cols-[minmax(0,1fr)_5rem] gap-4">
                                    <Textfeld
                                        id="strasse"
                                        label="Strasse"
                                        wert={data.strasse}
                                        setze={(w) => setData('strasse', w)}
                                        fehler={errors.strasse}
                                    />
                                    <Textfeld
                                        id="hausnummer"
                                        label="Nr."
                                        wert={data.hausnummer}
                                        setze={(w) => setData('hausnummer', w)}
                                        fehler={errors.hausnummer}
                                    />
                                </div>
                                <div className="grid grid-cols-[5rem_minmax(0,1fr)_4rem] gap-4">
                                    <Textfeld id="plz" label="PLZ" wert={data.plz} setze={(w) => setData('plz', w)} fehler={errors.plz} />
                                    <Textfeld id="ort" label="Ort" wert={data.ort} setze={(w) => setData('ort', w)} fehler={errors.ort} />
                                    <Textfeld
                                        id="land"
                                        label="Land"
                                        wert={data.land}
                                        setze={(w) => setData('land', w.toUpperCase().slice(0, 2))}
                                        fehler={errors.land}
                                        hinweis="z.B. CH"
                                    />
                                </div>
                            </fieldset>
                        </details>
                    </fieldset>
                    <div className="flex flex-wrap gap-2">
                        {bearbeitbar && (
                            <Button type="submit" disabled={processing}>
                                {rechnung ? (rechnung.status === 'eingereicht' ? 'Prüfen und buchen' : 'Speichern') : 'Erfassen und buchen'}
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/buchhaltung/rechnungen">{bearbeitbar ? 'Abbrechen' : 'Zur Übersicht'}</Link>
                        </Button>
                    </div>
                </form>

                {rechnung && darf && rechnung.stornierbar && (
                    <section aria-labelledby="storno-titel" className="mt-10 border-t pt-6">
                        <h2 id="storno-titel" className="titel-gruppe">
                            Rechnung stornieren
                        </h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Falls die Rechnung nicht bezahlt wird, etwa weil sie doppelt erfasst ist. Die Buchung wird mit einem Storno aufgehoben.
                        </p>
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="outline" className="mt-3">
                                    Rechnung stornieren…
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Rechnung von {rechnung.lieferant} stornieren?</DialogTitle>
                                    <DialogDescription>Sie bleibt mit ihren Belegen sichtbar, wird aber nicht mehr bezahlt.</DialogDescription>
                                </DialogHeader>
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button variant="outline">Abbrechen</Button>
                                    </DialogClose>
                                    <Button onClick={() => router.post(`/buchhaltung/rechnungen/${rechnung.id}/storno`)}>Stornieren</Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
