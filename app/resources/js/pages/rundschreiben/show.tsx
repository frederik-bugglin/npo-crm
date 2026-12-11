import { Meldung } from '@/components/bausteine/meldung';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { datum } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

type Props = {
    rundschreiben: {
        id: number;
        betreff: string;
        an: string;
        versendet_am: string;
        texte: { code: string; sprache: string; betreff: string; text: string }[];
    };
    stand: Record<string, number>;
    druck_offen: boolean;
};

/** A sent circular letter: how far it got and what it said. */
export default function RundschreibenAnsicht({ rundschreiben: r, stand, druck_offen }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Versand', href: '/versand' },
        { title: 'Rundschreiben', href: '/rundschreiben' },
        { title: r.betreff, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={r.betreff} />
            <div className="seite gap-abstand-m flex flex-col">
                <div className="grid gap-1">
                    <h1 className="titel-seite">{r.betreff}</h1>
                    <p className="text-muted-foreground text-sm">
                        Versendet am {datum(r.versendet_am)} an: {r.an}
                    </p>
                </div>
                <Meldung />
                <section aria-labelledby="stand-titel" className="grid gap-3">
                    <h2 id="stand-titel" className="titel-abschnitt">
                        Stand
                    </h2>
                    <dl className="grid gap-2 text-sm">
                        {Object.entries(stand).map(([name, anzahl]) => (
                            <div key={name} className="flex justify-between gap-4 border-b pb-2">
                                <dt>{name}</dt>
                                <dd className="font-semibold tabular-nums">{anzahl}</dd>
                            </div>
                        ))}
                    </dl>
                    <div className="flex flex-wrap gap-2">
                        <Button variant={druck_offen ? 'default' : 'outline'} asChild>
                            <Link href={druck_offen ? '/versand' : '/versand?art=rundschreiben'}>
                                {druck_offen ? 'Briefe drucken' : 'Sendungen ansehen'}
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={`/rundschreiben/${r.id}/vorschau`} target="_blank" rel="noopener">
                                Beispiel als PDF
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={`/rundschreiben/neu?von=${r.id}`}>Als Vorlage für ein neues verwenden</Link>
                        </Button>
                    </div>
                </section>
                {r.texte.map((t) => (
                    <section key={t.code} aria-labelledby={`text-${t.code}`} className="pt-abstand-m grid gap-3 border-t">
                        <h2 id={`text-${t.code}`} className="titel-abschnitt">
                            {r.texte.length > 1 ? `Text auf ${t.sprache}` : 'Text'}
                        </h2>
                        <div lang={t.code} className="grid gap-2 text-sm">
                            {t.code !== 'de' && <p className="font-semibold">{t.betreff}</p>}
                            <p className="break-words whitespace-pre-line">{t.text}</p>
                        </div>
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
