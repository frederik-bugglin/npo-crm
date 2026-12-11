import { Meldung } from '@/components/bausteine/meldung';
import { figurFuerSendung, Statusfigur } from '@/components/bausteine/statusfigur';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ReactNode } from 'react';

type Props = {
    sendung: {
        id: number;
        art: string;
        kanal: 'email' | 'post';
        status: string;
        status_text: string;
        email: string | null;
        versuche: number;
        fehler: string | null;
        erstellt: string;
        gesendet_am: string | null;
        kontakt: { id: number; name: string };
        beleg: string;
    };
};

function Zeile({ titel, children }: { titel: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5 sm:grid-cols-[10rem_1fr] sm:gap-4">
            <dt className="text-muted-foreground text-sm">{titel}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

export default function SendungDetail({ sendung: s }: Props) {
    const titel = `${s.art} an ${s.kontakt.name}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Versand', href: '/versand' },
        { title: titel, href: '#' },
    ];
    const aktion = (pfad: string) => router.post(`/versand/${s.id}/${pfad}`, {}, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{titel}</h1>
                    <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm">
                        <Statusfigur
                            figur={figurFuerSendung(s.status)}
                            className={s.status === 'fehler' || s.status === 'ruecklaeufer' ? 'text-destructive' : 'text-foreground'}
                        />
                        {s.status_text}
                    </p>
                </div>
                <Meldung />
                <dl className="grid gap-3 rounded-lg border p-4">
                    <Zeile titel="Empfänger">
                        <Link href={`/kontakte/${s.kontakt.id}/edit`} className="underline">
                            {s.kontakt.name}
                        </Link>
                    </Zeile>
                    <Zeile titel="Weg">{s.kanal === 'email' ? `E-Mail an ${s.email}` : 'Post'}</Zeile>
                    <Zeile titel="Vorbereitet">{datum(s.erstellt)}</Zeile>
                    {s.gesendet_am && (
                        <Zeile titel={s.kanal === 'email' ? 'Gesendet' : 'Gedruckt'}>
                            {s.gesendet_am.split(' ').map((t, i) => (i === 0 ? datum(t) : ` ${t}`))}
                        </Zeile>
                    )}
                    {s.fehler && <Zeile titel="Meldung">{s.fehler}</Zeile>}
                    <Zeile titel="Beleg">
                        <Link href={s.beleg} className="underline">
                            Ansehen
                        </Link>
                    </Zeile>
                </dl>
                <div>
                    <Button variant="outline" asChild>
                        <a href={`/versand/${s.id}/pdf`} target="_blank" rel="noopener">
                            Brief als PDF
                        </a>
                    </Button>
                </div>

                {s.status === 'fehler' && (
                    <section aria-labelledby="fehler" className="grid gap-2 border-t pt-4">
                        <h2 id="fehler" className="titel-abschnitt">
                            E-Mail fehlgeschlagen
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Nach {s.versuche} Versuchen. Prüfe die E-Mail-Adresse im Kontakt oder schicke den Brief per Post.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={() => aktion('erneut')}>
                                Erneut versuchen
                            </Button>
                            <Button variant="outline" onClick={() => aktion('post')}>
                                Per Post schicken
                            </Button>
                        </div>
                    </section>
                )}

                {s.kanal === 'email' && s.status === 'gesendet' && (
                    <section aria-labelledby="rueck" className="grid gap-2 border-t pt-4">
                        <h2 id="rueck" className="titel-abschnitt">
                            Unzustellbar?
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Kam die E-Mail als unzustellbar zurück, markiere die Adresse. Der Brief kommt dann in den nächsten Druck.
                        </p>
                        <div>
                            <Button variant="outline" onClick={() => aktion('ruecklaeufer')}>
                                Als unzustellbar erfassen
                            </Button>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
