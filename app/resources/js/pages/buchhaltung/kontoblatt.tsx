import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

type Zeile = { buchung_id: number; nummer: number; datum: string; text: string; soll: string; haben: string; saldo: string };
type Props = {
    konto: { id: number; nummer: string; name: string; bilanz: boolean };
    jahr: string;
    jahre: Record<string, string>;
    eroeffnung: string;
    zeilen: Zeile[];
    schluss: string;
};

export default function Kontoblatt({ konto, jahr, jahre, eroeffnung, zeilen, schluss }: Props) {
    const titel = `${konto.nummer} ${konto.name}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Buchhaltung', href: '/buchhaltung' },
        { title: 'Kontenplan', href: '/buchhaltung/konten' },
        { title: konto.nummer, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={titel} />
            <div className="grid max-w-4xl grid-cols-[minmax(0,1fr)] gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <h1 className="text-xl font-semibold">{titel}</h1>
                    <label className="grid gap-1 text-sm font-medium">
                        Geschäftsjahr
                        <select
                            value={jahr}
                            onChange={(e) => router.get(`/buchhaltung/konten/${konto.id}/blatt`, { jahr: e.target.value })}
                            className="border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-2 text-base focus-visible:ring-2 focus-visible:outline-hidden md:text-sm"
                        >
                            {Object.entries(jahre).map(([id, name]) => (
                                <option key={id} value={id}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <p className="text-muted-foreground text-sm">S = Soll, H = Haben.</p>
                {/* Below sm the table scrolls inside its own frame instead of widening the page. */}
                <div
                    className="w-full max-w-full min-w-0 overflow-x-auto rounded-md border"
                    role="region"
                    aria-label={`Buchungen auf ${titel}`}
                    tabIndex={0}
                >
                    <table className="w-full min-w-[34rem] text-sm">
                        <thead>
                            <tr className="bg-muted/50 border-b text-left">
                                <th scope="col" className="p-2 font-medium">
                                    Datum
                                </th>
                                <th scope="col" className="p-2 font-medium">
                                    Nr.
                                </th>
                                <th scope="col" className="p-2 font-medium">
                                    Text
                                </th>
                                <th scope="col" className="p-2 text-right font-medium">
                                    Soll
                                </th>
                                <th scope="col" className="p-2 text-right font-medium">
                                    Haben
                                </th>
                                <th scope="col" className="p-2 text-right font-medium">
                                    Saldo
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {konto.bilanz && (
                                <tr className="border-b">
                                    <td colSpan={5} className="p-2">
                                        Anfangsbestand
                                    </td>
                                    <td className="p-2 text-right tabular-nums">{eroeffnung}</td>
                                </tr>
                            )}
                            {zeilen.map((z, i) => (
                                <tr key={i} className="border-b">
                                    <td className="p-2 tabular-nums">{z.datum}</td>
                                    <td className="p-2 tabular-nums">
                                        <Link href={`/buchhaltung/buchungen/${z.buchung_id}`} className="underline-offset-4 hover:underline">
                                            {z.nummer}
                                        </Link>
                                    </td>
                                    <td className="p-2">{z.text}</td>
                                    <td className="p-2 text-right tabular-nums">{z.soll}</td>
                                    <td className="p-2 text-right tabular-nums">{z.haben}</td>
                                    <td className="p-2 text-right tabular-nums">{z.saldo}</td>
                                </tr>
                            ))}
                            {zeilen.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground p-2">
                                        Keine Buchungen in diesem Geschäftsjahr.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                        <tfoot>
                            <tr className="font-medium">
                                <td colSpan={5} className="p-2">
                                    Saldo
                                </td>
                                <td className="p-2 text-right tabular-nums">{schluss}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link href={`/buchhaltung/konten/${konto.id}`} className="text-sm underline underline-offset-4">
                        Konto bearbeiten
                    </Link>
                </div>
            </div>
        </AppLayout>
    );
}
