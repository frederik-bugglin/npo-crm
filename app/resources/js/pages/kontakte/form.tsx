import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Loeschbereich } from '@/components/bausteine/loeschbereich';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent, ReactNode } from 'react';

type KontaktDaten = {
    id?: number;
    vorname: string;
    nachname: string;
    email: string;
    strasse: string;
    plz: string;
    ort: string;
    land: string;
    eintritt: string;
    mitgliedschaft: string;
    notiz: string;
};

type Props = {
    kontakt: Partial<Record<keyof KontaktDaten, string | number | null>>;
    laender: Record<string, string>;
    mitgliedschaften: Record<string, string>;
};

type Feld = keyof Omit<KontaktDaten, 'id'>;

const FELDNAMEN: Record<Feld, string> = {
    vorname: 'Vorname',
    nachname: 'Nachname',
    email: 'E-Mail',
    strasse: 'Strasse und Nr.',
    plz: 'PLZ',
    ort: 'Ort',
    land: 'Land',
    eintritt: 'Eintritt',
    mitgliedschaft: 'Mitgliedschaft',
    notiz: 'Notiz',
};

export default function KontaktFormular({ kontakt, laender, mitgliedschaften }: Props) {
    const neu = !kontakt.id;
    const darfBearbeiten = Boolean(usePage<SharedData>().props.auth.darf?.bearbeiten);
    const titel = neu ? 'Neuer Kontakt' : `${kontakt.vorname} ${kontakt.nachname} bearbeiten`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Kontakte', href: '/kontakte' },
        { title: neu ? 'Neu' : 'Bearbeiten', href: '#' },
    ];

    const { data, setData, post, put, processing, errors } = useForm<Omit<KontaktDaten, 'id'>>({
        vorname: String(kontakt.vorname ?? ''),
        nachname: String(kontakt.nachname ?? ''),
        email: String(kontakt.email ?? ''),
        strasse: String(kontakt.strasse ?? ''),
        plz: String(kontakt.plz ?? ''),
        ort: String(kontakt.ort ?? ''),
        land: String(kontakt.land ?? 'CH'),
        eintritt: String(kontakt.eintritt ?? ''),
        mitgliedschaft: String(kontakt.mitgliedschaft ?? 'keine'),
        notiz: String(kontakt.notiz ?? ''),
    });

    const absenden = (event: FormEvent) => {
        event.preventDefault();
        if (neu) post('/kontakte');
        else put(`/kontakte/${kontakt.id}`);
    };

    const fehlerAttribute = (feld: Feld) =>
        errors[feld] ? { 'aria-invalid': true as const, 'aria-describedby': `${feld}-fehler` } : { 'aria-invalid': false as const };

    const Textfeld = ({
        feld,
        typ = 'text',
        pflicht = false,
        autoComplete,
    }: {
        feld: Feld;
        typ?: string;
        pflicht?: boolean;
        autoComplete?: string;
    }) => (
        <div className="grid gap-1">
            <Label htmlFor={feld}>
                {FELDNAMEN[feld]}
                {pflicht && <span aria-hidden="true"> *</span>}
            </Label>
            <Input
                id={feld}
                name={feld}
                type={typ}
                value={data[feld]}
                onChange={(e) => setData(feld, e.target.value)}
                required={pflicht}
                autoComplete={autoComplete}
                {...fehlerAttribute(feld)}
            />
            <InputError id={`${feld}-fehler`} message={errors[feld]} />
        </div>
    );

    const Auswahl = ({ feld, optionen }: { feld: Feld; optionen: Record<string, string> }): ReactNode => (
        <div className="grid gap-1">
            <Label id={`${feld}-label`} htmlFor={feld}>
                {FELDNAMEN[feld]}
                <span aria-hidden="true"> *</span>
            </Label>
            <Select value={data[feld]} onValueChange={(wert) => setData(feld, wert)} required>
                <SelectTrigger id={feld} aria-labelledby={`${feld}-label`} {...fehlerAttribute(feld)}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {Object.entries(optionen).map(([wert, text]) => (
                        <SelectItem key={wert} value={wert}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError id={`${feld}-fehler`} message={errors[feld]} />
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">{titel}</h1>

                <FehlerUebersicht fehler={errors} />

                <p className="text-muted-foreground text-sm">Mit * markierte Felder sind Pflichtfelder.</p>

                <form onSubmit={absenden} noValidate className="grid gap-4 sm:grid-cols-2">
                    {/* Read-only role: same form, fields locked. */}
                    <fieldset disabled={!darfBearbeiten} className="contents">
                        {Textfeld({ feld: 'vorname', pflicht: true, autoComplete: 'given-name' })}
                        {Textfeld({ feld: 'nachname', pflicht: true, autoComplete: 'family-name' })}
                        {Textfeld({ feld: 'email', typ: 'email', autoComplete: 'email' })}
                        {Textfeld({ feld: 'strasse', autoComplete: 'street-address' })}
                        {Textfeld({ feld: 'plz', autoComplete: 'postal-code' })}
                        {Textfeld({ feld: 'ort', autoComplete: 'address-level2' })}
                        {Auswahl({ feld: 'land', optionen: laender })}
                        {Textfeld({ feld: 'eintritt', typ: 'date' })}
                        {Auswahl({ feld: 'mitgliedschaft', optionen: mitgliedschaften })}

                        <div className="grid gap-1 sm:col-span-2">
                            <Label htmlFor="notiz">Notiz</Label>
                            <textarea
                                id="notiz"
                                name="notiz"
                                rows={4}
                                value={data.notiz}
                                onChange={(e) => setData('notiz', e.target.value)}
                                className="border-input bg-background focus-visible:ring-ring rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-hidden"
                                {...fehlerAttribute('notiz')}
                            />
                            <InputError id="notiz-fehler" message={errors.notiz} />
                        </div>
                    </fieldset>
                    <div className="flex gap-2 sm:col-span-2">
                        {darfBearbeiten && (
                            <Button type="submit" disabled={processing}>
                                Speichern
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/kontakte">{darfBearbeiten ? 'Abbrechen' : 'Zurück zur Liste'}</Link>
                        </Button>
                    </div>
                </form>

                {!neu && darfBearbeiten && (
                    <Loeschbereich art="Kontakt" bezeichnung={`${kontakt.vorname} ${kontakt.nachname}`} url={`/kontakte/${kontakt.id}`} />
                )}
            </div>
        </AppLayout>
    );
}
