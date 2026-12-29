import { DataTable, Field, fieldClass, Page, Pagination, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { dateTime, num } from '@/lib/format';
import { type Paginated, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Download, Send } from 'lucide-react';
import { useState } from 'react';

type R = { id: number; code: string; report_type: string; title: string; format: string; row_count: number; approval_status: string; report_schedule_id: number | null; filters: Record<string, string> | null; created_at: string; user_id: number; user?: { name: string } };
interface Props { reports: Paginated<R>; types: Record<string, string>; filters: { type?: string; highlight?: string }; canSubmit: boolean }

export default function History({ reports, types, filters, canSubmit }: Props) {
    const me = usePage<SharedData>().props.auth.user.id;
    const [submit, setSubmit] = useState<R | null>(null);
    const [note, setNote] = useState('');
    return (
        <Page title="Generated Reports" subtitle="Arsip laporan yang dihasilkan (manual atau terjadwal), lengkap dengan status approval.">
            <Panel bodyClass="p-0" actions={<Select className="h-8 w-60" value={filters.type} placeholder="Semua jenis" onChange={(v) => router.get('/reports/history', { type: v || undefined }, { preserveState: true })} options={Object.entries(types).map(([value, label]) => ({ value, label }))} aria-label="Jenis" />} title={`${reports.total} laporan`}>
                <DataTable
                    rows={reports.data}
                    empty="Belum ada laporan. Buat di Report Center."
                    rowClass={(r) => (String(r.id) === filters.highlight ? 'bg-primary/5' : '')}
                    columns={[
                        { key: 'code', label: 'Kode', render: (r) => <span className="font-medium whitespace-nowrap">{r.code}</span> },
                        { key: 'title', label: 'Laporan', render: (r) => <span>{r.title}<span className="text-muted-foreground block text-xs">{r.filters?.from} s.d. {r.filters?.to}{r.report_schedule_id ? ' · terjadwal' : ''}</span></span> },
                        { key: 'format', label: 'Format', render: (r) => r.format.toUpperCase() },
                        { key: 'row_count', label: 'Baris', align: 'right', render: (r) => num(r.row_count) },
                        { key: 'user', label: 'Dibuat', render: (r) => <span className="whitespace-nowrap text-xs">{r.user?.name ?? 'Sistem'}<span className="text-muted-foreground block">{dateTime(r.created_at)}</span></span> },
                        { key: 'approval_status', label: 'Approval', render: (r) => <Status value={r.approval_status} /> },
                        { key: 'act', label: '', render: (r) => (
                            <div className="flex justify-end gap-1">
                                <Button size="sm" variant="outline" className="h-7" asChild><a href={`/reports/${r.id}/download`}><Download className="size-3.5" /> Unduh</a></Button>
                                {canSubmit && r.user_id === me && ['draft', 'revision_required'].includes(r.approval_status) && <Button size="sm" className="h-7" onClick={() => setSubmit(r)}><Send className="size-3.5" /> Ajukan</Button>}
                            </div>
                        ) },
                    ]}
                />
                <Pagination page={reports} />
            </Panel>
            <Dialog open={!!submit} onOpenChange={(v) => !v && setSubmit(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Ajukan {submit?.code} untuk persetujuan</DialogTitle></DialogHeader>
                    <Field label="Catatan untuk reviewer"><textarea rows={3} className={`${fieldClass} h-auto py-2`} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setSubmit(null)}>Batal</Button>
                        <Button onClick={() => submit && router.post(`/reports/${submit.id}/submit`, { note }, { onSuccess: () => (setSubmit(null), setNote('')) })}>Ajukan</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Page>
    );
}
