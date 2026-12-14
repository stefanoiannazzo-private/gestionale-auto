import { useState, type ReactNode } from 'react';

/**
 * Grafici SVG leggeri (nessuna libreria): colonne raggruppate e torta, con tooltip al passaggio.
 * Colori categorici in ordine fisso, validati per daltonismo (blu, arancio, verde acqua).
 */
export const SERIES = ['#257de0', '#f47230', '#00b894'];

type Series = { name: string; values: number[]; color?: string };

function niceStep(max: number): number {
    const raw = Math.max(max, 1) / 4;
    const pow = Math.pow(10, Math.floor(Math.log10(raw)));
    for (const m of [1, 2, 2.5, 5, 10]) if (m * pow >= raw) return m * pow;
    return 10 * pow;
}

function Legend({ items }: { items: Array<{ name: string; color: string }> }) {
    return (
        <ul className="mb-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-neutral-700">
            {items.map((i) => (
                <li key={i.name} className="flex items-center gap-1.5">
                    <span className="inline-block h-2.5 w-2.5 rounded-sm" style={{ background: i.color }} aria-hidden />
                    {i.name}
                </li>
            ))}
        </ul>
    );
}

export function ColumnChart({
    categories,
    series,
    format,
    axisFormat,
    height = 280,
    width = 860,
    label,
}: {
    categories: string[];
    series: Series[];
    format: (v: number) => string;
    axisFormat?: (v: number) => string;
    height?: number;
    width?: number;
    label: string;
}) {
    const [hover, setHover] = useState<{
        c: number;
        x: number;
        y: number;
    } | null>(null);
    const w = width;
    const padL = 58;
    const padB = 30;
    const padT = 10;
    const pw = w - padL - 8;
    const ph = height - padB - padT;
    const max = Math.max(0, ...series.flatMap((s) => s.values));
    const step = niceStep(max);
    const top = step * 4;
    const gw = pw / Math.max(categories.length, 1);
    const n = series.length;
    const bw = Math.max(4, Math.min(28, (gw * 0.72 - 2 * (n - 1)) / n));
    const fmtAxis = axisFormat ?? format;
    const colors = series.map((s, i) => s.color ?? SERIES[i % SERIES.length]);
    const labelEvery = categories.length > 18 ? 3 : categories.length > 12 ? 2 : 1;

    return (
        <div className="relative">
            {n > 1 && (
                <Legend
                    items={series.map((s, i) => ({
                        name: s.name,
                        color: colors[i],
                    }))}
                />
            )}
            <svg viewBox={`0 0 ${w} ${height}`} className="h-auto w-full" role="img" aria-label={label} onMouseLeave={() => setHover(null)}>
                {[0, 1, 2, 3, 4].map((i) => {
                    const y = padT + ph - (ph * i) / 4;
                    return (
                        <g key={i}>
                            <line x1={padL} x2={w - 8} y1={y} y2={y} stroke={i === 0 ? '#9ca3af' : '#ececec'} />
                            <text x={padL - 8} y={y + 4} textAnchor="end" fontSize="11" fill="#666">
                                {fmtAxis(step * i)}
                            </text>
                        </g>
                    );
                })}
                {categories.map((c, ci) => {
                    const cx = padL + gw * ci + gw / 2;
                    const x0 = cx - (bw * n + 2 * (n - 1)) / 2;
                    return (
                        <g key={c + ci}>
                            {hover?.c === ci && <rect x={padL + gw * ci + 2} y={padT} width={gw - 4} height={ph} fill="#f3f4f6" />}
                            {series.map((s, si) => {
                                const v = s.values[ci] ?? 0;
                                const bh = top ? (ph * v) / top : 0;
                                const x = x0 + si * (bw + 2);
                                const y = padT + ph - bh;
                                const r = Math.min(4, bh / 2, bw / 2);
                                if (bh <= 0) return null;
                                return (
                                    <path
                                        key={s.name}
                                        d={`M${x},${padT + ph} V${y + r} Q${x},${y} ${x + r},${y} H${x + bw - r} Q${x + bw},${y} ${x + bw},${y + r} V${padT + ph} Z`}
                                        fill={colors[si]}
                                    />
                                );
                            })}
                            {ci % labelEvery === 0 && (
                                <text x={cx} y={height - 10} textAnchor="middle" fontSize="11" fill="#666">
                                    {c}
                                </text>
                            )}
                            <rect
                                x={padL + gw * ci}
                                y={padT}
                                width={gw}
                                height={ph}
                                fill="transparent"
                                onMouseEnter={() =>
                                    setHover({
                                        c: ci,
                                        x: (cx / w) * 100,
                                        y: padT,
                                    })
                                }
                            />
                        </g>
                    );
                })}
            </svg>
            {hover && (
                <div
                    className="pointer-events-none absolute top-6 z-10 min-w-40 -translate-x-1/2 rounded-md border border-neutral-200 bg-white px-3 py-2 text-xs shadow-lg"
                    style={{ left: `${Math.min(88, Math.max(12, hover.x))}%` }}
                >
                    <p className="mb-1 font-semibold">{categories[hover.c]}</p>
                    {series.map((s, i) => (
                        <p key={s.name} className="flex items-center justify-between gap-3">
                            <span className="flex items-center gap-1.5">
                                <span className="inline-block h-2 w-2 rounded-sm" style={{ background: colors[i] }} aria-hidden />
                                {s.name}
                            </span>
                            <span className="font-medium">{format(s.values[hover.c] ?? 0)}</span>
                        </p>
                    ))}
                </div>
            )}
        </div>
    );
}

export function PieChart({ slices, label, center }: { slices: Array<{ name: string; value: number; detail: string }>; label: string; center?: ReactNode }) {
    const [hover, setHover] = useState<number | null>(null);
    const total = slices.reduce((a, s) => a + Math.max(0, s.value), 0);
    const size = 200;
    const c = size / 2;
    const r = c - 6;
    let a = -Math.PI / 2;
    const paths = slices.map((s, i) => {
        const frac = total ? Math.max(0, s.value) / total : 0;
        const b = a + 2 * Math.PI * frac;
        const large = b - a > Math.PI ? 1 : 0;
        const grow = hover === i ? 4 : 0;
        const mid = (a + b) / 2;
        const dx = Math.cos(mid) * grow;
        const dy = Math.sin(mid) * grow;
        const d =
            frac >= 0.999
                ? `M${c},${c - r} A${r},${r} 0 1 1 ${c - 0.01},${c - r} Z`
                : `M${c},${c} L${c + r * Math.cos(a)},${c + r * Math.sin(a)} A${r},${r} 0 ${large} 1 ${c + r * Math.cos(b)},${c + r * Math.sin(b)} Z`;
        a = b;
        return { d, dx, dy, frac };
    });

    return (
        <div className="flex flex-wrap items-center gap-6">
            <svg viewBox={`0 0 ${size} ${size}`} width={size} height={size} role="img" aria-label={label} onMouseLeave={() => setHover(null)}>
                {paths.map((p, i) =>
                    p.frac > 0 ? (
                        <path key={i} d={p.d} transform={`translate(${p.dx},${p.dy})`} fill={SERIES[i % SERIES.length]} stroke="#fff" strokeWidth="2" onMouseEnter={() => setHover(i)}>
                            <title>{`${slices[i].name}: ${slices[i].detail}`}</title>
                        </path>
                    ) : null,
                )}
            </svg>
            <ul className="space-y-2 text-sm">
                {slices.map((s, i) => (
                    <li key={s.name} className={hover === i ? 'font-semibold' : ''} onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
                        <span className="flex items-center gap-2">
                            <span
                                className="inline-block h-2.5 w-2.5 rounded-sm"
                                style={{
                                    background: SERIES[i % SERIES.length],
                                }}
                                aria-hidden
                            />
                            {s.name}
                        </span>
                        <span className="ml-4.5 block text-xs text-neutral-600">{s.detail}</span>
                    </li>
                ))}
                {center}
            </ul>
        </div>
    );
}
