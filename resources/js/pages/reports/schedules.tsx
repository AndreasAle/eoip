import { Confirm, DataTable, Field, fieldClass, Note, Page, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { date, dateTime } from '@/lib/format';
import { type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Play, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type S = { id: number; name: string; report_type: string; filters: { region_id?: number; area_id?: number; store_id?: number } | null; frequency: string; format: string; is_active: boolean; last_run_at: string | null; next_run_on: string | null; user?: { name: string } };
const FREQ: Record<string, string> = { daily: 'Harian', weekly: 'Mingguan (Senin)', monthly: 'Bulanan (tgl 1)' };

export default function Schedules({ schedules, types }: { schedules: S[]; types: Record<string, string> }) {
    const [edit, setEdit] = useState<S | 'new' | null>(null);
    const [del, setDel] = useState<S | null>(null);
    return (
        <Page title="Scheduled Reports" subtitle="Laporan yang dibuat otomatis oleh scheduler harian." actions={<Button onClick={() => setEdit('new')}><Plus className="size-4" /> Jadwal baru</Button>}>
            <Note>Jadwal diproses oleh perintah <code>php artisan eoip:run-daily</code> (terdaftar di Laravel scheduler pukul 06:00). Pengiriman lewat email belum dikonfigurasi; hasilnya tersimpan di Generated Reports dan pembuat jadwal menerima notifikasi in-app.</Note>
            <Panel bodyClass="p-0">
                <DataTable
                    rows={schedules}
                    empty="Belum ada jadwal laporan."
                    columns={[
                        { key: 'name', label: 'Nama', render: (s) => <span className="font-medium">{s.name}<span className="text-muted-foreground block text-xs font-normal">{types[s.report_type]}</span></span> },
                        { key: 'frequency', label: 'Frekuensi', render: (s) => FREQ[s.frequency] },
                        { key: 'format', label: 'Format', render: (s) => s.format.toUpperCase() },
                        { key: 'next_run_on', label: 'Berikutnya', render: (s) => date(s.next_run_on) },
                        { key: 'last_run_at', label: 'Terakhir', render: (s) => dateTime(s.last_run_at) },
                        { key: 'user', label: 'Pemilik', render: (s) => s.user?.name ?? '–' },
                        { key: 'is_active', label: 'Status', render: (s) => <Status label={s.is_active ? 'Aktif' : 'Nonaktif'} tone={s.is_active ? 'ok' : 'muted'} /> },
                        { key: 'a', label: '', render: (s) => (
                            <div className="flex justify-end gap-1">
                                <Button size="sm" variant="outline" className="h-7" onClick={() => router.post(`/report-schedules/${s.id}/run`)}><Play className="size-3.5" /> Jalankan</Button>
                                <Button size="sm" variant="ghost" className="h-7" onClick={() => setEdit(s)} aria-label="Ubah"><Pencil className="size-3.5" /></Button>
                                <Button size="sm" variant="ghost" className="h-7" onClick={() => setDel(s)} aria-label="Hapus"><Trash2 className="size-3.5" /></Button>
                            </div>
                        ) },
                    ]}
                />
            </Panel>
            {edit && <ScheduleForm s={edit === 'new' ? null : edit} types={types} onClose={() => setEdit(null)} />}
            <Confirm open={!!del} onOpenChange={(v) => !v && setDel(null)} destructive title={`Hapus jadwal “${del?.name}”?`} description="Laporan yang sudah dihasilkan tetap tersimpan." confirmLabel="Hapus" onConfirm={() => del && router.delete(`/report-schedules/${del.id}`, { onFinish: () => setDel(null) })} />
        </Page>
    );
}

function ScheduleForm({ s, types, onClose }: { s: S | null; types: Record<string, string>; onClose: () => void }) {
    const { org } = usePage<SharedData>().props;
    const form = useForm({ name: s?.name ?? '', report_type: s?.report_type ?? 'weekly_performance', frequency: s?.frequency ?? 'weekly', format: s?.format ?? 'xlsx', is_active: s?.is_active ?? true, region_id: String(s?.filters?.region_id ?? ''), area_id: String(s?.filters?.area_id ?? ''), store_id: String(s?.filters?.store_id ?? '') });
    const submit = () => (s ? form.put(`/report-schedules/${s.id}`, { onSuccess: onClose }) : form.post('/report-schedules', { onSuccess: onClose }));
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <DialogHeader><DialogTitle>{s ? 'Ubah jadwal' : 'Jadwal laporan baru'}</DialogTitle></DialogHeader>
                <form id="sch" className="grid grid-cols-2 gap-3" onSubmit={(e) => (e.preventDefault(), submit())}>
                    <Field label="Nama *" error={form.errors.name} className="col-span-2"><input className={fieldClass} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="Jenis laporan *" className="col-span-2"><Select value={form.data.report_type} onChange={(v) => form.setData('report_type', v)} options={Object.entries(types).map(([value, label]) => ({ value, label }))} /></Field>
                    <Field label="Frekuensi *"><Select value={form.data.frequency} onChange={(v) => form.setData('frequency', v)} options={Object.entries(FREQ).map(([value, label]) => ({ value, label }))} /></Field>
                    <Field label="Format *"><Select value={form.data.format} onChange={(v) => form.setData('format', v)} options={['xlsx', 'csv', 'pdf'].map((x) => ({ value: x, label: x.toUpperCase() }))} /></Field>
                    <Field label="Regional"><Select value={form.data.region_id} placeholder="Sesuai scope saya" onChange={(v) => form.setData('region_id', v)} options={(org?.regions ?? []).map((r) => ({ value: r.id, label: r.name }))} /></Field>
                    <Field label="Area"><Select value={form.data.area_id} placeholder="Semua" onChange={(v) => form.setData('area_id', v)} options={(org?.areas ?? []).map((r) => ({ value: r.id, label: r.name }))} /></Field>
                    <label className="flex items-center gap-2 text-sm"><Checkbox checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v === true)} /> Aktif</label>
                </form>
                <DialogFooter><Button variant="outline" onClick={onClose}>Batal</Button><Button type="submit" form="sch" disabled={form.processing}>Simpan</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
