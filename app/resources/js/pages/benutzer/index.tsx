import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Auswahl, Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Statusfigur } from '@/components/bausteine/statusfigur';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Benutzer = { id: number; name: string; email: string; rolle: string; stand: 'eingeladen' | 'aktiv' | 'gesperrt'; ich: boolean };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Benutzer', href: '/benutzer' }];

const ROLLEN_TEXT: Record<string, string> = {
    administration: 'Alles, auch Benutzer, Organisation und Sicherungen.',
    kasse: 'Kontakte, Beiträge, Zahlungen, Buchhaltung und Versand bearbeiten.',
    lesen: 'Alles ansehen, nichts ändern.',
};

function Einladungslink({ link, fuer }: { link: string; fuer: string }) {
    const [kopiert, setKopiert] = useState(false);
    return (
        <section className="bg-card grid gap-3 border p-4" aria-labelledby="link-titel">
            <h2 id="link-titel" className="titel-gruppe">
                Link für {fuer}
            </h2>
            <p className="text-sm">
                Gib den Link persönlich weiter, etwa per Chat oder auf Papier. Er gilt sieben Tage und nur einmal: Damit wird das Passwort gesetzt.
            </p>
            <input aria-label="Link" readOnly value={link} onFocus={(e) => e.currentTarget.select()} className="feld font-mono md:text-xs" />
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <Button variant="outline" onClick={() => navigator.clipboard.writeText(link).then(() => setKopiert(true))} aria-describedby="kopiert">
                    Link kopieren
                </Button>
                <span id="kopiert" role="status" className="text-muted-foreground text-sm">
                    {kopiert ? 'Kopiert.' : ''}
                </span>
            </div>
        </section>
    );
}

function Zeile({ b, rollen }: { b: Benutzer; rollen: Record<string, string> }) {
    const leise = 'text-muted-foreground hover:text-foreground min-h-6 text-sm underline-offset-4 hover:underline';
    return (
        <li className="bg-card grid gap-3 border p-3 text-sm">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <div className="grid min-w-0 gap-0.5">
                    <span className="font-semibold">
                        {b.name}
                        {b.ich && <span className="text-muted-foreground font-normal"> (du)</span>}
                    </span>
                    <span className="text-muted-foreground break-all">{b.email}</span>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {b.stand !== 'aktiv' && (
                        <span className="inline-flex items-center gap-2 text-sm">
                            <Statusfigur figur={b.stand === 'gesperrt' ? 'gestrichen' : 'leer'} />
                            {b.stand}
                        </span>
                    )}
                    {b.ich && <Badge variant="secondary">{rollen[b.rolle]}</Badge>}
                </div>
            </div>
            {!b.ich && (
                <div className="flex flex-wrap items-end gap-x-4 gap-y-2">
                    <Auswahl
                        id={`rolle-${b.id}`}
                        label="Rolle"
                        wert={b.rolle}
                        setze={(w) => router.put(`/benutzer/${b.id}`, { rolle: w }, { preserveScroll: true })}
                        optionen={rollen}
                        className="w-48"
                    />
                    {b.stand === 'eingeladen' && (
                        <button type="button" className={leise} onClick={() => router.post(`/benutzer/${b.id}/link`, {}, { preserveScroll: true })}>
                            Neuer Einladungslink
                        </button>
                    )}
                    <button
                        type="button"
                        className={leise}
                        onClick={() =>
                            router.post(`/benutzer/${b.id}/${b.stand === 'gesperrt' ? 'entsperren' : 'sperren'}`, {}, { preserveScroll: true })
                        }
                    >
                        {b.stand === 'gesperrt' ? 'Entsperren' : 'Sperren'}
                    </button>
                </div>
            )}
        </li>
    );
}

export default function BenutzerSeite({
    benutzer,
    rollen,
    link,
    linkFuer,
}: {
    benutzer: Benutzer[];
    rollen: Record<string, string>;
    link: string | null;
    linkFuer: string | null;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '', rolle: 'kasse' });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/benutzer', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Benutzer" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1 border-b pb-3">
                    <h1 className="titel-seite">Benutzer</h1>
                    <p className="text-muted-foreground text-sm">
                        Wer mit dem CRM arbeitet und was die Person darf. Den Lesezugang für die Revisionsstelle findest du unter{' '}
                        <Link href="/revisionszugang" className="underline underline-offset-4">
                            Revisionszugang
                        </Link>
                        .
                    </p>
                </div>
                <Meldung />
                <FehlerUebersicht fehler={errors} />
                {link && linkFuer && <Einladungslink link={link} fuer={linkFuer} />}

                <ul className="grid gap-2" aria-label="Benutzer">
                    {benutzer.map((b) => (
                        <Zeile key={b.id} b={b} rollen={rollen} />
                    ))}
                </ul>

                <form onSubmit={absenden} className="bg-card grid gap-4 border p-4" aria-labelledby="neu-titel">
                    <h2 id="neu-titel" className="titel-gruppe">
                        Zugang erstellen
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Textfeld id="name" label="Name" pflicht wert={data.name} setze={(w) => setData('name', w)} fehler={errors.name} />
                        <Textfeld
                            id="email"
                            label="E-Mail"
                            typ="email"
                            pflicht
                            autoComplete="off"
                            wert={data.email}
                            setze={(w) => setData('email', w)}
                            fehler={errors.email}
                        />
                    </div>
                    <Auswahl
                        id="rolle"
                        label="Rolle"
                        pflicht
                        wert={data.rolle}
                        setze={(w) => setData('rolle', w)}
                        optionen={rollen}
                        fehler={errors.rolle}
                        hinweis={ROLLEN_TEXT[data.rolle]}
                        className="sm:w-1/2"
                    />
                    <div>
                        <Button type="submit" disabled={processing}>
                            Zugang erstellen
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
