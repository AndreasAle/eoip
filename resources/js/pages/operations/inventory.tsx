import { SimpleLine } from '@/components/eoip/charts';
import { FilterBar } from '@/components/eoip/filter-bar';
import { Bar, DataTable, fieldClass, Kpi, Note, Page, Pagination, Panel, Status, Tabs } from '@/components/eoip/kit';
import { date, num, pct, rp, rpShort } from '@/lib/format';
import { type Filters, type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Row = { store_code: string; store_name: string; sku: string; name: string; category: string; system_qty: number; physical_qty: number | null; qty_in: number; qty_out: number; min_stock: number; max_stock: number; unit_price: number };
interface Props {
    filters: Filters & { view: string; q?: string };
    summary: { date: string | null; skus: number; low: number; out: number; over: number; discrepancy: number; value: number };
    rows: Paginated<Row>;
    movement: { d: string; i: number; o: number; s: number }[];
    availability: { code: string; name: string; pct: number; zero: number }[];
}

export default function Inventory({ filters, summary, rows, movement, availability }: Props) {
    const [q, setQ] = useState(filters.q ?? '');
    const nav = (extra: Record<string, unknown>) => {
        const { region_id, area_id, store_id, from, to, view } = filters;
        router.get('/inventory', { region_id, area_id, store_id, from, to, view, q, ...extra } as never, { preserveState: true, preserveScroll: true, replace: true });
    };
    const status = (r: Row) =>
        r.system_qty === 0 ? <Status value="critical" label="Habis" /> : r.system_qty < r.min_stock ? <Status tone="bad" label="Di bawah min" /> : r.system_qty > r.max_stock ? <Status tone="warn" label="Overstock" /> : r.physical_qty !== null && r.physical_qty !== r.system_qty ? <Status tone="warn" label="Selisih" /> : r.qty_out === 0 ? <Status tone="muted" label="Lambat" /> : <Status tone="ok" label="Normal" />;

    return (
        <Page title="Inventory Intelligence" subtitle={`Analisis snapshot stok dari laporan toko · snapshot terakhir ${date(summary.date)}. Bukan pengganti sistem transaksi POS/ERP.`} toolbar={<FilterBar filters={filters} extra={{ view: filters.view }} />}>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                <Kpi label="SKU dipantau" value={num(summary.skus)} hint="produk × toko" />
                <Kpi label="Di bawah minimum" value={num(summary.low)} tone={summary.low ? 'warn' : 'ok'} href="?view=low" />
                <Kpi label="Stok habis" value={num(summary.out)} tone={summary.out ? 'bad' : 'ok'} href="?view=low" />
                <Kpi label="Overstock" value={num(summary.over)} tone={summary.over ? 'warn' : 'ok'} href="?view=over" />
                <Kpi label="Selisih fisik vs sistem" value={num(summary.discrepancy)} tone={summary.discrepancy ? 'warn' : 'ok'} href="?view=discrepancy" />
                <Kpi label="Nilai persediaan" value={rpShort(summary.value)} hint="harga jual × stok sistem" />
            </div>

            <div className="grid gap-4 xl:grid-cols-3">
                <Panel title="Pergerakan stok mingguan" className="xl:col-span-2" description="Barang masuk vs keluar per tanggal snapshot">
                    <SimpleLine data={movement} x="d" lines={[{ key: 'i', name: 'Masuk', color: 'var(--chart-2)', bar: true }, { key: 'o', name: 'Keluar', color: 'var(--chart-1)', bar: true }]} height={220} />
                </Panel>
                <Panel title="Ketersediaan stok per toko" description="% SKU ≥ stok minimum (terendah)">
                    <div className="space-y-2">
                        {availability.map((a) => (
                            <div key={a.code} className="grid grid-cols-[4rem_minmax(0,1fr)_3.5rem] items-center gap-2 text-xs">
                                <span className="font-medium">{a.code}</span>
                                <Bar value={a.pct} tone={a.pct >= 95 ? 'ok' : a.pct >= 85 ? 'warn' : 'bad'} />
                                <span className="num text-right">{pct(a.pct)}</span>
                            </div>
                        ))}
                    </div>
                </Panel>
            </div>

            <Panel bodyClass="p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 px-3 pt-2">
                    <Tabs
                        current={filters.view}
                        onSelect={(v) => nav({ view: v, page: 1 })}
                        items={[
                            { key: 'low', label: 'Stok rendah', count: summary.low + summary.out },
                            { key: 'over', label: 'Overstock', count: summary.over },
                            { key: 'discrepancy', label: 'Selisih stok', count: summary.discrepancy },
                            { key: 'slow', label: 'Slow-moving' },
                            { key: 'all', label: 'Semua SKU' },
                        ]}
                    />
                    <form onSubmit={(e) => (e.preventDefault(), nav({ page: 1 }))}>
                        <input className={`${fieldClass} w-60`} placeholder="Cari SKU, produk, toko…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" />
                    </form>
                </div>
                {filters.view === 'slow' && <div className="px-3 pt-2"><Note>Slow-moving: tidak ada barang keluar pada snapshot terakhir dan ≥ 1 snapshot sebelumnya dalam 3 minggu.</Note></div>}
                <DataTable
                    dense
                    rows={rows.data}
                    empty="Tidak ada SKU pada kategori ini."
                    columns={[
                        { key: 'store_code', label: 'Toko' },
                        { key: 'sku', label: 'SKU' },
                        { key: 'name', label: 'Produk', render: (r) => <span>{r.name}<span className="text-muted-foreground block text-xs">{r.category}</span></span> },
                        { key: 'system_qty', label: 'Sistem', align: 'right' },
                        { key: 'physical_qty', label: 'Fisik', align: 'right', render: (r) => (r.physical_qty === null ? '–' : <span className={r.physical_qty !== r.system_qty ? 'font-semibold text-[var(--bad)]' : ''}>{r.physical_qty}</span>) },
                        { key: 'minmax', label: 'Min / Max', align: 'right', render: (r) => `${r.min_stock} / ${r.max_stock}` },
                        { key: 'qty_in', label: 'Masuk', align: 'right' },
                        { key: 'qty_out', label: 'Keluar', align: 'right' },
                        { key: 'value', label: 'Nilai', align: 'right', render: (r) => rp(r.system_qty * r.unit_price) },
                        { key: 'status', label: 'Status', render: status },
                    ]}
                />
                <Pagination page={rows} />
            </Panel>
        </Page>
    );
}
