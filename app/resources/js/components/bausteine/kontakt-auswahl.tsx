import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useEffect, useId, useState } from 'react';

export type Treffer = { id: number; name: string; ort: string | null };

// Picks another contact by typing part of the name. Results are a plain list of radio buttons:
// simple for keyboards and screen readers, no custom combobox semantics needed.
export function KontaktAuswahl({
    label,
    ohne,
    gewaehlt,
    setze,
    fehler,
}: {
    label: string;
    ohne?: number;
    gewaehlt: number | null;
    setze: (id: number | null, treffer?: Treffer) => void;
    fehler?: string;
}) {
    const id = useId();
    const [q, setQ] = useState('');
    const [treffer, setTreffer] = useState<Treffer[]>([]);

    useEffect(() => {
        if (q.trim().length < 2) {
            setTreffer([]);
            return;
        }
        const abbruch = new AbortController();
        const zeit = setTimeout(() => {
            fetch(`/kontakte/suche?q=${encodeURIComponent(q)}${ohne ? `&ohne=${ohne}` : ''}`, {
                headers: { Accept: 'application/json' },
                signal: abbruch.signal,
            })
                .then((r) => r.json())
                .then(setTreffer)
                .catch(() => {});
        }, 250);
        return () => {
            clearTimeout(zeit);
            abbruch.abort();
        };
    }, [q, ohne]);

    return (
        <div className="grid gap-2">
            <div className="grid gap-1">
                <Label htmlFor={`${id}-suche`}>{label}</Label>
                <Input
                    id={`${id}-suche`}
                    type="search"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder="Mindestens 2 Buchstaben"
                    aria-describedby={fehler ? `${id}-fehler` : undefined}
                    aria-invalid={Boolean(fehler)}
                />
            </div>
            <p className="sr-only" aria-live="polite">
                {q.trim().length >= 2 ? `${treffer.length} Treffer` : ''}
            </p>
            {treffer.length > 0 && (
                <fieldset className="grid gap-1 rounded-md border p-2">
                    <legend className="sr-only">Treffer</legend>
                    {treffer.map((t) => (
                        <label key={t.id} className="hover:bg-muted flex min-h-9 items-center gap-2 px-2 text-sm">
                            <input
                                type="radio"
                                name={`${id}-treffer`}
                                checked={gewaehlt === t.id}
                                onChange={() => setze(t.id, t)}
                                className="accent-primary size-4"
                            />
                            <span>
                                {t.name}
                                {t.ort && <span className="text-muted-foreground">, {t.ort}</span>}
                            </span>
                        </label>
                    ))}
                </fieldset>
            )}
            <InputError id={`${id}-fehler`} message={fehler} />
        </div>
    );
}
