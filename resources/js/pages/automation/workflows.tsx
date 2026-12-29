import { Field, fieldClass, Page, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { dateTime } from '@/lib/format';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Pencil, Play, Plus } from 'lucide-react';
import { useState } from 'react';

type WF = { id: number; code: string; name: string; description: string | null; trigger: string; conditions: Record<string, string | number> | null; action: string; action_params: { notify_roles?: string[] } | null; is_enabled: boolean; max_retries: number; last_run_at: string | null; runs_count: number; failed_count: number; runs: { status: string; result: string | null; created_at: string }[] };
interface Props { workflows: WF[]; triggers: Record<string, string>; actions: Record<string, string>; canManage: boolean }

const ROLES: Record<string, string> = { area_manager: 'Area Manager', regional_manager: 'Regional Manager', store_manager: 'Store Manager', operations_officer: 'Operations Officer', director: 'Director' };

const condText = (c: WF['conditions']) => {
    if (!c || !Object.keys(c).length) return 'Tanpa syarat tambahan';
    const parts = [];
    if (c.dataset) parts.push(`dataset = ${c.dataset}`);
    if (c.threshold) parts.push(`pencapaian < ${c.threshold}%`);
    if (c.min_duplicates) parts.push(`duplikat ≥ ${c.min_duplicates}`);
    return parts.join(' dan ');
};

export default function Workflows({ workflows, triggers, actions, canManage }: Props) {
    const [edit, setEdit] = useState<WF | 'new' | null>(null);
    return (
        <Page
            title="Workflows"
            subtitle="Aturan otomatisasi: Trigger → Condition → Action → Log. Setiap eksekusi tercatat dan dicegah berjalan ganda untuk event yang sama."
            actions={canManage && <Button onClick={() => setEdit('new')}><Plus className="size-4" /> Workflow baru</Button>}
        >
            <div className="grid gap-3">
                {workflows.map((w) => {
                    const last = w.runs[0];
                    return (
                        <Panel key={w.id} bodyClass="p-0" className={w.is_enabled ? '' : 'opacity-70'}>
                            <div className="flex flex-wrap items-center gap-3 border-b px-4 py-2.5">
                                <span className="font-mono text-xs font-semibold">{w.code}</span>
                                <span className="font-medium">{w.name}</span>
                                <Status label={w.is_enabled ? 'Aktif' : 'Nonaktif'} tone={w.is_enabled ? 'ok' : 'muted'} />
                                <span className="text-muted-foreground ml-auto text-xs">
                                    {w.runs_count} eksekusi · {w.failed_count} gagal · terakhir {dateTime(w.last_run_at)}
                                </span>
                                {canManage && (
                                    <div className="flex gap-1">
                                        <Button size="sm" variant="outline" className="h-7" onClick={() => router.post(`/workflows/${w.id}/run`)} title="Jalankan sekarang untuk tanggal data terakhir"><Play className="size-3.5" /> Jalankan</Button>
                                        <Button size="sm" variant="outline" className="h-7" onClick={() => router.post(`/workflows/${w.id}/toggle`, {}, { preserveScroll: true })}>{w.is_enabled ? 'Nonaktifkan' : 'Aktifkan'}</Button>
                                        <Button size="sm" variant="ghost" className="h-7" onClick={() => setEdit(w)} aria-label="Ubah"><Pencil className="size-3.5" /></Button>
                                    </div>
                                )}
                            </div>
                            <div className="grid gap-2 px-4 py-3 text-sm md:grid-cols-[1fr_auto_1fr_auto_1.4fr_auto_1fr] md:items-center">
                                {[
                                    ['Trigger', triggers[w.trigger] ?? w.trigger],
                                    ['Condition', condText(w.conditions)],
                                    ['Action', actions[w.action] ?? w.action],
                                    ['Log', last ? <span className="flex items-center gap-1.5"><Status value={last.status} /><span className="text-muted-foreground truncate text-xs">{last.result}</span></span> : <span className="text-muted-foreground">Belum pernah</span>],
                                ].flatMap(([k, v], i) => [
                                    i > 0 && <ArrowRight key={`a${i}`} className="text-muted-foreground hidden size-4 md:block" />,
                                    <div key={k as string} className="bg-muted/40 min-w-0 rounded border px-3 py-2">
                                        <div className="text-muted-foreground text-[11px] font-medium uppercase">{k}</div>
                                        <div className="text-[13px]">{v}</div>
                                    </div>,
                                ])}
                            </div>
                            {w.description && <p className="text-muted-foreground px-4 pb-3 text-xs">{w.description} · Notifikasi ke: {(w.action_params?.notify_roles ?? []).map((r) => ROLES[r] ?? r).join(', ') || '–'} · maks. retry {w.max_retries} · <Link className="text-primary hover:underline" href={`/workflow-runs?workflow_id=${w.id}`}>riwayat</Link></p>}
                        </Panel>
                    );
                })}
            </div>
            {edit && <WorkflowForm wf={edit === 'new' ? null : edit} triggers={triggers} actions={actions} onClose={() => setEdit(null)} />}
        </Page>
    );
}

function WorkflowForm({ wf, triggers, actions, onClose }: { wf: WF | null; triggers: Record<string, string>; actions: Record<string, string>; onClose: () => void }) {
    const form = useForm({
        name: wf?.name ?? '',
        description: wf?.description ?? '',
        trigger: wf?.trigger ?? 'import.committed',
        action: wf?.action ?? 'recalculate_achievement_notify',
        conditions: { dataset: String(wf?.conditions?.dataset ?? ''), threshold: String(wf?.conditions?.threshold ?? ''), min_duplicates: String(wf?.conditions?.min_duplicates ?? '') },
        notify_roles: wf?.action_params?.notify_roles ?? ['area_manager'],
        max_retries: wf?.max_retries ?? 3,
        is_enabled: wf?.is_enabled ?? true,
    });
    const submit = () => (wf ? form.put(`/workflows/${wf.id}`, { onSuccess: onClose }) : form.post('/workflows', { onSuccess: onClose }));
    const c = form.data.conditions;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader><DialogTitle>{wf ? `Ubah ${wf.code}` : 'Workflow baru'}</DialogTitle></DialogHeader>
                <form id="wf" className="grid grid-cols-2 gap-3" onSubmit={(e) => (e.preventDefault(), submit())}>
                    <Field label="Nama *" error={form.errors.name} className="col-span-2"><input className={fieldClass} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                    <Field label="1. Trigger *" error={form.errors.trigger}><Select value={form.data.trigger} onChange={(v) => form.setData('trigger', v)} options={Object.entries(triggers).map(([value, label]) => ({ value, label }))} /></Field>
                    <Field label="Dataset (syarat)" hint="Hanya untuk trigger impor"><Select value={c.dataset} placeholder="Semua dataset" onChange={(v) => form.setData('conditions', { ...c, dataset: v })} options={['sales', 'targets', 'inventory', 'attendance', 'audit'].map((d) => ({ value: d, label: d }))} /></Field>
                    <Field label="2. Ambang pencapaian (%)" error={form.errors['conditions.threshold' as never]}><input type="number" className={fieldClass} value={c.threshold} onChange={(e) => form.setData('conditions', { ...c, threshold: e.target.value })} placeholder="mis. 80" /></Field>
                    <Field label="Minimal duplikat"><input type="number" className={fieldClass} value={c.min_duplicates} onChange={(e) => form.setData('conditions', { ...c, min_duplicates: e.target.value })} /></Field>
                    <Field label="3. Action *" className="col-span-2"><Select value={form.data.action} onChange={(v) => form.setData('action', v)} options={Object.entries(actions).map(([value, label]) => ({ value, label }))} /></Field>
                    <div className="col-span-2 grid gap-1.5 text-sm">
                        <span className="text-xs font-medium">Penerima notifikasi (sesuai scope toko)</span>
                        <div className="flex flex-wrap gap-3">
                            {Object.entries(ROLES).map(([k, l]) => (
                                <label key={k} className="flex items-center gap-1.5">
                                    <Checkbox checked={form.data.notify_roles.includes(k)} onCheckedChange={(v) => form.setData('notify_roles', v ? [...form.data.notify_roles, k] : form.data.notify_roles.filter((x) => x !== k))} /> {l}
                                </label>
                            ))}
                        </div>
                    </div>
                    <Field label="Maks. retry"><input type="number" min={0} max={10} className={fieldClass} value={form.data.max_retries} onChange={(e) => form.setData('max_retries', Number(e.target.value))} /></Field>
                    <label className="flex items-center gap-2 self-end pb-2 text-sm"><Checkbox checked={form.data.is_enabled} onCheckedChange={(v) => form.setData('is_enabled', v === true)} /> Aktif</label>
                    <Field label="Deskripsi" className="col-span-2"><textarea rows={2} className={`${fieldClass} h-auto py-2`} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} /></Field>
                </form>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>Batal</Button>
                    <Button type="submit" form="wf" disabled={form.processing}>Simpan</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
