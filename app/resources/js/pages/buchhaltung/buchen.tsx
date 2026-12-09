import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Belegfeld, Textfeld } from '@/components/bausteine/felder';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { waehrung } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Liste = Record<string, string>;
type Props = {
    arten: Liste;
    geld: Liste;
    ertrag: Liste;
    aufwand: Liste;
    alle: Liste;
    bank: string;
    heute: string;
    kostenstellen: Liste;
    pflichtKonten: string[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Journal', href: '/buchhaltung/journal' },
    { title: 'Neue Buchung', href: '/buchhaltung/buchen' },
];

export default function Buchen({ arten, geld, ertrag, aufwand, alle, bank, heute, kostenstellen, pflichtKonten }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        art: 'ausgabe',
        datum: heute,
        text: '',
        betrag: '',
        soll: '',
        haben: bank,
        kostenstelle: '',
        belege: [] as File[],
    });
    const belegFehler = Object.entries(errors).find(([k]) => k.startsWith('belege'))?.[1];

    // Each kind fixes which side the money account is on: income comes in (debit), expenses go out (credit).
    const felder: Record<string, { soll: [string, Liste]; haben: [string, Liste] }> = {
        einnahme: { soll: ['Eingegangen auf', geld], haben: ['Kategorie', ertrag] },
        ausgabe: { soll: ['Kategorie', aufwand], haben: ['Bezahlt von', geld] },
        umbuchung: { soll: ['Nach', geld], haben: ['Von', geld] },
        soll_haben: { soll: ['Soll', alle], haben: ['Haben', alle] },
    };
    const f = felder[data.art];
    // Only offered once the organisation has cost centres, and never for transfers between money accounts.
    const mitKostenstelle = Object.keys(kostenstellen).length > 0 && data.art !== 'umbuchung';
    const kostenstellePflicht = pflichtKonten.includes(data.soll) || pflichtKonten.includes(data.haben);

    const waehleArt = (art: string) => {
        const geldseite = art === 'einnahme' ? { soll: bank, haben: '' } : art === 'ausgabe' ? { soll: '', haben: bank } : { soll: '', haben: '' };
        setData({ ...data, art, ...geldseite, kostenstelle: art === 'umbuchung' ? '' : data.kostenstelle });
    };
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/buchhaltung/buchungen');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Neue Buchung" />
            <div className="flex max-w-xl flex-col gap-4 p-4">
                <h1 className="titel-seite">Neue Buchung</h1>
                <FehlerUebersicht fehler={errors} />
                <form onSubmit={absenden} noValidate className="grid gap-4">
                    <fieldset className="grid gap-2">
                        <legend className="mb-1.5 text-xs font-semibold tracking-wide uppercase">Art</legend>
                        <div className="flex flex-wrap gap-2">
                            {Object.entries(arten).map(([art, name]) => (
                                <label
                                    key={art}
                                    className={cn(
                                        'focus-within:ring-ring cursor-pointer rounded-none border px-3 py-1 text-sm focus-within:ring-2',
                                        data.art === art ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="art"
                                        value={art}
                                        checked={data.art === art}
                                        onChange={() => waehleArt(art)}
                                        className="sr-only"
                                    />
                                    {name}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Textfeld
                            id="datum"
                            label="Datum"
                            typ="date"
                            wert={data.datum}
                            setze={(w) => setData('datum', w)}
                            fehler={errors.datum}
                            pflicht
                        />
                        <Textfeld
                            id="betrag"
                            label={`Betrag (${waehrung()})`}
                            wert={data.betrag}
                            setze={(w) => setData('betrag', w)}
                            fehler={errors.betrag}
                            inputMode="decimal"
                            pflicht
                        />
                    </div>
                    <Textfeld
                        id="text"
                        label="Buchungstext"
                        wert={data.text}
                        setze={(w) => setData('text', w)}
                        fehler={errors.text}
                        pflicht
                        hinweis="z.B. Miete Vereinslokal Januar"
                    />
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Auswahl
                            id="soll"
                            label={f.soll[0]}
                            optionen={f.soll[1]}
                            leer="Bitte wählen"
                            wert={data.soll}
                            setze={(w) => setData('soll', w)}
                            fehler={errors.soll}
                            pflicht
                        />
                        <Auswahl
                            id="haben"
                            label={f.haben[0]}
                            optionen={f.haben[1]}
                            leer="Bitte wählen"
                            wert={data.haben}
                            setze={(w) => setData('haben', w)}
                            fehler={errors.haben}
                            pflicht
                        />
                    </div>
                    {mitKostenstelle && (
                        <Auswahl
                            id="kostenstelle"
                            label="Kostenstelle"
                            optionen={kostenstellen}
                            leer={kostenstellePflicht ? 'Bitte wählen' : 'Keine'}
                            wert={data.kostenstelle}
                            setze={(w) => setData('kostenstelle', w)}
                            fehler={errors.kostenstelle}
                            pflicht={kostenstellePflicht}
                            hinweis={
                                kostenstellePflicht ? 'Dieses Konto verlangt eine Kostenstelle.' : 'Freiwillig: Projekt, Bereich, Anlass oder Fonds.'
                            }
                        />
                    )}
                    <Belegfeld
                        id="belege"
                        label="Beleg"
                        dateien={data.belege}
                        setze={(w) => setData('belege', w)}
                        fehler={belegFehler}
                        hinweis="Freiwillig: PDF oder Foto, bis 10 MB pro Datei."
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            Buchen
                        </Button>
                        <Button asChild variant="outline">
                            <Link href="/buchhaltung/journal">Abbrechen</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
