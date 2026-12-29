import { axisShort, date, month, rp, rpShort } from '@/lib/format';
import { Bar, CartesianGrid, ComposedChart, Legend, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

export const C = {
    navy: 'var(--chart-1)',
    blue: 'var(--chart-2)',
    sky: 'var(--chart-3)',
    amber: 'var(--chart-4)',
    gray: 'var(--chart-5)',
    ok: 'var(--ok)',
    bad: 'var(--bad)',
};

const tick = { fontSize: 11, fill: 'var(--muted-foreground)' };

function TipBox({ active, payload, label, fmtLabel, fmt }: { active?: boolean; payload?: { name: string; value: number; color: string }[]; label?: string; fmtLabel: (l: string) => string; fmt: (v: number) => string }) {
    if (!active || !payload?.length) return null;
    return (
        <div className="bg-popover rounded border px-2.5 py-1.5 text-xs shadow-md">
            <div className="mb-1 font-medium">{fmtLabel(String(label))}</div>
            {payload.map((p) => (
                <div key={p.name} className="flex items-center gap-2">
                    <span className="inline-block size-2 rounded-sm" style={{ background: p.color }} />
                    <span className="text-muted-foreground">{p.name}</span>
                    <span className="num ml-auto pl-3 font-medium">{p.value === null || p.value === undefined ? '–' : fmt(p.value)}</span>
                </div>
            ))}
        </div>
    );
}

/** Tren penjualan dengan garis target (harian atau bulanan). */
export function SalesTrend({ points, granularity, height = 260 }: { points: { k: string; sales: number; target: number | null }[]; granularity: 'day' | 'month'; height?: number }) {
    const lab = (k: string) => (granularity === 'month' ? month(k) : date(k, false));
    return (
        <ResponsiveContainer width="100%" height={height}>
            <ComposedChart data={points} margin={{ top: 6, right: 8, bottom: 0, left: 0 }}>
                <CartesianGrid stroke="var(--border)" vertical={false} />
                <XAxis dataKey="k" tickFormatter={lab} tick={tick} tickLine={false} axisLine={{ stroke: 'var(--border)' }} minTickGap={24} />
                <YAxis tickFormatter={axisShort} tick={tick} tickLine={false} axisLine={false} width={52} />
                <Tooltip content={<TipBox fmtLabel={lab} fmt={rp} />} cursor={{ fill: 'var(--muted)', opacity: 0.6 }} />
                <Legend iconType="square" iconSize={8} wrapperStyle={{ fontSize: 11 }} />
                <Bar dataKey="sales" name="Penjualan" fill={C.navy} radius={[2, 2, 0, 0]} maxBarSize={granularity === 'month' ? 36 : 14} />
                <Line dataKey="target" name={granularity === 'month' ? 'Target' : 'Target harian (prorata)'} stroke={C.amber} strokeWidth={2} dot={false} type="stepAfter" connectNulls />
            </ComposedChart>
        </ResponsiveContainer>
    );
}

/** Batang horizontal: pencapaian per unit, garis referensi 80% & 100%. */
export function AchievementBars({ rows, onPick, max = 8 }: { rows: { id?: number; code: string; name: string; sales: number; target: number; pct: number | null }[]; onPick?: (r: { id?: number }) => void; max?: number }) {
    const scaleMax = Math.max(110, ...rows.map((r) => r.pct ?? 0));
    return (
        <div className="space-y-1.5">
            {rows.slice(0, max).map((r) => {
                const p = r.pct ?? 0;
                const color = p >= 100 ? 'var(--ok)' : p >= 80 ? 'var(--chart-2)' : 'var(--bad)';
                return (
                    <button key={r.code} onClick={() => onPick?.(r)} disabled={!onPick} className="hover:bg-muted/50 grid w-full grid-cols-[minmax(0,10rem)_minmax(0,1fr)_4.5rem] items-center gap-2 rounded px-1 py-1 text-left text-xs disabled:cursor-default">
                        <span className="truncate" title={r.name}>
                            <span className="text-muted-foreground mr-1">{r.code}</span>
                            {r.name}
                        </span>
                        <span className="bg-muted relative h-4 rounded-sm">
                            <span className="absolute inset-y-0 left-0 rounded-sm" style={{ width: `${(p / scaleMax) * 100}%`, background: color }} />
                            <span className="absolute inset-y-[-2px] w-px bg-[var(--bad)]/60" style={{ left: `${(80 / scaleMax) * 100}%` }} title="80%" />
                            <span className="bg-foreground/50 absolute inset-y-[-2px] w-px" style={{ left: `${(100 / scaleMax) * 100}%` }} title="100%" />
                        </span>
                        <span className="num text-right font-medium" title={`${rpShort(r.sales)} / ${rpShort(r.target)}`}>
                            {r.pct === null ? '–' : r.pct.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%'}
                        </span>
                    </button>
                );
            })}
            <div className="text-muted-foreground flex gap-4 pt-1 pl-1 text-[11px]">
                <span>
                    <span className="mr-1 inline-block h-2.5 w-px bg-[var(--bad)] align-middle" />
                    ambang 80%
                </span>
                <span>
                    <span className="bg-foreground/50 mr-1 inline-block h-2.5 w-px align-middle" />
                    target 100%
                </span>
            </div>
        </div>
    );
}

export function SimpleLine({ data, x, lines, height = 200, yFmt = axisShort, tipFmt, xFmt }: { data: Record<string, unknown>[]; x: string; lines: { key: string; name: string; color: string; bar?: boolean; axis?: 'right' }[]; height?: number; yFmt?: (v: number) => string; tipFmt?: (v: number) => string; xFmt?: (v: string) => string }) {
    const lab = xFmt ?? ((v: string) => date(v, false));
    return (
        <ResponsiveContainer width="100%" height={height}>
            <ComposedChart data={data} margin={{ top: 6, right: 8, bottom: 0, left: 0 }}>
                <CartesianGrid stroke="var(--border)" vertical={false} />
                <XAxis dataKey={x} tickFormatter={lab} tick={tick} tickLine={false} axisLine={{ stroke: 'var(--border)' }} minTickGap={24} />
                <YAxis yAxisId="l" tickFormatter={yFmt} tick={tick} tickLine={false} axisLine={false} width={48} />
                {lines.some((l) => l.axis === 'right') && <YAxis yAxisId="r" orientation="right" tick={tick} tickLine={false} axisLine={false} width={32} />}
                <Tooltip content={<TipBox fmtLabel={lab} fmt={tipFmt ?? ((v) => v.toLocaleString('id-ID'))} />} />
                <Legend iconType="square" iconSize={8} wrapperStyle={{ fontSize: 11 }} />
                {lines.map((l) =>
                    l.bar ? (
                        <Bar key={l.key} yAxisId={l.axis === 'right' ? 'r' : 'l'} dataKey={l.key} name={l.name} fill={l.color} maxBarSize={16} radius={[2, 2, 0, 0]} />
                    ) : (
                        <Line key={l.key} yAxisId={l.axis === 'right' ? 'r' : 'l'} dataKey={l.key} name={l.name} stroke={l.color} strokeWidth={2} dot={false} type="monotone" />
                    ),
                )}
            </ComposedChart>
        </ResponsiveContainer>
    );
}

/** Batang horizontal sederhana (bagian dari total). */
export function ShareBars({ rows, fmt = (v: number) => v.toLocaleString('id-ID'), color = 'var(--chart-1)' }: { rows: { label: string; value: number; sub?: string }[]; fmt?: (v: number) => string; color?: string }) {
    const max = Math.max(1, ...rows.map((r) => r.value));
    const total = rows.reduce((s, r) => s + r.value, 0);
    return (
        <div className="space-y-2">
            {rows.map((r) => (
                <div key={r.label} className="text-xs">
                    <div className="mb-0.5 flex justify-between gap-2">
                        <span className="truncate">{r.label}</span>
                        <span className="num shrink-0 font-medium">
                            {fmt(r.value)} <span className="text-muted-foreground font-normal">· {total ? ((r.value / total) * 100).toFixed(1).replace('.', ',') : 0}%</span>
                        </span>
                    </div>
                    <div className="bg-muted h-2 rounded-sm">
                        <div className="h-full rounded-sm" style={{ width: `${(r.value / max) * 100}%`, background: color }} />
                    </div>
                </div>
            ))}
        </div>
    );
}
