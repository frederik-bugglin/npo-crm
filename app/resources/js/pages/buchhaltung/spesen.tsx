import { FehlerUebersicht } from '@/components/bausteine/fehler-uebersicht';
import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Zugang = { id: number; name: string; aktiv: boolean; offen: number; link: string | null };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Spesen', href: '/buchhaltung/spesen' },
];

function Eintrag({ z }: { z: Zugang }) {
    const [kopiert, setKopiert] = useState(false);
    const kopiertId = `kopiert-${z.id}`;

    return (
        <li className="bg-card grid gap-3 border p-3 text-sm">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="font-semibold">{z.name}</span>
                {!z.aktiv && <Badge variant="secondary">gesperrt</Badge>}
                {z.offen > 0 && (
                    <Link href="/buchhaltung/rechnungen" className="underline underline-offset-4">
                        {z.offen} zu prüfen
                    </Link>
                )}
            </div>
            {z.link && (
                <div className="grid gap-2">
                    <input
                        aria-label={`Link für ${z.name}`}
                        readOnly
                        value={z.link}
                        onFocus={(e) => e.currentTarget.select()}
                        className="feld font-mono md:text-xs"
                    />
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <Button
                            variant="outline"
                            onClick={() => navigator.clipboard.writeText(z.link ?? '').then(() => setKopiert(true))}
                            aria-describedby={kopiertId}
                        >
                            Link kopieren
                        </Button>
                        <span id={kopiertId} role="status" className="text-muted-foreground text-sm">
                            {kopiert ? 'Kopiert.' : ''}
                        </span>
                    </div>
                </div>
            )}
            {z.aktiv && <p className="text-muted-foreground text-sm">Ein neuer Link oder das Sperren macht den bisherigen Link sofort ungültig.</p>}
            <div className="flex flex-wrap gap-x-4 gap-y-1">
                <button
                    type="button"
                    className="text-muted-foreground hover:text-foreground min-h-6 underline-offset-4 hover:underline"
                    onClick={() => router.post(`/buchhaltung/spesen/${z.id}/link`, {}, { preserveScroll: true })}
                >
                    {z.aktiv ? 'Neuen Link erstellen' : 'Wieder öffnen mit neuem Link'}
                </button>
                {z.aktiv && (
                    <button
                        type="button"
                        className="text-muted-foreground hover:text-foreground min-h-6 underline-offset-4 hover:underline"
                        onClick={() => router.post(`/buchhaltung/spesen/${z.id}/beenden`, {}, { preserveScroll: true })}
                    >
                        Link sperren
                    </button>
                )}
            </div>
        </li>
    );
}

export default function Spesen({ zugaenge, zuPruefen }: { zugaenge: Zugang[]; zuPruefen: number }) {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', iban: '' });
    const absenden = (e: FormEvent) => {
        e.preventDefault();
        post('/buchhaltung/spesen', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Spesen" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1 border-b pb-3">
                    <h1 className="titel-seite">Spesen</h1>
                    <p className="text-muted-foreground text-sm">
                        Jede Person bekommt einen eigenen Link. Darüber reicht sie Quittungen ein, ohne Konto und Passwort. Eingereichte Spesen
                        erscheinen unter{' '}
                        <Link href="/buchhaltung/rechnungen" className="underline underline-offset-4">
                            Rechnungen
                        </Link>
                        {zuPruefen > 0 ? `, ${zuPruefen} warten auf die Prüfung.` : '.'}
                    </p>
                </div>
                <Meldung />
                <FehlerUebersicht fehler={errors} />

                <form onSubmit={absenden} className="bg-card grid gap-4 border p-4" aria-labelledby="neu-titel">
                    <h2 id="neu-titel" className="titel-gruppe">
                        Link für eine Person
                    </h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Textfeld id="name" label="Name" pflicht wert={data.name} setze={(w) => setData('name', w)} fehler={errors.name} />
                        <Textfeld
                            id="iban"
                            label="IBAN"
                            wert={data.iban}
                            setze={(w) => setData('iban', w)}
                            fehler={errors.iban}
                            hinweis="Freiwillig, die Person kann sie selbst eintragen."
                        />
                    </div>
                    <div>
                        <Button type="submit" disabled={processing}>
                            Link erstellen
                        </Button>
                    </div>
                </form>

                {zugaenge.length > 0 && (
                    <section className="grid gap-2" aria-labelledby="links-titel">
                        <h2 id="links-titel" className="titel-abschnitt">
                            Links
                        </h2>
                        <ul className="grid gap-2">
                            {zugaenge.map((z) => (
                                <Eintrag key={z.id} z={z} />
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
