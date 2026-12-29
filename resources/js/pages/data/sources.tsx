import { Field, fieldClass, Note, Page, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { dateTime, num } from '@/lib/format';
import { router, useForm } from '@inertiajs/react';
import { Database, FileSpreadsheet, Globe, Keyboard, Pencil, Plus, RefreshCw } from 'lucide-react';
import { useState } from 'react';

type Src = { id: number; code: string; name: string; type: string; dataset: string; owner_role: string | null; description: string | null; purpose: string | null; config: { endpoint?: string; data_path?: string } | null; schedule: string | null; is_simulated: boolean; is_active: boolean; retention_days: number; last_run_at: string | null; last_status: string | null; batches_count: number; failed_count: number; last_commit: string | null; rows_total: number; owner?: { name: string } };
interface Props { sources: Src[]; datasets: { key: string; label: string }[]; canManage: boolean; roles: { key: string; label: string }[] }

const icon = { excel: FileSpreadsheet, csv: FileSpreadsheet, manual: Keyboard, rest_api: Globe, database: Database } as Record<string, typeof Globe>;
const typeLabel: Record<string, string> = { excel: 'Excel', csv: 'CSV', manual: 'Input manual', rest_api: 'REST API', database: 'Database' };

export default function Sources({ sources, datasets, canManage, roles }: Props) {
    const [edit, setEdit] = useState<Src | 'new' | null>(null);
    const [syncing, setSyncing] = useState<number | null>(null);
    return (
        <Page title="Data Sources" subtitle="Daftar resmi sumber data: pemilik, tujuan, jadwal, dan status sinkronisasi terakhir." actions={canManage && <Button onClick={() => setEdit('new')}><Plus className="size-4" /> Sumber data baru</Button>}>
            <Note>REST API bertanda <b>Simulasi</b> memanggil endpoint mock di aplikasi ini (<code>/api/mock/pos/daily-sales</code>) yang menghasilkan data sintetis. Konektor database adalah adapter yang belum dikonfigurasi; tidak ada koneksi ke sistem nyata.</Note>
            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                {sources.map((s) => {
                    const I = icon[s.type] ?? Database;
                    return (
                        <Panel key={s.id} bodyClass="p-4" className={s.is_active ? '' : 'opacity-70'}>
                            <div className="flex items-start gap-3">
                                <div className="bg-muted flex size-9 shrink-0 items-center justify-center rounded"><I className="size-4.5" /></div>
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="font-medium">{s.name}</span>
                                        {s.is_simulated && <Status label="Simulasi" tone="info" />}
                                        {!s.is_active && <Status label="Nonaktif" tone="muted" />}
                                    </div>
                                    <div className="text-muted-foreground text-xs">{s.code} · {typeLabel[s.type]} · {datasets.find((d) => d.key === s.dataset)?.label}</div>
                                </div>
                                {canManage && <Button size="sm" variant="ghost" className="h-7" onClick={() => setEdit(s)} aria-label="Ubah"><Pencil className="size-3.5" /></Button>}
                            </div>
                            {s.purpose && <p className="mt-2 text-xs">{s.purpose}</p>}
                            <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-1.5 border-t pt-3 text-xs">
                                <dt className="text-muted-foreground">Pemilik</dt><dd>{roles.find((r) => r.key === s.owner_role)?.label ?? '–'}</dd>
                                <dt className="text-muted-foreground">Jadwal</dt><dd>{s.schedule === 'daily' ? 'Harian 06:00' : 'Saat diunggah'}</dd>
                                <dt className="text-muted-foreground">Batch / gagal</dt><dd>{s.batches_count} / <span className={s.failed_count ? 'text-[var(--bad)]' : ''}>{s.failed_count}</span></dd>
                                <dt className="text-muted-foreground">Baris masuk</dt><dd>{num(s.rows_total)}</dd>
                                <dt className="text-muted-foreground">Commit terakhir</dt><dd>{dateTime(s.last_commit)}</dd>
                                <dt className="text-muted-foreground">Sinkron terakhir</dt><dd className="flex items-center gap-1">{s.last_status ? <Status value={s.last_status} /> : '–'} {s.last_run_at && dateTime(s.last_run_at)}</dd>
                                <dt className="text-muted-foreground">Retensi staging</dt><dd>{s.retention_days} hari</dd>
                            </dl>
                            {canManage && ['rest_api', 'database'].includes(s.type) && (
                                <Button size="sm" variant="outline" className="mt-3 w-full" disabled={syncing === s.id} onClick={() => (setSyncing(s.id), router.post(`/data-sources/${s.id}/sync`, {}, { onFinish: () => setSyncing(null) }))}>
                                    <RefreshCw className={`size-3.5 ${syncing === s.id ? 'animate-spin' : ''}`} /> {s.type === 'database' ? 'Uji koneksi' : 'Sinkronkan sekarang'}
                                </Button>
                            )}
                        </Panel>
                    );
                })}
            </div>
            {edit && <SourceForm src={edit === 'new' ? null : edit} datasets={datasets} roles={roles} onClose={() => setEdit(null)} />}
        </Page>
    );
}

function SourceForm({ src, datasets, roles, onClose }: { src: Src | null; datasets: Props['datasets']; roles: Props['roles']; onClose: () => void }) {
    const form = useForm({ code: src?.code ?? '', name: src?.name ?? '', type: src?.type ?? 'excel', dataset: src?.dataset ?? 'sales', owner_role: src?.owner_role ?? '', description: src?.description ?? '', purpose: src?.purpose ?? '', schedule: src?.schedule ?? '', retention_days: src?.retention_days ?? 730, is_active: src?.is_active ?? true, endpoint: src?.config?.endpoint ?? '', data_path: src?.config?.data_path ?? 'data' });
    const submit = () => (src ? form.put(`/data-sources/${src.id}`, { onSuccess: onClose }) : form.post('/data-sources', { onSuccess: onClose }));
    const d = form.data;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader><DialogTitle>{src ? `Ubah ${src.code}` : 'Sumber data baru'}</DialogTitle></DialogHeader>
                <form id="src" className="grid grid-cols-2 gap-3" onSubmit={(e) => (e.preventDefault(), submit())}>
                    <Field label="Kode *" error={form.errors.code}><input className={fieldClass} value={d.code} onChange={(e) => form.setData('code', e.target.value)} /></Field>
                    <Field label="Nama *" error={form.errors.name}><input className={fieldClass} value={d.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="Jenis *"><Select value={d.type} onChange={(v) => form.setData('type', v)} options={Object.entries(typeLabel).map(([value, label]) => ({ value, label }))} /></Field>
                    <Field label="Dataset *"><Select value={d.dataset} onChange={(v) => form.setData('dataset', v)} options={datasets.map((x) => ({ value: x.key, label: x.label }))} /></Field>
                    {d.type === 'rest_api' && <>
                        <Field label="Endpoint" error={form.errors.endpoint} hint="Path relatif /api/mock/... = simulasi" className="col-span-2"><input className={fieldClass} value={d.endpoint} onChange={(e) => form.setData('endpoint', e.target.value)} placeholder="/api/mock/pos/daily-sales" /></Field>
                        <Field label="Path data JSON"><input className={fieldClass} value={d.data_path} onChange={(e) => form.setData('data_path', e.target.value)} /></Field>
                        <Field label="Jadwal"><Select value={d.schedule} placeholder="Manual" onChange={(v) => form.setData('schedule', v)} options={[{ value: 'daily', label: 'Harian 06:00' }]} /></Field>
                    </>}
                    <Field label="Pemilik data"><Select value={d.owner_role} placeholder="—" onChange={(v) => form.setData('owner_role', v)} options={roles.map((r) => ({ value: r.key, label: r.label }))} /></Field>
                    <Field label="Retensi staging (hari) *" error={form.errors.retention_days}><input type="number" className={fieldClass} value={d.retention_days} onChange={(e) => form.setData('retention_days', Number(e.target.value))} /></Field>
                    <Field label="Tujuan penggunaan" className="col-span-2"><input className={fieldClass} value={d.purpose} onChange={(e) => form.setData('purpose', e.target.value)} /></Field>
                    <Field label="Deskripsi" className="col-span-2"><textarea rows={2} className={`${fieldClass} h-auto py-2`} value={d.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                    <label className="flex items-center gap-2 text-sm"><Checkbox checked={d.is_active} onCheckedChange={(v) => form.setData('is_active', v === true)} /> Aktif</label>
                </form>
                <DialogFooter><Button variant="outline" onClick={onClose}>Batal</Button><Button type="submit" form="src" disabled={form.processing}>Simpan</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
