import { Meldung } from '@/components/bausteine/meldung';
import { PdfTeile } from '@/components/bausteine/pdf-teile';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

type Liste = { schluessel: string; name: string; href: string; anzahl: number; etiketten: number };

type Props = { listen: Liste[]; etikettenProTeil: number };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Kontakte', href: '/kontakte' },
    { title: 'Adresslisten', href: '/adresslisten' },
];

/** Members and every category as a ready list: open it, export it, write to it. */
export default function Adresslisten({ listen, etikettenProTeil }: Props) {
    const darf = usePage<SharedData>().props.auth.darf;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Adresslisten" />
            <div className="seite gap-abstand-m flex flex-col">
                <div className="grid gap-1">
                    <h1 className="titel-seite">Adresslisten</h1>
                    <p className="text-muted-foreground text-sm">
                        Jede Kategorie ist eine Liste. Wer dazugehört, legst du beim Kontakt fest
                        {darf?.verwalten && (
                            <>
                                , neue Kategorien unter{' '}
                                <Link href="/stammdaten" className="underline">
                                    Stammdaten
                                </Link>
                            </>
                        )}
                        .
                    </p>
                </div>
                <Meldung />
                <ul className="grid border-t">
                    {listen.map((l) => {
                        const parameter = `liste=${encodeURIComponent(l.schluessel)}`;
                        return (
                            <li
                                key={l.schluessel}
                                className="grid gap-2 border-b py-4 @xl:grid-cols-[minmax(0,1fr)_auto] @xl:items-baseline @xl:gap-6"
                            >
                                <div className="flex min-w-0 items-baseline gap-3">
                                    <h2 className="titel-gruppe min-w-0 [overflow-wrap:anywhere]">
                                        <Link href={l.href} className="underline-offset-4 hover:underline">
                                            {l.name}
                                        </Link>
                                    </h2>
                                    <span className="text-muted-foreground text-sm whitespace-nowrap tabular-nums">
                                        {l.anzahl === 0 ? 'noch niemand' : l.anzahl === 1 ? '1 Kontakt' : `${l.anzahl} Kontakte`}
                                    </span>
                                </div>
                                {l.anzahl > 0 && (
                                    <div role="group" aria-label={l.name} className="flex flex-wrap items-baseline gap-x-4 gap-y-2 text-sm">
                                        <a href={`/adresslisten/adressen.csv?${parameter}`} className="underline">
                                            CSV
                                        </a>
                                        {l.etiketten > 0 && (
                                            <PdfTeile
                                                href={`/adresslisten/etiketten.pdf?${parameter}`}
                                                anzahl={l.etiketten}
                                                groesse={etikettenProTeil}
                                                label={l.etiketten === 1 ? '1 Etikett' : `${l.etiketten} Etiketten`}
                                            />
                                        )}
                                        <Link href={`/rundschreiben/neu?auswahl=${encodeURIComponent(l.schluessel)}`} className="underline">
                                            Rundschreiben
                                        </Link>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
                <div className="text-muted-foreground grid gap-1 text-sm">
                    <p>
                        Etiketten: A4-Bogen mit 24 Etiketten zu 70&nbsp;×&nbsp;36&nbsp;mm, in Originalgrösse drucken. Ein Haushalt mit gleicher
                        Adresse bekommt ein gemeinsames Etikett. Wer keine Post will oder keine gültige Adresse hat, fehlt.
                    </p>
                    <p>Jeder Export steht im Protokoll.</p>
                </div>
            </div>
        </AppLayout>
    );
}
