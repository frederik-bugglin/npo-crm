import { Textfeld } from '@/components/bausteine/felder';
import { Meldung } from '@/components/bausteine/meldung';
import { type Figur, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Zugang = { id: number; name: string; email: string; gueltigBis: string | null; status: 'eingeladen' | 'aktiv' | 'beendet' };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Buchhaltung', href: '/buchhaltung' },
    { title: 'Revisionszugang', href: '/revisionszugang' },
];

const statusText = { eingeladen: 'eingeladen', aktiv: 'aktiv', beendet: 'beendet' };
const statusFigur: Record<Zugang['status'], Figur> = { eingeladen: 'leer', aktiv: 'voll', beendet: 'gestrichen' };

function Einladungslink({ link }: { link: string }) {
    const [kopiert, setKopiert] = useState(false);

    return (
        <section className="bg-card grid gap-2 border p-4" aria-labelledby="link-titel">
            <h2 id="link-titel" className="titel-gruppe">
                Persönlicher Link
            </h2>
            <p className="text-sm">
                Gib den Link persönlich weiter, etwa per E-Mail an die Revisionsstelle. Er gilt 14 Tage, höchstens bis zum Ende des Zugangs, und nur
                einmal: Damit wird das Passwort gesetzt.
            </p>
            <input aria-label="Link" readOnly value={link} onFocus={(e) => e.currentTarget.select()} className="feld font-mono md:text-xs" />
            <div>
                <Button variant="outline" onClick={() => navigator.clipboard.writeText(link).then(() => setKopiert(true))} aria-describedby="kopiert">
                    Link kopieren
                </Button>
                <span id="kopiert" role="status" className="text-muted-foreground ml-3 text-sm">
                    {kopiert ? 'Kopiert.' : ''}
                </span>
            </div>
        </section>
    );
}

export default function Revision({ zugaenge, vorschlag, link }: { zugaenge: Zugang[]; vorschlag: string; link?: string | null }) {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '', gueltig_bis: vorschlag });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Revisionszugang" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-2">
                    <h1 className="titel-seite">Revisionszugang</h1>
                    <p className="text-muted-foreground text-sm">
                        Die Revisionsstelle sieht Buchungen, Konten, Kostenstellen und die Jahresrechnung und kann sie herunterladen. Kontakte,
                        Spenden und Einstellungen sieht sie nicht. Am Tag nach dem Enddatum ist der Zugang zu.
                    </p>
                </div>
                <Meldung />
                {link && <Einladungslink link={link} />}

                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        post('/revisionszugang', { preserveScroll: true, onSuccess: () => reset('name', 'email') });
                    }}
                >
                    <h2 className="titel-abschnitt">Neuer Zugang</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Textfeld
                            id="name"
                            label="Name"
                            pflicht
                            wert={data.name}
                            setze={(w) => setData('name', w)}
                            fehler={errors.name}
                            autoComplete="off"
                        />
                        <Textfeld
                            id="email"
                            label="E-Mail"
                            typ="email"
                            pflicht
                            wert={data.email}
                            setze={(w) => setData('email', w)}
                            fehler={errors.email}
                            autoComplete="off"
                            inputMode="email"
                        />
                        <Textfeld
                            id="gueltig_bis"
                            label="Gültig bis"
                            typ="date"
                            pflicht
                            wert={data.gueltig_bis}
                            setze={(w) => setData('gueltig_bis', w)}
                            fehler={errors.gueltig_bis}
                            hinweis="Letzter Tag mit Zugang, höchstens ein Jahr."
                        />
                    </div>
                    <div>
                        <Button type="submit" disabled={processing}>
                            Zugang erstellen
                        </Button>
                    </div>
                </form>

                <section className="grid gap-2" aria-labelledby="zugaenge">
                    <h2 id="zugaenge" className="titel-abschnitt">
                        Zugänge
                    </h2>
                    {zugaenge.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Noch kein Revisionszugang.</p>
                    ) : (
                        <ul className="grid gap-2">
                            {zugaenge.map((z) => (
                                <li key={z.id} className="bg-card grid gap-2 border p-3 text-sm">
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span className="font-semibold">{z.name}</span>
                                        <span className="inline-flex items-center gap-2">
                                            <Statusfigur figur={statusFigur[z.status]} />
                                            {statusText[z.status]}
                                        </span>
                                    </div>
                                    <span className="text-muted-foreground break-all">{z.email}</span>
                                    <span className="tabular-nums">
                                        {z.status === 'beendet' ? 'Beendet, letzter Tag ' : 'Gültig bis '}
                                        {z.gueltigBis}
                                    </span>
                                    {z.status !== 'beendet' && (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(`/revisionszugang/${z.id}/link`, {}, { preserveScroll: true })}
                                            >
                                                Neuer Link
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => router.post(`/revisionszugang/${z.id}/beenden`, {}, { preserveScroll: true })}
                                            >
                                                Zugang beenden
                                            </Button>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
