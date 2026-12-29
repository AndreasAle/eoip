import { FilterBar } from '@/components/eoip/filter-bar';
import { DataTable, Kpi, Page, Panel, Status } from '@/components/eoip/kit';
import { date, dateTime, num, pct, rpShort } from '@/lib/format';
import { type Filters } from '@/types';
import { Link } from '@inertiajs/react';
import { ALERT_TYPES } from '../automation/alerts';

interface Props {
    filters: Filters;
    inventory: { date: string | null; skus: number; low: number; out: number; over: number; discrepancy: number; value: number };
    attendance: { rate: number | null; late_rate: number | null; records: number };
    findings: { open: number; overdue: number; critical_open: number };
    compliance: number | null;
    alertsByType: { type: string; severity: string; n: number }[];
    imports: { id: number; code: string; dataset: string; original_filename: string | null; status: string; valid_rows: number; invalid_rows: number; duplicate_rows: number; created_at: string; user?: { name: string } }[];
    runs: { id: number; status: string; result: string | null; error: string | null; created_at: string; workflow: { code: string; name: string } }[];
    sync: { sources: number; healthy: number; failedSources: string[]; failedImports7d: number; lastCommit: string | null; workflowFailures7d: number };
}

export default function Overview({ filters, inventory, attendance, findings, compliance, alertsByType, imports, runs, sync }: Props) {
    return (
        <Page title="Operational Overview" subtitle="Kondisi operasional hari ini: stok, tenaga kerja, kepatuhan, alert, dan aliran data" toolbar={<FilterBar filters={filters} />}>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-8">
                <Kpi label="SKU di bawah minimum" value={num(inventory.low)} tone={inventory.low ? 'warn' : 'ok'} hint={`snapshot ${date(inventory.date)}`} href="/inventory?view=low" />
                <Kpi label="Stok habis" value={num(inventory.out)} tone={inventory.out ? 'bad' : 'ok'} href="/inventory?view=low" />
                <Kpi label="Selisih stok" value={num(inventory.discrepancy)} tone={inventory.discrepancy ? 'warn' : 'ok'} href="/inventory?view=discrepancy" />
                <Kpi label="Nilai persediaan" value={rpShort(inventory.value)} />
                <Kpi label="Kehadiran" value={pct(attendance.rate)} hint={`terlambat ${pct(attendance.late_rate)}`} href="/workforce" />
                <Kpi label="Temuan terbuka" value={num(findings.open)} hint={`${findings.overdue} overdue`} tone={findings.overdue ? 'bad' : 'neutral'} href="/operations/findings?status=active" />
                <Kpi label="Kepatuhan checklist" value={pct(compliance)} />
                <Kpi label="Sumber data sehat" value={`${sync.healthy}/${sync.sources}`} tone={sync.healthy < sync.sources ? 'warn' : 'ok'} href="/data-sources" />
            </div>
            <div className="grid gap-4 xl:grid-cols-3">
                <Panel title="Alert aktif per jenis" bodyClass="p-0" actions={<Link href="/automation-alerts" className="text-primary hover:underline">Semua →</Link>}>
                    <DataTable dense rows={alertsByType} empty="Tidak ada alert aktif." columns={[{ key: 'type', label: 'Jenis', render: (r) => <Link className="hover:underline" href={`/automation-alerts?type=${r.type}`}>{ALERT_TYPES[r.type] ?? r.type}</Link> }, { key: 'severity', label: 'Tingkat', render: (r) => <Status value={r.severity} /> }, { key: 'n', label: 'Jumlah', align: 'right' }]} />
                </Panel>
                <Panel title="Impor terbaru" bodyClass="p-0" actions={<Link href="/imports" className="text-primary hover:underline">Import Center →</Link>}>
                    <DataTable dense rows={imports} empty="Belum ada impor." columns={[{ key: 'code', label: 'Batch', render: (r) => <Link className="font-medium hover:underline" href={`/imports/${r.id}`}>{r.code}</Link> }, { key: 'dataset', label: 'Data' }, { key: 'rows', label: 'Valid/err/dup', align: 'right', render: (r) => `${r.valid_rows}/${r.invalid_rows}/${r.duplicate_rows}` }, { key: 'status', label: '', render: (r) => <Status value={r.status} /> }]} />
                </Panel>
                <Panel title="Eksekusi workflow terbaru" bodyClass="p-0" actions={<Link href="/workflow-runs" className="text-primary hover:underline">Riwayat →</Link>}>
                    <DataTable dense rows={runs} empty="Belum ada eksekusi." columns={[{ key: 'w', label: 'Workflow', render: (r) => <span><b>{r.workflow.code}</b><span className="text-muted-foreground block text-xs">{dateTime(r.created_at)}</span></span> }, { key: 'result', label: 'Hasil', render: (r) => <span className="text-xs">{r.error ?? r.result}</span> }, { key: 'status', label: '', render: (r) => <Status value={r.status} /> }]} />
                </Panel>
            </div>
        </Page>
    );
}
