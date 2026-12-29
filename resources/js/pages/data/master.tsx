import { Confirm, DataTable, Field, fieldClass, Page, Pagination, Panel, Select, Tabs } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { num } from '@/lib/format';
import { type Paginated } from '@/types';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Fld = { key: string; label: string; type: string; required: boolean; options: { value: string | number; label: string }[] | null };
type Rec = Record<string, unknown> & { id: number };
interface Props {
    entity: string;
    entities: { key: string; label: string }[];
    meta: { label: string; columns: Record<string, string>; fields: Fld[]; filter: string | null };
    rows: Paginated<Rec>;
    query: { q?: string; filter?: string; period?: string };
    canManage: boolean;
}

const get = (r: Rec, path: string): unknown => path.split('.').reduce<unknown>((o, k) => (o && typeof o === 'object' ? (o as Record<string, unknown>)[k] : undefined), r);
const show = (v: unknown, key: string) => {
    if (typeof v === 'boolean' || key === 'is_active') return v ? 'Ya' : 'Tidak';
    if (v === null || v === undefined || v === '') return '–';
    if (['unit_price', 'target_amount'].includes(key)) return 'Rp ' + num(Number(v));
    return String(v);
};

export default function Master({ entity, entities, meta, rows, query, canManage }: Props) {
    const [q, setQ] = useState(query.q ?? '');
    const [edit, setEdit] = useState<Rec | 'new' | null>(null);
    const [del, setDel] = useState<Rec | null>(null);
    const filterField = meta.fields.find((f) => f.key === meta.filter);

    return (
        <Page title="Master Data" subtitle="Data referensi yang dipakai validasi impor dan analitik. Kode unik dan relasi dijaga database: data yang masih dirujuk tidak dapat dihapus." actions={canManage && <Button onClick={() => setEdit('new')}><Plus className="size-4" /> Tambah {meta.label.toLowerCase()}</Button>}>
            <Panel bodyClass="p-0">
                <div className="px-3 pt-2"><Tabs current={entity} onSelect={(k) => router.get(`/master-data/${k}`)} items={entities.map((e) => ({ key: e.key, label: e.label }))} /></div>
                <div className="flex flex-wrap gap-2 border-b p-2.5">
                    <form onSubmit={(e) => (e.preventDefault(), router.get(`/master-data/${entity}`, { ...query, q }, { preserveState: true }))}>
                        <input className={`${fieldClass} w-64`} placeholder="Cari…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari" />
                    </form>
                    {filterField?.options && <Select className="w-64" value={query.filter} placeholder={`Semua ${filterField.label.toLowerCase()}`} onChange={(v) => router.get(`/master-data/${entity}`, { ...query, q, filter: v || undefined }, { preserveState: true })} options={filterField.options} />}
                    {entity === 'targets' && <input type="month" className={`${fieldClass} w-44`} value={query.period ?? ''} onChange={(e) => router.get(`/master-data/${entity}`, { ...query, q, period: e.target.value || undefined }, { preserveState: true })} aria-label="Periode" />}
                    <span className="text-muted-foreground ml-auto self-center text-xs">{num(rows.total)} data</span>
                </div>
                <DataTable
                    dense
                    rows={rows.data}
                    columns={[
                        ...Object.entries(meta.columns).map(([k, l]) => ({ key: k, label: l, align: (k.endsWith('_count') || ['unit_price', 'target_amount', 'min_stock', 'max_stock'].includes(k) ? 'right' : undefined) as 'right' | undefined, render: (r: Rec) => show(get(r, k), k) })),
                        ...(canManage ? [{ key: '_a', label: '', render: (r: Rec) => (
                            <div className="flex justify-end gap-1">
                                <Button size="sm" variant="ghost" className="h-7" onClick={() => setEdit(r)} aria-label="Ubah"><Pencil className="size-3.5" /></Button>
                                <Button size="sm" variant="ghost" className="h-7" onClick={() => setDel(r)} aria-label="Hapus"><Trash2 className="size-3.5" /></Button>
                            </div>
                        ) }] : []),
                    ]}
                />
                <Pagination page={rows} />
            </Panel>
            {edit && <RecordForm entity={entity} meta={meta} rec={edit === 'new' ? null : edit} onClose={() => setEdit(null)} />}
            <Confirm open={!!del} onOpenChange={(v) => !v && setDel(null)} destructive title="Hapus data ini?" description="Penghapusan ditolak bila data masih dirujuk data lain (mis. toko yang punya penjualan). Untuk data yang sudah dipakai, nonaktifkan saja." confirmLabel="Hapus" onConfirm={() => del && router.delete(`/master-data/${entity}/${del.id}`, { preserveScroll: true, onFinish: () => setDel(null) })} />
        </Page>
    );
}

function RecordForm({ entity, meta, rec, onClose }: { entity: string; meta: Props['meta']; rec: Rec | null; onClose: () => void }) {
    const form = useForm<Record<string, string | number | boolean>>(Object.fromEntries(meta.fields.map((f) => [f.key, rec ? ((rec[f.key] as string | number | boolean | null) ?? (f.type === 'boolean' ? false : '')) : f.type === 'boolean' ? true : ''])));
    const submit = () => (rec ? form.put(`/master-data/${entity}/${rec.id}`, { onSuccess: onClose, preserveScroll: true }) : form.post(`/master-data/${entity}`, { onSuccess: onClose, preserveScroll: true }));
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader><DialogTitle>{rec ? 'Ubah' : 'Tambah'} {meta.label.toLowerCase()}</DialogTitle></DialogHeader>
                <form id="md" className="grid grid-cols-2 gap-3" onSubmit={(e) => (e.preventDefault(), submit())}>
                    {meta.fields.map((f) => {
                        const v = form.data[f.key];
                        const label = <>{f.label}{f.required && <span className="text-destructive">*</span>}</>;
                        if (f.type === 'boolean') return <label key={f.key} className="col-span-2 flex items-center gap-2 text-sm"><Checkbox checked={!!v} onCheckedChange={(c) => form.setData(f.key, c === true)} /> {f.label}</label>;
                        return (
                            <Field key={f.key} label={label} error={form.errors[f.key]} className={f.type === 'textarea' || f.key === 'name' ? 'col-span-2' : ''}>
                                {f.type === 'select' ? <Select value={String(v ?? '')} placeholder="— pilih —" onChange={(x) => form.setData(f.key, x)} options={f.options ?? []} />
                                    : f.type === 'textarea' ? <textarea rows={3} className={`${fieldClass} h-auto py-2`} value={String(v ?? '')} onChange={(e) => form.setData(f.key, e.target.value)} />
                                    : <input type={f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : f.type === 'month' ? 'month' : 'text'} step="any" className={fieldClass} value={String(v ?? '').slice(0, f.type === 'date' ? 10 : undefined)} onChange={(e) => form.setData(f.key, e.target.value)} />}
                            </Field>
                        );
                    })}
                </form>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>Batal</Button>
                    <Button type="submit" form="md" disabled={form.processing}>Simpan</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
