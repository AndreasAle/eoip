import { AchievementBars, SalesTrend } from '@/components/eoip/charts';
import { FilterBar } from '@/components/eoip/filter-bar';
import { DataTable, Empty, Kpi, Page, Panel, Status } from '@/components/eoip/kit';
import { achievementTone, date, dateTime, num, pct, rpShort } from '@/lib/format';
import { type Filters } from '@/types';
import { Link, router } from '@inertiajs/react';
import { CircleCheck, CircleX, Database } from 'lucide-react';

type BRow = { id: number; code: string; name: string; sales: number; target: number; pct: number | null; stores: number };
interface Props {
    filters: Filters;
    kpi: {
        sales: { total: number; previous: number; growth: number | null; transactions: number; basket: number | null; prev_period: [string, string] };
        achievement: { actual: number; target: number; pct: number | null };
        activeStores: number;
        attendance: { rate: number | null; late_rate: number | null; records: number };
        findings: { open: number; overdue: number; critical_open: number };
        alerts: number;
        timeSaving: { hours: number; rows: number; reports: number; actions: number; assumption: string };
        sync: { sources: number; healthy: number; failedSources: string[]; failedImports7d: number; lastCommit: string | null; workflowFailures7d: number };
    };
    trend: { granularity: 'day' | 'month'; points: { k: string; sales: number; target: number | null; transactions: number }[] };
    breakdown: { level: 'region' | 'area' | 'store'; rows: BRow[] };
    ranking: { top: BRow[]; bottom: BRow[]; below80: number; total: number };
    alerts: { id: number; type: string; severity: string; title: string; detail: string; link: string | null; created_at: string; store?: { code: string } }[];
    activity: { id: number; category: string; description: string; created_at: string; user?: { name: string } }[];
}

const levelLabel = { region: 'regional', area: 'area', store: 'toko' };

export default function Executive({ filters, kpi, trend, breakdown, ranking, alerts, activity }: Props) {
    const drill = (r: { id?: number }) => {
        if (!r.id) return;
        const key = breakdown.level === 'region' ? 'region_id' : breakdown.level === 'area' ? 'area_id' : 'store_id';
        if (breakdown.level === 'store') return router.get('/sales', { from: filters.from, to: filters.to, store_id: r.id });
        router.get('/dashboard', { from: filters.from, to: filters.to, [key]: r.id }, { preserveScroll: true });
    };
    const ach = kpi.achievement.pct;
    const s = kpi.sync;

    return (
        <Page
            title="Executive Dashboard"
            subtitle={`Periode ${date(filters.from)} – ${date(filters.to)} · dibandingkan ${date(kpi.sales.prev_period[0])} – ${date(kpi.sales.prev_period[1])}`}
            toolbar={<FilterBar filters={filters} />}
        >
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                <Kpi label="Total penjualan" value={rpShort(kpi.sales.total)} delta={kpi.sales.growth} deltaLabel="vs periode lalu" href="/sales" />
                <Kpi label="Pencapaian target" value={pct(ach)} tone={achievementTone(ach)} hint={`${rpShort(kpi.achievement.actual)} / ${rpShort(kpi.achievement.target)}`} href="/sales" />
                <Kpi label="Toko aktif" value={num(kpi.activeStores)} hint={`${ranking.below80} di bawah 80% target`} tone="neutral" href="/sales" />
                <Kpi label="Tingkat kehadiran" value={pct(kpi.attendance.rate)} tone={kpi.attendance.rate !== null && kpi.attendance.rate < 90 ? 'bad' : 'neutral'} hint={`terlambat ${pct(kpi.attendance.late_rate)}`} href="/workforce" />
                <Kpi label="Temuan operasional terbuka" value={num(kpi.findings.open)} tone={kpi.findings.overdue ? 'warn' : 'neutral'} hint={`${kpi.findings.overdue} overdue · ${kpi.findings.critical_open} prioritas tinggi`} href="/operations/findings?status=active" />
                <Kpi label="Peringatan operasional aktif" value={num(kpi.alerts)} tone={kpi.alerts ? 'warn' : 'ok'} hint="dari workflow otomatis" href="/automation-alerts" />
            </div>

            <div className="grid gap-4 xl:grid-cols-3">
                <Panel className="xl:col-span-2" title="Tren penjualan vs target" description={trend.granularity === 'month' ? 'Bulanan' : 'Harian; target = target bulanan dibagi jumlah hari'} actions={<Link href="/sales" className="text-primary hover:underline">Analisis penjualan →</Link>}>
                    {trend.points.length ? <SalesTrend points={trend.points} granularity={trend.granularity} /> : <Empty>Belum ada data penjualan pada periode ini.</Empty>}
                </Panel>
                <Panel title={`Performa per ${levelLabel[breakdown.level]}`} description="Klik baris untuk drill-down" actions={(filters.region_id || filters.area_id || filters.store_id) ? <button className="text-primary hover:underline" onClick={() => router.get('/dashboard', { from: filters.from, to: filters.to })}>Kembali ke perusahaan</button> : undefined}>
                    {breakdown.rows.length ? <AchievementBars rows={breakdown.rows} onPick={drill} max={9} /> : <Empty>Tidak ada data.</Empty>}
                </Panel>
            </div>

            <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                <Panel title="Peringkat toko" description={`Pencapaian target · ${ranking.total} toko dalam cakupan`} bodyClass="p-0">
                    <div className="grid grid-cols-2 divide-x">
                        {[
                            ['Tertinggi', ranking.top],
                            ['Terendah', ranking.bottom],
                        ].map(([label, rows]) => (
                            <div key={label as string}>
                                <div className="text-muted-foreground border-b px-3 py-1.5 text-xs font-medium">{label as string}</div>
                                {(rows as BRow[]).map((r, i) => (
                                    <Link key={r.code} href={`/sales?store_id=${r.id}&from=${filters.from}&to=${filters.to}`} className="hover:bg-muted/40 flex items-center gap-2 border-b px-3 py-1.5 text-xs last:border-0">
                                        <span className="text-muted-foreground w-3">{i + 1}</span>
                                        <span className="min-w-0 flex-1 truncate">
                                            <span className="font-medium">{r.code}</span> <span className="text-muted-foreground">{r.name.replace('SRN ', '')}</span>
                                        </span>
                                        <span className={`num font-semibold text-[var(--${achievementTone(r.pct)})]`}>{pct(r.pct)}</span>
                                    </Link>
                                ))}
                            </div>
                        ))}
                    </div>
                </Panel>

                <Panel title="Operational alerts" description="Dibuat otomatis oleh workflow" actions={<Link href="/automation-alerts" className="text-primary hover:underline">Semua →</Link>} bodyClass="p-0">
                    {alerts.length ? (
                        <ul className="divide-y">
                            {alerts.map((a) => (
                                <li key={a.id}>
                                    <Link href={a.link ?? '/automation-alerts'} className="hover:bg-muted/40 flex gap-2 px-3 py-2 text-xs">
                                        <Status value={a.severity} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{a.title}</span>
                                            <span className="text-muted-foreground block truncate">{a.detail}</span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <Empty>Tidak ada peringatan aktif.</Empty>
                    )}
                </Panel>

                <Panel title="Kesehatan integrasi data" actions={<Link href="/data-sources" className="text-primary hover:underline">Sumber data →</Link>}>
                    <div className="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <div className="text-muted-foreground">Sumber aktif sehat</div>
                            <div className="num text-xl font-semibold">
                                {s.healthy}/{s.sources}
                            </div>
                        </div>
                        <div>
                            <div className="text-muted-foreground">Commit terakhir</div>
                            <div className="font-medium">{dateTime(s.lastCommit)}</div>
                        </div>
                        <div className="flex items-center gap-1.5">
                            {s.failedImports7d ? <CircleX className="size-4 text-[var(--bad)]" /> : <CircleCheck className="size-4 text-[var(--ok)]" />}
                            {s.failedImports7d} impor gagal (7 hari)
                        </div>
                        <div className="flex items-center gap-1.5">
                            {s.workflowFailures7d ? <CircleX className="size-4 text-[var(--bad)]" /> : <CircleCheck className="size-4 text-[var(--ok)]" />}
                            {s.workflowFailures7d} workflow gagal (7 hari)
                        </div>
                    </div>
                    {s.failedSources.length > 0 && <p className="mt-2 text-xs text-[var(--bad)]">Gagal: {s.failedSources.join(', ')}</p>}
                    <div className="mt-3 border-t pt-3">
                        <div className="text-muted-foreground flex items-center gap-1.5 text-xs">
                            <Database className="size-3.5" /> Estimasi waktu kerja manual yang dihemat (periode ini)
                        </div>
                        <div className="num text-xl font-semibold">{num(kpi.timeSaving.hours, 1)} jam</div>
                        <div className="text-muted-foreground text-[11px]">
                            {num(kpi.timeSaving.rows)} baris diimpor · {kpi.timeSaving.reports} laporan · {kpi.timeSaving.actions} tindak lanjut otomatis.
                            <br />
                            {kpi.timeSaving.assumption}
                        </div>
                    </div>
                </Panel>
            </div>

            <Panel title="Aktivitas terbaru" description="Impor, workflow, laporan, dan approval" bodyClass="p-0" actions={<Link href="/admin/audit-logs" className="text-primary hover:underline">Audit log →</Link>}>
                <DataTable
                    dense
                    rows={activity}
                    empty="Belum ada aktivitas. Mulai dari Import Center."
                    columns={[
                        { key: 'created_at', label: 'Waktu', render: (r) => <span className="text-muted-foreground whitespace-nowrap">{dateTime(r.created_at)}</span> },
                        { key: 'category', label: 'Modul', render: (r) => <Status label={r.category} tone="muted" /> },
                        { key: 'description', label: 'Aktivitas' },
                        { key: 'user', label: 'Oleh', render: (r) => r.user?.name ?? 'Sistem' },
                    ]}
                />
            </Panel>
        </Page>
    );
}
