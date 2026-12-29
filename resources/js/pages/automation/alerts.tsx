import { DataTable, Page, Pagination, Panel, Select, Status, Tabs } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { dateTime } from '@/lib/format';
import { type Paginated } from '@/types';
import { Link, router } from '@inertiajs/react';

type Alert = { id: number; type: string; severity: string; title: string; detail: string | null; link: string | null; created_at: string; resolved_at: string | null; workflow_run_id: number | null; store?: { code: string; name: string } };
interface Props { alerts: Paginated<Alert>; filters: { state?: string; type?: string; severity?: string }; counts: Record<string, number>; canResolve: boolean }

export const ALERT_TYPES: Record<string, string> = { low_target: 'Di bawah target', low_stock: 'Stok rendah', overstock: 'Overstock', discrepancy: 'Selisih stok', overdue_action: 'Tindakan overdue', import_failed: 'Impor gagal', duplicate_review: 'Review duplikat' };

export default function Alerts({ alerts, filters, counts, canResolve }: Props) {
    const state = filters.state ?? 'active';
    const nav = (x: Record<string, unknown>) => router.get('/automation-alerts', { ...filters, ...x } as never, { preserveState: true, preserveScroll: true, replace: true });
    return (
        <Page title="Automation Alerts" subtitle="Peringatan operasional yang dibuat workflow. Satu kondisi menghasilkan satu alert (tidak berulang) sampai diselesaikan.">
            <Panel bodyClass="p-0">
                <div className="flex flex-wrap items-end justify-between gap-2 px-3 pt-2">
                    <Tabs current={state} onSelect={(v) => nav({ state: v, page: 1 })} items={[{ key: 'active', label: 'Aktif', count: Object.values(counts).reduce((a, b) => a + Number(b), 0) }, { key: 'resolved', label: 'Selesai' }]} />
                    <div className="flex gap-2 pb-2">
                        <Select className="h-8 w-44" value={filters.type} placeholder="Semua jenis" onChange={(v) => nav({ type: v || undefined, page: 1 })} options={Object.entries(ALERT_TYPES).map(([value, l]) => ({ value, label: `${l}${counts[value] ? ` (${counts[value]})` : ''}` }))} aria-label="Jenis" />
                        <Select className="h-8 w-36" value={filters.severity} placeholder="Semua tingkat" onChange={(v) => nav({ severity: v || undefined, page: 1 })} options={[{ value: 'critical', label: 'Kritis' }, { value: 'warning', label: 'Peringatan' }, { value: 'info', label: 'Info' }]} aria-label="Tingkat" />
                    </div>
                </div>
                <DataTable
                    rows={alerts.data}
                    empty={state === 'active' ? 'Tidak ada peringatan aktif.' : 'Belum ada peringatan yang diselesaikan.'}
                    columns={[
                        { key: 'severity', label: 'Tingkat', render: (a) => <Status value={a.severity} /> },
                        { key: 'type', label: 'Jenis', render: (a) => <span className="whitespace-nowrap">{ALERT_TYPES[a.type] ?? a.type}</span> },
                        { key: 'title', label: 'Peringatan', render: (a) => <span>{a.link ? <Link href={a.link} className="font-medium hover:underline">{a.title}</Link> : <b>{a.title}</b>}<span className="text-muted-foreground block text-xs">{a.detail}</span></span> },
                        { key: 'store', label: 'Toko', render: (a) => a.store?.code ?? '–' },
                        { key: 'created_at', label: 'Dibuat', render: (a) => <span className="whitespace-nowrap">{dateTime(a.created_at)}{a.workflow_run_id && <Link className="text-primary block text-xs hover:underline" href={`/workflow-runs?highlight=${a.workflow_run_id}`}>run #{a.workflow_run_id}</Link>}</span> },
                        ...(state === 'resolved' ? [{ key: 'resolved_at', label: 'Selesai', render: (a: Alert) => dateTime(a.resolved_at) }] : canResolve ? [{ key: 'act', label: '', render: (a: Alert) => <Button size="sm" variant="outline" className="h-7" onClick={() => router.post(`/automation-alerts/${a.id}/resolve`, {}, { preserveScroll: true })}>Tandai selesai</Button> }] : []),
                    ]}
                />
                <Pagination page={alerts} />
            </Panel>
        </Page>
    );
}
