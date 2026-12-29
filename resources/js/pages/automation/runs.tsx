import { DataTable, Page, Pagination, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { dateTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { router } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';

type Run = { id: number; dedupe_key: string; trigger_event: string; status: string; result: string | null; error: string | null; attempt: number; affected: number; started_at: string | null; finished_at: string | null; created_at: string; workflow: { id: number; code: string; name: string; max_retries: number } };
interface Props { runs: Paginated<Run>; filters: { status?: string; workflow_id?: string; highlight?: string }; workflows: { id: number; code: string; name: string }[]; canManage: boolean }

const dur = (a: string | null, b: string | null) => (a && b ? `${Math.max(0, (new Date(b).getTime() - new Date(a).getTime()) / 1000).toFixed(1)} dtk` : '–');

export default function Runs({ runs, filters, workflows, canManage }: Props) {
    const nav = (x: Record<string, unknown>) => router.get('/workflow-runs', { ...filters, highlight: undefined, ...x } as never, { preserveState: true, replace: true });
    return (
        <Page title="Execution History" subtitle="Log setiap eksekusi workflow: kapan, dipicu apa, hasil, dan error. Kunci dedupe mencegah event yang sama diproses dua kali.">
            <Panel bodyClass="p-0" actions={
                <div className="flex gap-2">
                    <Select className="h-8 w-56" value={filters.workflow_id} placeholder="Semua workflow" onChange={(v) => nav({ workflow_id: v || undefined, page: 1 })} options={workflows.map((w) => ({ value: w.id, label: `${w.code} · ${w.name}` }))} aria-label="Workflow" />
                    <Select className="h-8 w-36" value={filters.status} placeholder="Semua status" onChange={(v) => nav({ status: v || undefined, page: 1 })} options={['success', 'failed', 'skipped', 'running'].map((s) => ({ value: s, label: s }))} aria-label="Status" />
                </div>
            } title={`${runs.total} eksekusi`}>
                <DataTable
                    rows={runs.data}
                    empty="Belum ada eksekusi. Workflow berjalan setelah impor di-commit, terjadwal, atau dijalankan manual."
                    rowClass={(r) => (String(r.id) === filters.highlight ? 'bg-primary/5' : '')}
                    columns={[
                        { key: 'created_at', label: 'Waktu', render: (r) => <span className="whitespace-nowrap">{dateTime(r.created_at)}</span> },
                        { key: 'wf', label: 'Workflow', render: (r) => <span><b>{r.workflow.code}</b> <span className="text-muted-foreground">{r.workflow.name}</span></span> },
                        { key: 'trigger_event', label: 'Trigger', render: (r) => <span className="text-xs">{r.trigger_event}<span className="text-muted-foreground block font-mono text-[10px]">{r.dedupe_key}</span></span> },
                        { key: 'result', label: 'Hasil', render: (r) => (r.error ? <span className="text-[var(--bad)]">{r.error}</span> : r.result ?? '–') },
                        { key: 'affected', label: 'Data', align: 'right' },
                        { key: 'attempt', label: 'Percobaan', align: 'right', render: (r) => `${r.attempt}/${r.workflow.max_retries + 1}` },
                        { key: 'dur', label: 'Durasi', align: 'right', render: (r) => dur(r.started_at, r.finished_at) },
                        { key: 'status', label: 'Status', render: (r) => <Status value={r.status} /> },
                        ...(canManage ? [{ key: 'act', label: '', render: (r: Run) => r.status === 'failed' && r.attempt <= r.workflow.max_retries && <Button size="sm" variant="outline" className="h-7" onClick={() => router.post(`/workflow-runs/${r.id}/retry`, {}, { preserveScroll: true })}><RotateCcw className="size-3.5" /> Retry</Button> }] : []),
                    ]}
                />
                <Pagination page={runs} />
            </Panel>
        </Page>
    );
}
