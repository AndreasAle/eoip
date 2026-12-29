import { ShareBars, SimpleLine } from '@/components/eoip/charts';
import { FilterBar } from '@/components/eoip/filter-bar';
import { DataTable, fieldClass, Kpi, Page, Pagination, Panel, Select } from '@/components/eoip/kit';
import { num, pct } from '@/lib/format';
import { type Filters, type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Emp = { code: string; name: string; position: string; store: string; n: number; p: number; late: number; late_min: number; alpa: number; leave: number };
interface Props {
    filters: Filters & { q?: string; sort?: string };
    summary: { employees: number; records: number; rate: number | null; late_rate: number | null; avg_late_minutes: number; by_status: { status: string; count: number }[] };
    daily: { d: string; rate: number; late: number }[];
    distribution: { name: string; n: number }[];
    employees: Paginated<Emp>;
}

const labels: Record<string, string> = { hadir: 'Hadir', terlambat: 'Terlambat', izin: 'Izin', sakit: 'Sakit', cuti: 'Cuti', alpa: 'Alpa (tanpa keterangan)' };

export default function Workforce({ filters, summary, daily, distribution, employees }: Props) {
    const [q, setQ] = useState(filters.q ?? '');
    const nav = (extra: Record<string, unknown>) => {
        const { region_id, area_id, store_id, from, to, sort } = filters;
        router.get('/workforce', { region_id, area_id, store_id, from, to, sort, q, ...extra } as never, { preserveState: true, preserveScroll: true, replace: true });
    };
    const alpa = summary.by_status.find((s) => s.status === 'alpa')?.count ?? 0;

    return (
        <Page title="Workforce Monitoring" subtitle="Kehadiran dari impor mesin absensi · data karyawan sintetis" toolbar={<FilterBar filters={filters} />}>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Kpi label="Karyawan aktif" value={num(summary.employees)} />
                <Kpi label="Tingkat kehadiran" value={pct(summary.rate)} tone={summary.rate !== null && summary.rate < 90 ? 'bad' : summary.rate !== null && summary.rate < 95 ? 'warn' : 'ok'} hint="(hadir + terlambat) ÷ jadwal" />
                <Kpi label="Tingkat keterlambatan" value={pct(summary.late_rate)} tone={summary.late_rate !== null && summary.late_rate > 10 ? 'bad' : 'neutral'} hint={`rata-rata ${summary.avg_late_minutes} menit`} />
                <Kpi label="Alpa" value={num(alpa)} tone={alpa ? 'warn' : 'ok'} hint="hari tanpa keterangan" />
                <Kpi label="Catatan absensi" value={num(summary.records)} />
            </div>
            <div className="grid gap-4 xl:grid-cols-3">
                <Panel className="xl:col-span-2" title="Kehadiran harian" description="Persentase hadir dan jumlah karyawan terlambat">
                    <SimpleLine data={daily} x="d" height={220} yFmt={(v) => v + '%'} lines={[{ key: 'late', name: 'Terlambat (orang)', color: 'var(--chart-4)', bar: true, axis: 'right' }, { key: 'rate', name: 'Kehadiran %', color: 'var(--chart-1)' }]} />
                </Panel>
                <div className="grid gap-4">
                    <Panel title="Status absensi">
                        <ShareBars rows={summary.by_status.map((s) => ({ label: labels[s.status], value: s.count }))} />
                    </Panel>
                    <Panel title="Distribusi tenaga kerja" description="Per departemen">
                        <ShareBars rows={distribution.map((d) => ({ label: d.name, value: d.n }))} color="var(--chart-2)" />
                    </Panel>
                </div>
            </div>
            <Panel bodyClass="p-0" title="Laporan kehadiran per karyawan" actions={
                <div className="flex gap-2">
                    <form onSubmit={(e) => (e.preventDefault(), nav({ page: 1 }))}>
                        <input className={`${fieldClass} h-8 w-52`} placeholder="Cari NIK / nama…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari karyawan" />
                    </form>
                    <Select className="h-8 w-44" value={filters.sort ?? ''} onChange={(v) => nav({ sort: v || undefined, page: 1 })} options={[{ value: '', label: 'Urut: masalah terbanyak' }, { value: 'name', label: 'Urut: nama' }]} aria-label="Urutan" />
                </div>
            }>
                <DataTable
                    dense
                    rows={employees.data}
                    columns={[
                        { key: 'code', label: 'NIK' },
                        { key: 'name', label: 'Nama', render: (r) => <span>{r.name}<span className="text-muted-foreground block text-xs">{r.position}</span></span> },
                        { key: 'store', label: 'Toko' },
                        { key: 'n', label: 'Jadwal', align: 'right' },
                        { key: 'rate', label: 'Kehadiran', align: 'right', render: (r) => pct((r.p / Math.max(1, r.n)) * 100) },
                        { key: 'late', label: 'Terlambat', align: 'right', render: (r) => <span className={r.late > 15 ? 'font-semibold text-[var(--warn)]' : ''}>{r.late}</span> },
                        { key: 'late_min', label: 'Menit telat', align: 'right' },
                        { key: 'leave', label: 'Izin/sakit/cuti', align: 'right' },
                        { key: 'alpa', label: 'Alpa', align: 'right', render: (r) => <span className={r.alpa > 0 ? 'font-semibold text-[var(--bad)]' : ''}>{r.alpa}</span> },
                    ]}
                />
                <Pagination page={employees} />
            </Panel>
        </Page>
    );
}
