import { Field, fieldClass, Page, Panel, Select, Status } from '@/components/eoip/kit';
import { Button } from '@/components/ui/button';
import { date, dateTime } from '@/lib/format';
import { useForm } from '@inertiajs/react';

interface Props {
    finding: {
        id: number; code: string; audit_date: string; category: string; priority: string; description: string; pic_name: string | null; due_date: string; status: string; resolved_at: string | null; import_batch_id: number | null;
        store: { code: string; name: string; area: { name: string } };
        actions: { id: number; action: string; status_from: string | null; status_to: string; created_at: string; user?: { name: string } }[];
    };
    canManage: boolean;
}

export default function Finding({ finding: f, canManage }: Props) {
    const form = useForm({ status: f.status === 'open' || f.status === 'overdue' ? 'in_progress' : f.status, action: '' });
    const closed = ['resolved', 'closed'].includes(f.status);

    return (
        <Page title={`Temuan ${f.code}`} subtitle={`${f.store.code} ${f.store.name} · Area ${f.store.area.name}`} crumbs={[{ title: 'Operational Control', href: '/operations/findings' }, { title: f.code, href: '#' }]} actions={<Status value={f.status} />}>
            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
                <div className="grid content-start gap-4">
                    <Panel title="Detail temuan">
                        <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm md:grid-cols-4">
                            {[
                                ['Kategori', <span className="capitalize">{f.category}</span>],
                                ['Prioritas', <Status value={f.priority} />],
                                ['Tanggal audit', date(f.audit_date)],
                                ['Deadline', <span className={f.status === 'overdue' ? 'font-semibold text-[var(--bad)]' : ''}>{date(f.due_date)}</span>],
                                ['Penanggung jawab', f.pic_name ?? '–'],
                                ['Diselesaikan', date(f.resolved_at)],
                                ['Sumber', f.import_batch_id ? `Impor batch #${f.import_batch_id}` : 'Input manual / seed'],
                            ].map(([k, v], i) => (
                                <div key={i}>
                                    <dt className="text-muted-foreground text-xs">{k}</dt>
                                    <dd>{v}</dd>
                                </div>
                            ))}
                        </dl>
                        <p className="mt-4 border-t pt-3 text-sm">{f.description}</p>
                    </Panel>
                    <Panel title="Riwayat perbaikan" description="Tercatat permanen; tidak dapat diubah" bodyClass="p-0">
                        <ol className="divide-y">
                            {f.actions.map((a) => (
                                <li key={a.id} className="flex gap-3 px-4 py-2.5 text-sm">
                                    <span className="text-muted-foreground w-36 shrink-0 text-xs">{dateTime(a.created_at)}</span>
                                    <span className="min-w-0 flex-1">
                                        {a.action}
                                        <span className="text-muted-foreground block text-xs">{a.user?.name ?? 'Sistem'}</span>
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1">
                                        {a.status_from && <Status value={a.status_from} />}
                                        {a.status_from && '→'}
                                        <Status value={a.status_to} />
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </Panel>
                </div>
                {canManage && (
                    <Panel title="Corrective action" description="Catat tindakan dan perbarui status">
                        <form className="grid gap-3" onSubmit={(e) => (e.preventDefault(), form.patch(`/operations/findings/${f.id}`, { onSuccess: () => form.setData('action', '') }))}>
                            <Field label="Status baru" error={form.errors.status}>
                                <Select value={form.data.status} onChange={(v) => form.setData('status', v)} options={[{ value: 'open', label: 'Terbuka' }, { value: 'in_progress', label: 'Dikerjakan' }, { value: 'resolved', label: 'Selesai' }, { value: 'closed', label: 'Ditutup (terverifikasi)' }]} />
                            </Field>
                            <Field label="Tindakan yang dilakukan *" error={form.errors.action}>
                                <textarea rows={4} className={`${fieldClass} h-auto py-2`} value={form.data.action} onChange={(e) => form.setData('action', e.target.value)} placeholder={closed ? 'Mis. verifikasi ulang oleh area manager' : 'Mis. gudang dibersihkan dan jadwal piket diperbarui'} />
                            </Field>
                            <Button type="submit" disabled={form.processing || !form.data.action}>Simpan corrective action</Button>
                        </form>
                    </Panel>
                )}
            </div>
        </Page>
    );
}
