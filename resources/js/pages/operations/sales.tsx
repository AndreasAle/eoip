import { AchievementBars, SalesTrend, ShareBars } from '@/components/eoip/charts';
import { FilterBar } from '@/components/eoip/filter-bar';
import { DataTable, Empty, Kpi, Page, Panel } from '@/components/eoip/kit';
import { achievementTone, date, month, num, pct, rp, rpShort } from '@/lib/format';
import { type Filters, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Bar, CartesianGrid, ComposedChart, Legend, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

type Row = { id: number; code: string; name: string; sales: number; target: number; pct: number | null; stores: number };
interface Props {
    filters: Filters;
    summary: { total: number; growth: number | null; transactions: number; basket: number | null; achievement: { actual: number; target: number; pct: number | null }; prev_period: [string, string] };
    trend: { granularity: 'day' | 'month'; points: { k: string; sales: number; target: number | null }[] };
    monthly: { m: string; sales: number; target: number | null }[];
    level: 'region' | 'area' | 'store' | null;
    breakdown: Row[];
    stores: Row[];
    underperforming: Row[];
    categories: { code: string; name: string; sales: number; transactions: number }[];
}

export default function Sales({ filters, summary, trend, monthly, level, breakdown, stores, underperforming, categories }: Props) {
    const { org } = usePage<SharedData>().props;
    const go = (q: Record<string, unknown>) => router.get('/sales', { from: filters.from, to: filters.to, ...q }, { preserveScroll: true });
    const drill = (r: { id?: number }) => go(level === 'region' ? { region_id: r.id } : level === 'area' ? { area_id: r.id } : { store_id: r.id });

    // breadcrumb drill-down
    const store = org?.stores.find((s) => s.id === Number(filters.store_id));
    const area = org?.areas.find((a) => a.id === Number(filters.area_id ?? store?.area_id));
    const region = org?.regions.find((r) => r.id === Number(filters.region_id ?? area?.region_id));
    const path = [
        { label: 'Perusahaan', q: {} },
        region && { label: region.name, q: { region_id: region.id } },
        area && { label: area.name, q: { area_id: area.id } },
        store && { label: `${store.code} ${store.name}`, q: { store_id: store.id } },
    ].filter(Boolean) as { label: string; q: Record<string, unknown> }[];

    return (
        <Page title="Sales Performance" subtitle={`Monitoring penjualan harian & bulanan, target vs realisasi · ${date(filters.from)} – ${date(filters.to)}`} toolbar={<FilterBar filters={filters} />}>
            <nav className="flex flex-wrap items-center gap-1 text-sm" aria-label="Drill-down">
                {path.map((p, i) => (
                    <span key={i} className="flex items-center gap-1">
                        {i > 0 && <ChevronRight className="text-muted-foreground size-3.5" />}
                        {i < path.length - 1 ? (
                            <button className="text-primary hover:underline" onClick={() => go(p.q)}>
                                {p.label}
                            </button>
                        ) : (
                            <span className="font-medium">{p.label}</span>
                        )}
                    </span>
                ))}
            </nav>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Kpi label="Penjualan" value={rpShort(summary.total)} delta={summary.growth} deltaLabel="vs periode sebelumnya" />
                <Kpi label="Pencapaian target" value={pct(summary.achievement.pct)} tone={achievementTone(summary.achievement.pct)} hint={`target ${rpShort(summary.achievement.target)}`} />
                <Kpi label="Selisih terhadap target" value={rpShort(summary.achievement.actual - summary.achievement.target)} tone={summary.achievement.actual >= summary.achievement.target ? 'ok' : 'bad'} />
                <Kpi label="Transaksi" value={num(summary.transactions)} />
                <Kpi label="Rata-rata nilai belanja" value={rp(summary.basket)} />
            </div>

            <div className="grid gap-4 xl:grid-cols-2">
                <Panel title="Penjualan harian" description="Target harian = target bulanan ÷ hari dalam bulan">
                    <SalesTrend points={trend.points} granularity={trend.granularity} height={240} />
                </Panel>
                <Panel title="Bulanan: target vs aktual (12 bulan)" description="Bulan berjalan: target dihitung prorata sampai tanggal data terakhir">
                    <ResponsiveContainer width="100%" height={240}>
                        <ComposedChart data={monthly} margin={{ top: 6, right: 8, left: 0, bottom: 0 }}>
                            <CartesianGrid stroke="var(--border)" vertical={false} />
                            <XAxis dataKey="m" tickFormatter={month} tick={{ fontSize: 11, fill: 'var(--muted-foreground)' }} tickLine={false} />
                            <YAxis tickFormatter={(v) => num(v / 1e9, 1) + ' M'} tick={{ fontSize: 11, fill: 'var(--muted-foreground)' }} tickLine={false} axisLine={false} width={44} />
                            <Tooltip formatter={(v: number) => rp(v)} labelFormatter={month} contentStyle={{ fontSize: 12 }} />
                            <Legend iconType="square" iconSize={8} wrapperStyle={{ fontSize: 11 }} />
                            <Bar dataKey="sales" name="Aktual" fill="var(--chart-1)" maxBarSize={28} radius={[2, 2, 0, 0]} />
                            <Line dataKey="target" name="Target" stroke="var(--chart-4)" strokeWidth={2} dot={{ r: 2 }} />
                        </ComposedChart>
                    </ResponsiveContainer>
                </Panel>
            </div>

            <div className="grid gap-4 xl:grid-cols-3">
                {level && (
                    <Panel title={`Perbandingan ${level === 'region' ? 'regional' : level === 'area' ? 'area' : 'toko'}`} description="Klik untuk drill-down">
                        <AchievementBars rows={breakdown} onPick={drill} max={15} />
                    </Panel>
                )}
                <Panel title="Toko di bawah 80% target" description="Deteksi otomatis toko underperform dalam cakupan" className={level ? '' : 'xl:col-span-2'} bodyClass="p-0">
                    <DataTable
                        dense
                        rows={underperforming}
                        empty="Semua toko dalam cakupan mencapai ≥ 80% target."
                        onRowClick={(r) => go({ store_id: r.id })}
                        columns={[
                            { key: 'code', label: 'Toko', render: (r) => <span><b>{r.code}</b> <span className="text-muted-foreground">{r.name}</span></span> },
                            { key: 'sales', label: 'Aktual', align: 'right', render: (r) => rpShort(r.sales) },
                            { key: 'target', label: 'Target', align: 'right', render: (r) => rpShort(r.target) },
                            { key: 'pct', label: '%', align: 'right', render: (r) => <b className="text-[var(--bad)]">{pct(r.pct)}</b> },
                        ]}
                    />
                </Panel>
                <Panel title="Performa kategori produk">
                    {categories.length ? <ShareBars rows={categories.map((c) => ({ label: c.name, value: c.sales }))} fmt={rpShort} /> : <Empty>Tidak ada data.</Empty>}
                </Panel>
            </div>

            <Panel title="Perbandingan toko" description={`${stores.length} toko · urut pencapaian tertinggi`} bodyClass="p-0">
                <DataTable
                    dense
                    rows={stores}
                    onRowClick={(r) => go({ store_id: r.id })}
                    columns={[
                        { key: 'rank', label: '#', render: (r) => stores.indexOf(r) + 1 },
                        { key: 'code', label: 'Kode' },
                        { key: 'name', label: 'Toko' },
                        { key: 'sales', label: 'Penjualan', align: 'right', render: (r) => rp(r.sales) },
                        { key: 'target', label: 'Target (prorata)', align: 'right', render: (r) => rp(r.target) },
                        { key: 'gap', label: 'Selisih', align: 'right', render: (r) => <span className={r.sales >= r.target ? 'text-[var(--ok)]' : 'text-[var(--bad)]'}>{rpShort(r.sales - r.target)}</span> },
                        { key: 'pct', label: 'Pencapaian', align: 'right', render: (r) => <b className={`text-[var(--${achievementTone(r.pct)})]`}>{pct(r.pct)}</b> },
                    ]}
                />
            </Panel>
        </Page>
    );
}
