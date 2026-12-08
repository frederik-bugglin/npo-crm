// Payment history as a barcode: one bar per payment over the last years, its weight by amount.
export type Verlauf = {
    // Position of each payment between start and end of the period (0 to 1) and its weight (1 to 3).
    zahlungen: [number, number][];
    jahre: string[];
    beschreibung: string;
};

export function Strichcode({ verlauf, className = '' }: { verlauf: Verlauf; className?: string }) {
    const n = verlauf.jahre.length;

    return (
        <figure className={`grid gap-0.5 ${className}`} role="img" aria-label={verlauf.beschreibung}>
            <div className="relative h-7">
                <svg viewBox="0 0 1000 28" preserveAspectRatio="none" className="absolute inset-0 h-full w-full" aria-hidden="true">
                    {/* Baseline with short year ticks: the scale stays below the data and never looks like a bar. */}
                    <line x1={0} x2={1000} y1={27.5} y2={27.5} stroke="currentColor" strokeWidth={1} vectorEffect="non-scaling-stroke" />
                    {Array.from({ length: n + 1 }, (_, i) => (
                        <line
                            key={i}
                            x1={(i / n) * 1000}
                            x2={(i / n) * 1000}
                            y1={23}
                            y2={28}
                            stroke="currentColor"
                            strokeWidth={1}
                            vectorEffect="non-scaling-stroke"
                        />
                    ))}
                    {/* Bars keep their pixel width however wide the field is: 2, 3 or 4 px by amount. */}
                    {verlauf.zahlungen.map(([pos, gewicht], i) => (
                        <line
                            key={i}
                            x1={Math.min(Math.max(pos * 1000, 2), 998)}
                            x2={Math.min(Math.max(pos * 1000, 2), 998)}
                            y1={0}
                            y2={27}
                            stroke="currentColor"
                            strokeWidth={1 + gewicht}
                            vectorEffect="non-scaling-stroke"
                        />
                    ))}
                </svg>
                {verlauf.zahlungen.length === 0 && (
                    <span className="absolute inset-x-0 top-0 text-xs leading-5" aria-hidden="true">
                        {verlauf.beschreibung}
                    </span>
                )}
            </div>
            <div
                className="grid text-[11px] leading-none tabular-nums"
                style={{ gridTemplateColumns: `repeat(${n}, minmax(0, 1fr))` }}
                aria-hidden="true"
            >
                {verlauf.jahre.map((j) => (
                    <span key={j} className="pl-0.5">
                        {j}
                    </span>
                ))}
            </div>
        </figure>
    );
}
