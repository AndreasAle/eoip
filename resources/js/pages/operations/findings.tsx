import { ShareBars } from '@/components/eoip/charts';
import { FilterBar } from '@/components/eoip/filter-bar';
import { DataTable, Field, fieldClass, Kpi, Page, Pagination, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { date, num, pct } from '@/lib/format';
import { type Filters, type Paginated, type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

type F = { id: number; code: string; audit_date: string; category: string; priority: string; description: string; pic_name: string | null; due_date: string; status: string; store: { code: string; name: string } };
interface Props {
    filters: Filters & { status?: string; priority?: string; category?: string; q?: string };
    summary: { open: number; overdue: number; critical_open: number; new_in_period: number; resolved_in_period: number; compliance: number | null };
    findings: Paginated<F>;
    byCategory: { category: string; n: number }[];
    compliance: { code: string; name: string; pct: number }[];
    canManage: boolean;
}
const CATS = ['kebersihan', 'stok', 'kas', 'keamanan', 'pelayanan', 'display'];
const PRIO = ['kritis', 'tinggi', 'sedang', 'rendah'];

export default function Findings({ filters, summary, findings, byCategory, compliance, canManage }: Props) {
    const { org } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState(filters.q ?? '');
    const form = useForm({ store_id: '', audit_date: org?.latestDate ?? '', category: 'kebersihan', priority: 'sedang', description: '', pic_name: '', due_date: '' });
    const nav = (extra: Record<string, unknown>) => {
        const { region_id, area_id, store_id, from, to, status, priority, category } = filters;
        router.get('/operations/findings', { region_id, area_id, store_id, from, to, status, priority, category, q, ...extra } as never, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <Page
            title="Operational Control"
            subtitle="Checklist toko, temuan audit, corrective action dan kepatuhan"
            toolbar={<FilterBar filters={filters} />}
            actions={canManage && <Button onClick={() => setOpen(true)}><Plus className="size-4" /> Catat temuan</Button>}
        >
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-6">
                <Kpi label="Temuan terbuka" value={num(summary.open)} href="?status=active" />
                <Kpi label="Overdue" value={num(summary.overdue)} tone={summary.overdue ? 'bad' : 'ok'} href="?status=overdue" />
                <Kpi label="Prioritas tinggi/kritis" value={num(summary.critical_open)} tone={summary.critical_open ? 'warn' : 'ok'} />
                <Kpi label="Temuan baru (periode)" value={num(summary.new_in_period)} />
                <Kpi label="Diselesaikan (periode)" value={num(summary.resolved_in_period)} />
                <Kpi label="Kepatuhan checklist" value={pct(summary.compliance)} tone={summary.compliance !== null && summary.compliance < 85 ? 'bad' : summary.compliance !== null && summary.compliance < 95 ? 'warn' : 'ok'} hint="item lolos ÷ item dicek" />
            </div>
            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_320px]">
                <Panel bodyClass="p-0">
                    <div className="flex flex-wrap gap-2 border-b p-2.5">
                        <form onSubmit={(e) => (e.preventDefault(), nav({ page: 1 }))}>
                            <input className={`${fieldClass} w-56`} placeholder="Cari nomor / uraian…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari temuan" />
                        </form>
                        <Select className="w-40" value={filters.status} placeholder="Semua status" onChange={(v) => nav({ status: v || undefined, page: 1 })} options={[{ value: 'active', label: 'Belum selesai' }, { value: 'open', label: 'Terbuka' }, { value: 'in_progress', label: 'Dikerjakan' }, { value: 'overdue', label: 'Overdue' }, { value: 'resolved', label: 'Selesai' }, { value: 'closed', label: 'Ditutup' }]} aria-label="Status" />
                        <Select className="w-36" value={filters.priority} placeholder="Semua prioritas" onChange={(v) => nav({ priority: v || undefined, page: 1 })} options={PRIO.map((p) => ({ value: p, label: p }))} aria-label="Prioritas" />
                        <Select className="w-36" value={filters.category} placeholder="Semua kategori" onChange={(v) => nav({ category: v || undefined, page: 1 })} options={CATS.map((p) => ({ value: p, label: p }))} aria-label="Kategori" />
                    </div>
                    <DataTable
                        dense
                        rows={findings.data}
                        onRowClick={(r) => router.get(`/operations/findings/${r.id}`)}
                        columns={[
                            { key: 'code', label: 'No. temuan', render: (r) => <span className="font-medium whitespace-nowrap">{r.code}</span> },
                            { key: 'store', label: 'Toko', render: (r) => r.store.code },
                            { key: 'description', label: 'Uraian', render: (r) => <span>{r.description}<span className="text-muted-foreground block text-xs capitalize">{r.category} · PIC {r.pic_name ?? '–'}</span></span> },
                            { key: 'priority', label: 'Prioritas', render: (r) => <Status value={r.priority} /> },
                            { key: 'audit_date', label: 'Audit', render: (r) => <span className="whitespace-nowrap">{date(r.audit_date)}</span> },
                            { key: 'due_date', label: 'Deadline', render: (r) => <span className={`whitespace-nowrap ${r.status === 'overdue' ? 'font-semibold text-[var(--bad)]' : ''}`}>{date(r.due_date)}</span> },
                            { key: 'status', label: 'Status', render: (r) => <Status value={r.status} /> },
                        ]}
                    />
                    <Pagination page={findings} />
                </Panel>
                <div className="grid content-start gap-4">
                    <Panel title="Temuan terbuka per kategori">
                        <ShareBars rows={byCategory.map((c) => ({ label: c.category, value: c.n }))} color="var(--chart-4)" />
                    </Panel>
                    <Panel title="Kepatuhan checklist terendah" bodyClass="p-0">
                        <DataTable dense rows={compliance} columns={[{ key: 'code', label: 'Toko' }, { key: 'pct', label: 'Kepatuhan', align: 'right', render: (r) => pct(Number(r.pct)) }]} />
                    </Panel>
                </div>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Catat temuan operasional</DialogTitle>
                    </DialogHeader>
                    <form id="ff" className="grid grid-cols-2 gap-3" onSubmit={(e) => (e.preventDefault(), form.post('/operations/findings', { onSuccess: () => (setOpen(false), form.reset()) }))}>
                        <Field label="Toko *" error={form.errors.store_id} className="col-span-2">
                            <Select value={form.data.store_id} placeholder="Pilih toko" onChange={(v) => form.setData('store_id', v)} options={(org?.stores ?? []).map((s) => ({ value: s.id, label: `${s.code} · ${s.name}` }))} />
                        </Field>
                        <Field label="Tanggal audit *" error={form.errors.audit_date}><input type="date" className={fieldClass} value={form.data.audit_date} onChange={(e) => form.setData('audit_date', e.target.value)} /></Field>
                        <Field label="Deadline *" error={form.errors.due_date}><input type="date" className={fieldClass} value={form.data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} /></Field>
                        <Field label="Kategori *" error={form.errors.category}><Select value={form.data.category} onChange={(v) => form.setData('category', v)} options={CATS.map((c) => ({ value: c, label: c }))} /></Field>
                        <Field label="Prioritas *" error={form.errors.priority}><Select value={form.data.priority} onChange={(v) => form.setData('priority', v)} options={PRIO.map((c) => ({ value: c, label: c }))} /></Field>
                        <Field label="Uraian temuan *" error={form.errors.description} className="col-span-2"><textarea rows={3} className={`${fieldClass} h-auto py-2`} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                        <Field label="Penanggung jawab" error={form.errors.pic_name} className="col-span-2"><input className={fieldClass} value={form.data.pic_name} onChange={(e) => form.setData('pic_name', e.target.value)} /></Field>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>Batal</Button>
                        <Button type="submit" form="ff" disabled={form.processing}>Simpan temuan</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </Page>
    );
}
